<?php

namespace Tests\Feature\Media;

use App\Support\Media\ColumnReference;
use App\Support\Media\MediaReferences;
use App\Support\Media\MediaRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MediaColumnLengthTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_registered_path_column_holds_path_max(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Column widths are only checked on MySQL; SQLite does not enforce string lengths.');
        }

        $checked = 0;
        foreach (app(MediaReferences::class)->sources() as $source) {
            if (! $source instanceof ColumnReference) {
                continue;
            }
            foreach ($source->columns() as $column) {
                $row = DB::selectOne(
                    'SELECT DATA_TYPE AS t, CHARACTER_MAXIMUM_LENGTH AS len FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                    [$source->table(), $column],
                );
                if ($row === null) {
                    continue; // a registered table an app has not created is skipped by the source too
                }
                $name = $source->table().'.'.$column;
                $ok = in_array(strtolower($row->t), ['text', 'mediumtext', 'longtext', 'json'], true)
                    || (int) $row->len >= MediaRules::PATH_MAX;
                $this->assertTrue($ok, "{$name} is {$row->t}({$row->len}), narrower than PATH_MAX");
                $checked++;
            }
        }

        $this->assertGreaterThanOrEqual(6, $checked);
    }
}
