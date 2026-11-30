<?php

namespace App\Support\Media;

use App\Support\Media\Contracts\MediaReferenceSource;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Every place that stores a library path. A container singleton: an app registers its own sources. */
class MediaReferences
{
    /** @var list<MediaReferenceSource> */
    private array $sources = [];

    public function register(MediaReferenceSource $source): void
    {
        $this->sources[] = $source;
    }

    /** @return list<MediaReferenceSource> */
    public function sources(): array
    {
        return $this->sources;
    }

    /**
     * Use by counting sources only. A thing that holds a path through several columns
     * counts once; `label` is set only when one kind of thing is involved.
     *
     * @param  array<int, string>  $paths
     * @return array<string, array{total: int, label: ?string}>
     */
    public function usage(array $paths): array
    {
        return array_map(
            fn (array $detail): array => ['total' => $detail['total'], 'label' => $detail['label']],
            $this->details($paths),
        );
    }

    /**
     * Use as usage() gives it, plus `uses`: each kind of thing that uses the path and how many
     * of that kind, in the order the sources were registered. Kinds with no use are left out.
     *
     * @param  array<int, string>  $paths
     * @return array<string, array{total: int, label: ?string, uses: list<array{label: string, count: int}>}>
     */
    public function details(array $paths): array
    {
        $paths = array_values(array_unique(array_filter($paths, 'is_string')));
        $keys = [];
        $byLabel = [];

        foreach ($this->sources as $source) {
            if (! $source->countsAsUse()) {
                continue;
            }
            foreach ($source->owners($paths) as $path => $owners) {
                foreach ($owners as $owner) {
                    $keys[$path][$owner] = true;
                    $byLabel[$path][$source->label()][$owner] = true;
                }
            }
        }

        $out = [];
        foreach ($paths as $path) {
            $labels = $byLabel[$path] ?? [];
            $uses = [];
            foreach ($labels as $label => $owners) {
                $uses[] = ['label' => (string) $label, 'count' => count($owners)];
            }

            $out[$path] = [
                'total' => count($keys[$path] ?? []),
                'label' => count($labels) === 1 ? (string) array_key_first($labels) : null,
                'uses' => $uses,
            ];
        }

        return $out;
    }

    /**
     * Follow a move in every source, counting rows by label. The caller owns the transaction.
     *
     * @param  array<string, string>  $moves  from => to
     * @return array<string, int>
     */
    public function repointMany(array $moves): array
    {
        $moves = static::assertSafe($moves);
        $rows = [];

        foreach ($this->sources as $source) {
            $rows[$source->label()] = ($rows[$source->label()] ?? 0) + $source->repointMany($moves);
        }

        return $rows;
    }

    /**
     * Refuses the whole map unless every from is readable and every to is writable.
     *
     * @param  array<int|string, string>  $moves
     * @return array<string, string>
     *
     * @throws InvalidArgumentException
     */
    public static function assertSafe(array $moves): array
    {
        $safe = [];

        foreach ($moves as $from => $to) {
            $from = (string) $from;

            if (! is_string($to) || MediaPath::readable($from) === null || MediaPath::writable($to, false) === null) {
                throw new InvalidArgumentException('Unsafe media move refused.');
            }

            $safe[$from] = $to;
        }

        return $safe;
    }

    /** @param  array{total: int, label: ?string}  $usage */
    public static function message(string $path, array $usage): string
    {
        $name = basename($path);
        $total = $usage['total'];

        if ($usage['label'] === null) {
            return "{$name} is used in {$total} places";
        }

        $label = $total === 1 ? Str::singular($usage['label']) : $usage['label'];

        return "{$name} is used by {$total} {$label}";
    }
}
