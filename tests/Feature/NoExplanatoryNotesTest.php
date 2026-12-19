<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\SourceFiles;
use Tests\TestCase;

class NoExplanatoryNotesTest extends TestCase
{
    private const SKIPPED = ['#^resources/views/ui/#', '#/emails/#'];

    private const ALLOWED = [
        '/^(No|Nothing)\b[^.]*\.$/', // empty
        '/^No error\.log yet\.$/', // empty
        '/^The (shop has no (vouchers|coupons) yet|file is empty)\.$/', // empty
        '/^(This store sends no video|TikTok Shop asks nothing extra for this category|The customer uploaded no photographs or video)\.$/', // empty
        '/^Every delivered order is paid or on time$/', // empty
        '/^\w+( Shop)? sent no line detail with this (order|return)\.$/', // empty
        '/^\w+ has not settled this order yet\.$/', // data
        '/^(Store status last read|Last read from [\w ]+|Placed in at|Reading the balance from|The Master Catalog suggests|The endpoint is|Attributes read from Lazada|This product\'s brand is) \.$/', // data
        '/^(In no category|Not in receivables|set on every listing|Reading from what every push needs)\.$/', // data
        '/^(Reading this category\'s attributes from Lazada|Attributes not read from Lazada yet|The closest Lazada brand is \( \))\.$/', // data
        '/did not (answer|go through)(, so no balance is shown)?\.$/', // error
        '/^(The default currency|An Administrator account) cannot be deleted\.$/', // error
        '/^This product is missing its weight or size\.$/', // error
        '/^Contact your administrator\.$/', // empty
    ];

    public function test_no_note_or_line_holds_an_explanatory_sentence(): void
    {
        $files = $this->bladeFiles();
        $this->assertGreaterThan(300, count($files));

        $found = [];
        foreach ($files as $path) {
            $source = preg_replace_callback('/\{\{--.*?--\}\}|<!--.*?-->/s', fn ($m) => str_repeat("\n", substr_count($m[0], "\n")), File::get($path));
            $relative = str_replace(base_path() . '/', '', $path);

            foreach ($this->noteBodies($source) as [$offset, $body]) {
                foreach ($this->literals($body) as $text) {
                    $found[] = $this->finding($relative, $source, $offset, $text);
                }
            }

            foreach ($this->lineValues($source) as [$offset, $value, $expression]) {
                $texts = $expression ? $this->quoted($value) : $this->literals($value);
                foreach ($texts as $text) {
                    $found[] = $this->finding($relative, $source, $offset, $text);
                }
            }
        }

        $found = array_values(array_filter($found));
        $this->assertSame([], $found, "Explanatory notes found:\n  " . implode("\n  ", $found));
    }

    public function test_the_settings_list_has_no_lines(): void
    {
        $path = config_path('settings-nav.php');
        $this->assertFileExists($path);
        $this->assertDoesNotMatchRegularExpression('/[\'"]line[\'"]\s*=>/', File::get($path));
    }

    private function bladeFiles(): array
    {
        $files = [];
        $roots = [base_path('resources/views'), ...glob(base_path('extensions/*/views'), GLOB_ONLYDIR)];
        foreach ($roots as $root) {
            foreach (SourceFiles::in($root) as $file) {
                $relative = str_replace(base_path() . '/', '', $file->getPathname());
                if (str_ends_with($relative, '.blade.php') && ! $this->skipped($relative)) {
                    $files[] = $file->getPathname();
                }
            }
        }

        return $files;
    }

    private function skipped(string $relative): bool
    {
        foreach (self::SKIPPED as $pattern) {
            if (preg_match($pattern, $relative)) {
                return true;
            }
        }

        return false;
    }

    private function noteBodies(string $source): array
    {
        $bodies = [];
        preg_match_all('/<([a-z][\w.:-]*)\b(?:->|=>|[^>])*?\sclass="([^"]*)"(?:->|=>|[^>])*>/i', $source, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($tags as $tag) {
            $classes = preg_split('/\s+/', trim(preg_replace('/\{\{.*?\}\}/s', ' ', $tag[2][0])));
            if (! preg_grep('/^(note|[\w-]+(__|-)note)(--[\w-]+)?$/', $classes)) {
                continue;
            }
            $start = $tag[0][1] + strlen($tag[0][0]);
            if (str_ends_with($tag[0][0], '/>')) {
                continue;
            }
            $bodies[] = [$tag[0][1], $this->inner($source, $tag[1][0], $start)];
        }

        return $bodies;
    }

    private function inner(string $source, string $name, int $start): string
    {
        $pattern = '/<(\/?)' . preg_quote($name, '/') . '(?=[\s>\/])[^>]*?(\/?)>/i';
        $depth = 1;
        $at = $start;
        while (preg_match($pattern, $source, $m, PREG_OFFSET_CAPTURE, $at)) {
            $at = $m[0][1] + strlen($m[0][0]);
            if ($m[1][0] === '/') {
                $depth--;
            } elseif ($m[2][0] !== '/') {
                $depth++;
            }
            if ($depth === 0) {
                return substr($source, $start, $m[0][1] - $start);
            }
        }

        return substr($source, $start);
    }

    private function lineValues(string $source): array
    {
        $values = [];
        preg_match_all('/<x[-:][\w.:-]+\b[^>]*>/s', $source, $tags, PREG_OFFSET_CAPTURE);
        foreach ($tags[0] as [$tag, $offset]) {
            preg_match_all('/(?<![\w.:-])(:?)line="([^"]*)"/', $tag, $attributes, PREG_SET_ORDER);
            foreach ($attributes as $attribute) {
                $values[] = [$offset, $attribute[2], $attribute[1] === ':'];
            }
        }
        preg_match_all('/[\'"]line[\'"]\s*=>\s*((?:\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"|[^,\]\n\'"])+)/', $source, $keys, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($keys as $key) {
            $values[] = [$key[0][1], $key[1][0], true];
        }

        return $values;
    }

    private function literals(string $body): array
    {
        $texts = [];
        preg_match_all('/\{\{(.*?)\}\}|\{!!(.*?)!!\}/s', $body, $echoes);
        foreach ([...$echoes[1], ...$echoes[2]] as $echo) {
            $texts = [...$texts, ...$this->quoted($echo)];
        }
        $plain = preg_replace('/\{\{.*?\}\}|\{!!.*?!!\}/s', ' ', $body);
        $plain = preg_replace('/@php\b.*?@endphp/s', ' ', $plain);
        foreach (preg_split('/@\w+\s*(\((?:[^()]++|(?1))*\))?/', $plain) as $part) {
            $texts[] = html_entity_decode(preg_replace('/<(?:->|=>|[^>])*>/s', ' ', $part), ENT_QUOTES | ENT_HTML5);
        }

        return $texts;
    }

    private function quoted(string $expression): array
    {
        preg_match_all('/\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)"/s', $expression, $m);

        return array_map(fn ($a, $b) => $a !== '' ? $a : $b, $m[1], $m[2]);
    }

    private function finding(string $relative, string $source, int $offset, string $text): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        $words = preg_match_all('/\pL[\pL\'’-]*/u', $text);
        $sentence = ($words >= 2 && preg_match('/[.!?]$/', $text)) || $words > 6;
        if (! $sentence) {
            return null;
        }
        foreach (self::ALLOWED as $allowed) {
            if (preg_match($allowed, $text)) {
                return null;
            }
        }

        return $relative . ':' . (substr_count($source, "\n", 0, $offset) + 1) . '  ' . $text;
    }
}
