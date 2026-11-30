<?php

namespace Tests\Feature;

use Tests\TestCase;

class AlpineClassBindingTest extends TestCase
{
    public function test_no_element_binds_a_class_the_server_also_writes(): void
    {
        $offenders = [];

        foreach ($this->bladeFiles() as $file) {
            $source = file_get_contents($file);

            preg_match_all('/<[a-zA-Z][^>]*>/s', $source, $tags);

            foreach ($tags[0] as $tag) {
                if (! preg_match('/:class="([^"]*)"/', $tag, $bind)) {
                    continue;
                }

                if (! str_contains($bind[1], '&&')) {
                    continue;
                }

                preg_match_all("/&&\s*'([^']+)'/", $bind[1], $bound);

                if (! preg_match('/(?<!:)\bclass="([^"]*)"/', $tag, $static)) {
                    continue;
                }

                foreach ($bound[1] ?? [] as $class) {
                    if (str_contains($static[1], $class)) {
                        $offenders[] = str_replace(base_path().'/', '', $file).": '{$class}'";
                    }
                }
            }
        }

        $this->assertSame([], $offenders,
            "These elements bind a class with && that the server can also render, so Alpine can "
            ."add it but never remove it. Use the object form { 'x': cond } instead:\n  "
            .implode("\n  ", array_unique($offenders)));
    }

    private function bladeFiles(): array
    {
        $files = [];

        foreach ([base_path('resources/views'), base_path('extensions')] as $root) {
            if (! is_dir($root)) {
                continue;
            }

            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS));

            foreach ($it as $f) {
                if ($f->isFile() && str_ends_with($f->getFilename(), '.blade.php')) {
                    $files[] = $f->getPathname();
                }
            }
        }

        return $files;
    }
}
