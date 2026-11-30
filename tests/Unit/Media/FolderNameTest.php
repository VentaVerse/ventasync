<?php

namespace Tests\Unit\Media;

use App\Support\Media\FolderName;
use PHPUnit\Framework\TestCase;

class FolderNameTest extends TestCase
{
    public function test_refused(): void
    {
        foreach (['.hidden', '-x', '_x', 'a/b', 'a\\b', 'trail.', 'a<b', 'a%b', '%2e%2e', "a\0b", '', '   ', str_repeat('a', 61)] as $name) {
            $this->assertNotNull(FolderName::check($name), json_encode($name));
        }
    }

    public function test_accepted(): void
    {
        foreach (["Sale & More (a), b.c_d-e'f", 'Café', str_repeat('a', 60)] as $name) {
            $this->assertNull(FolderName::check($name), $name);
        }
    }

    public function test_padding_is_trimmed(): void
    {
        $this->assertNull(FolderName::check('  Sale 2026 '));
        $this->assertSame('Sale 2026', FolderName::normalize('  Sale 2026 '));
    }
}
