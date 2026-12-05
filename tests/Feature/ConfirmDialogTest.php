<?php

namespace Tests\Feature;

use Tests\TestCase;

class ConfirmDialogTest extends TestCase
{
    private function source(string $file): string
    {
        return file_get_contents(base_path($file));
    }

    public function test_the_dialog_announces_itself(): void
    {
        $blade = $this->source('resources/views/components/ui/confirm.blade.php');

        foreach (['role="alertdialog"', 'aria-modal="true"', 'aria-labelledby="admin-confirm-title"'] as $attr)
        {
            $this->assertStringContainsString($attr, $blade,
                "The confirm dialog is missing {$attr}, so assistive technology is not told a dialog opened.");
        }
    }

    public function test_a_bulk_confirmation_states_the_count_and_names_what_it_will_touch(): void
    {
        $js = $this->source('resources/js/pages/channel-listings.js');

        $this->assertStringContainsString('function buildBulkConfirm(', $js,
            'Bulk confirmations use the raw attribute again, so the dialog reads the same for 1 and for 47.');
        $this->assertStringContainsString('buildBulkConfirm(message, ids)', $js,
            'buildBulkConfirm exists but nothing calls it.');
        $this->assertStringContainsString('function tickedNames(', $js);
    }

    public function test_names_are_shown_only_when_they_cover_the_whole_selection(): void
    {
        $this->assertStringContainsString('if (names.length === ids.length)',
            $this->source('resources/js/pages/channel-listings.js'),
            'A partial name list can be shown against a full count.');
    }

    public function test_a_long_list_is_capped_and_says_how_many_it_hid(): void
    {
        $js = $this->source('resources/js/pages/channel-listings.js');

        $this->assertStringContainsString('CONFIRM_NAME_LIMIT', $js);
        $this->assertStringContainsString("'\\nand ' + (names.length - CONFIRM_NAME_LIMIT) + ' more'", $js,
            'A truncated name list does not admit it is truncated, so it reads as the whole list.');
    }
}
