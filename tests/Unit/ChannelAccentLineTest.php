<?php

namespace Tests\Unit;

use App\Support\ChannelAccent;
use PHPUnit\Framework\TestCase;

class ChannelAccentLineTest extends TestCase
{
    public function test_a_line_on_white_keeps_the_raw_accent_at_three_to_one(): void
    {
        $this->assertSame('#ee4d2d', ChannelAccent::lineOnWhite('#ee4d2d'));
        $this->assertSame('#0f146d', ChannelAccent::lineOnWhite('#0f146d'));
    }

    public function test_a_pale_accent_under_three_to_one_takes_the_deep_one(): void
    {
        $this->assertSame(ChannelAccent::deep('#95bf47'), ChannelAccent::lineOnWhite('#95bf47'));
        $this->assertNotSame('#95bf47', ChannelAccent::lineOnWhite('#95bf47'));
    }
}
