<?php

namespace Tests\Feature\Media;

use App\Support\Media\PhotoOnly;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * PhotoOnly reads media_files once for every picture path in one validation: order lines,
 * a product's poster together with its variant images, and a value outside its keys read
 * on its own.
 */
class PhotoOnlyTest extends TestCase
{
    use RefreshDatabase;

    private int $reads = 0;

    protected function setUp(): void
    {
        parent::setUp();
        DB::listen(function ($query): void {
            if (preg_match('/\bfrom\s+[`"]?media_files[`"]?/i', $query->sql)) {
                $this->reads++;
            }
        });
    }

    private function file(string $path, string $mime): void
    {
        DB::table('media_files')->insert(['path' => $path, 'width' => 10, 'height' => 10, 'bytes' => 100, 'mime' => $mime, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_every_order_line_image_is_checked_against_one_read(): void
    {
        $lines = [];
        foreach (range(1, 300) as $n) {
            $this->file("orders/line-{$n}.jpg", 'image/jpeg');
            $lines[] = ['quantity' => 1, 'image' => "orders/line-{$n}.jpg".($n % 2 === 0 ? '?v=2' : '')];
        }
        $this->file('orders/odd.png', 'video/mp4');
        $lines[] = ['quantity' => 1, 'image' => 'orders/odd.png?v=3'];

        $rules = ['lines.*.image' => ['nullable', 'string', new PhotoOnly(stripQuery: true)]];
        $this->reads = 0;
        $errors = Validator::make(['lines' => $lines], $rules)->errors();

        $this->assertSame(['lines.300.image' => [PhotoOnly::MESSAGE]], $errors->toArray());
        $this->assertSame(1, $this->reads);
    }

    public function test_the_cover_and_every_variation_image_share_one_read(): void
    {
        $data = ['name' => 'Demo', 'video_poster' => 'catalog/demo/odd.png', 'variations' => []];
        foreach (range(1, 40) as $n) {
            $this->file("catalog/demo/size-{$n}.jpg", 'image/jpeg');
            $data['variations'][] = ['values' => ["Size {$n}"], 'image' => "catalog/demo/size-{$n}.jpg"];
        }
        $this->file('catalog/demo/odd.png', 'video/mp4');
        $this->file('catalog/demo/clip.jpg', 'video/mp4');
        $data['variations'][7]['image'] = 'catalog/demo/clip.jpg';

        $rule = new PhotoOnly;
        $rules = ['video_poster' => ['nullable', 'string', $rule], 'variations.*.image' => ['nullable', 'string', $rule]];
        $this->reads = 0;
        $errors = Validator::make($data, $rules)->errors();

        $this->assertSame([PhotoOnly::MESSAGE], $errors->get('video_poster'));
        $this->assertSame([PhotoOnly::MESSAGE], $errors->get('variations.7.image'));
        $this->assertCount(2, $errors->all());
        $this->assertSame(1, $this->reads);
    }

    public function test_a_value_outside_its_keys_is_read_on_its_own(): void
    {
        $this->file('media/odd.png', 'video/mp4');
        $this->file('media/fine.png', 'image/png');
        $rule = new PhotoOnly;

        $this->reads = 0;
        $errors = Validator::make(['logo' => 'media/odd.png', 'badge' => 'media/fine.png'], ['logo' => [$rule], 'badge' => [$rule]])->errors();

        $this->assertSame(['logo' => [PhotoOnly::MESSAGE]], $errors->toArray());
        // Neither key is one the data walk collects, so each value is read alone; no read for an empty walk.
        $this->assertSame(2, $this->reads);
    }
}
