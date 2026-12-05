<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class SaveIsAlwaysVisibleTest extends TestCase
{
    public function test_no_save_button_waits_for_an_edit_to_appear(): void
    {
        $files = Finder::create()->files()->name('*.blade.php')
            ->in([base_path('resources/views'), base_path('extensions')])
            ->notPath('components/ui');

        $checked = 0;
        foreach ($files as $file) {
            $checked++;
            preg_match_all('/<x-ui\.button\b[^>]*>/s', $file->getContents(), $m);
            foreach ($m[0] as $tag) {
                if (str_contains($tag, 'type="submit"')) {
                    $this->assertStringNotContainsString('data-when-dirty', $tag, $file->getRelativePathname().' hides a Save until an edit: '.$tag);
                }
            }
        }

        $this->assertGreaterThan(100, $checked);
    }
}
