<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaCache;
use App\Support\Media\MediaUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\Rows;
use Tests\TestCase;

class MediaBlankRowTest extends TestCase
{
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
    }

    public function test_a_blank_image_row_reads_as_null_without_an_exception(): void
    {
        $product = Rows::product();
        DB::table('product_images')->insert(['product_id' => $product->id, 'path' => '', 'sort_order' => 0]);

        $path = DB::table('product_images')->where('product_id', $product->id)->value('path');

        $this->assertSame('', $path);
        $this->assertNull(MediaUrl::for($path));
        $this->assertNull(app(MediaCache::class)->url($path));
        $this->assertNull(app(MediaCache::class)->existing($path));
    }
}
