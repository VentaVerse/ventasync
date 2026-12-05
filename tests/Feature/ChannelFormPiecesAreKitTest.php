<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\View;
use Tests\TestCase;

class ChannelFormPiecesAreKitTest extends TestCase
{
    public function test_the_retired_channel_form_pieces_stay_gone(): void
    {
        foreach (['input', 'field', 'switch-field'] as $piece) {
            $this->assertFileDoesNotExist(resource_path("views/components/channel/{$piece}.blade.php"));
        }

        $files = array_merge(
            glob(base_path('extensions/*/views/*.blade.php')) ?: [],
            glob(base_path('extensions/*/views/*/*.blade.php')) ?: [],
            glob(base_path('extensions/*/views/*/*/*.blade.php')) ?: [],
            glob(resource_path('views/partials/*.blade.php')) ?: [],
            glob(resource_path('views/components/channel/*.blade.php')) ?: [],
        );
        $this->assertGreaterThan(100, count($files));

        foreach ($files as $file) {
            $src = (string) file_get_contents($file);
            $name = str_replace(base_path().'/', '', $file);
            $this->assertDoesNotMatchRegularExpression('/<x-channel\.(input|field|switch-field)\b/', $src, "{$name} uses a retired channel form piece");
            $this->assertStringNotContainsString('ch-store-switch', $src, "{$name} draws its own switch");
        }
    }

    public function test_the_kit_field_carries_a_mark_beside_its_label_and_works_without_one(): void
    {
        $plain = (string) $this->blade('<x-ui.field for="a" label="Name"><input id="a"></x-ui.field>');
        $this->assertStringContainsString('<label for="a">Name</label>', $plain);

        $marked = (string) $this->blade('<x-ui.field for="b" label="Watermark"><x-slot:mark><span class="chp-filled">Filled from store defaults</span></x-slot:mark><input id="b"></x-ui.field>');
        $this->assertMatchesRegularExpression('#<label for="b">Watermark</label>\s*<span class="chp-filled">Filled from store defaults</span>\s*</span>#', $marked);

        $hidden = (string) $this->blade('<x-ui.switch name="enabled" id="s" label="Syncing" hide-label />');
        $this->assertStringContainsString('<span class="sr-only">Syncing</span>', $hidden);
        $shown = (string) $this->blade('<x-ui.switch name="enabled" id="t" label="Syncing" />');
        $this->assertStringContainsString('<span>Syncing</span>', $shown);
    }
}
