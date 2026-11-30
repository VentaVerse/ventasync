<?php

namespace Tests\Feature\Media;

use App\Support\Media\ColumnReference;
use App\Support\Media\MediaReferences;
use Database\Factories\MediaFileFactory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\ThrowingSource;
use Tests\Feature\Media\Fixtures\Rows;
use Tests\TestCase;

class MediaReferencesTest extends TestCase
{
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
    }

    private function refs(): MediaReferences
    {
        return app(MediaReferences::class);
    }

    /**
     * A table of the test's own, keyed id, owned by owner_id, with a path and a second path
     * column, so a source's own behavior is tested apart from any app's catalog.
     */
    private function demoGallery(bool $withPoster = true): void
    {
        Schema::create('demo_gallery', function (Blueprint $table) use ($withPoster): void {
            $table->id();
            $table->unsignedBigInteger('owner_id');
            $table->string('path')->nullable();
            if ($withPoster) {
                $table->string('poster_path')->nullable();
            }
        });
    }

    public static function productKinds(): array
    {
        return [['product'], ['gallery'], ['variant']];
    }

    #[DataProvider('productKinds')]
    public function test_each_product_picture_counts_as_one_product(string $kind): void
    {
        match ($kind) {
            'product' => Rows::product('catalog/a.jpg'),
            'gallery' => Rows::gallery(Rows::product(), 'catalog/a.jpg'),
            'variant' => Rows::variant(Rows::product(), 'catalog/a.jpg'),
        };

        $usage = $this->refs()->usage(['catalog/a.jpg']);

        $this->assertSame(['total' => 1, 'label' => 'products'], $usage['catalog/a.jpg']);
        $this->assertSame('a.jpg is used by 1 product', MediaReferences::message('catalog/a.jpg', $usage['catalog/a.jpg']));
    }

    public function test_main_image_and_gallery_of_one_product_count_once(): void
    {
        Rows::gallery(Rows::product('catalog/a.jpg'), 'catalog/a.jpg');

        $this->assertSame(['total' => 1, 'label' => 'products'], $this->refs()->usage(['catalog/a.jpg'])['catalog/a.jpg']);
    }

    public function test_plural_message(): void
    {
        Rows::product('catalog/a.jpg');
        Rows::product('catalog/a.jpg');
        Rows::product('catalog/a.jpg');

        $usage = $this->refs()->usage(['catalog/a.jpg'])['catalog/a.jpg'];

        $this->assertSame('a.jpg is used by 3 products', MediaReferences::message('catalog/a.jpg', $usage));
    }

    public function test_a_non_counting_source_is_not_usage_but_is_repointed(): void
    {
        $this->refs()->register(ColumnReference::path('media_files', 'path', 'index', null, false));
        MediaFileFactory::new()->create(['path' => 'catalog/a.jpg']);

        $this->assertSame(0, $this->refs()->usage(['catalog/a.jpg'])['catalog/a.jpg']['total']);

        $rows = $this->refs()->repointMany(['catalog/a.jpg' => 'catalog/b.jpg']);

        $this->assertSame(1, $rows['index']);
        $this->assertSame(['catalog/b.jpg'], DB::table('media_files')->pluck('path')->all());
    }

    public function test_case_twins_are_counted_separately(): void
    {
        Rows::product('catalog/Demo/a.jpg');
        Rows::product('catalog/demo/a.jpg');
        Rows::product('catalog/demo/a.jpg');

        $usage = $this->refs()->usage(['catalog/Demo/a.jpg', 'catalog/demo/a.jpg']);

        $this->assertSame(1, $usage['catalog/Demo/a.jpg']['total']);
        $this->assertSame(2, $usage['catalog/demo/a.jpg']['total']);
    }

    public function test_case_twin_folders_repoint_only_the_exact_one(): void
    {
        $upper = Rows::product('catalog/Demo/a.jpg');
        $lower = Rows::product('catalog/demo/a.jpg');

        $this->refs()->repointMany(['catalog/Demo' => 'catalog/New']);

        $this->assertSame('catalog/New/a.jpg', Rows::image('product', $upper));
        $this->assertSame('catalog/demo/a.jpg', Rows::image('product', $lower));
    }

    public function test_underscore_and_percent_match_only_exact_prefixes(): void
    {
        $hit = Rows::product('catalog/Sale_2026/a.jpg');
        $miss = Rows::product('catalog/SaleX2026/a.jpg');
        $pct = Rows::product('catalog/50%_off/a.jpg');
        $m1 = Rows::product('catalog/50X_off/a.jpg');
        $m2 = Rows::product('catalog/50%_offx/a.jpg');
        $bang = Rows::product('catalog/hi!/a.jpg');

        $this->refs()->repointMany([
            'catalog/Sale_2026' => 'catalog/Sale',
            'catalog/50%_off' => 'catalog/fifty',
            'catalog/hi!' => 'catalog/hi',
        ]);

        $image = fn (int $id) => Rows::image('product', $id);
        $this->assertSame('catalog/Sale/a.jpg', $image($hit));
        $this->assertSame('catalog/SaleX2026/a.jpg', $image($miss));
        $this->assertSame('catalog/fifty/a.jpg', $image($pct));
        $this->assertSame('catalog/50X_off/a.jpg', $image($m1));
        $this->assertSame('catalog/50%_offx/a.jpg', $image($m2));
        $this->assertSame('catalog/hi/a.jpg', $image($bang));
    }

    public function test_mixed_kinds_say_places(): void
    {
        Rows::product('catalog/a.jpg');
        Rows::category('catalog/a.jpg');

        $usage = $this->refs()->usage(['catalog/a.jpg'])['catalog/a.jpg'];

        $this->assertSame(['total' => 2, 'label' => null], $usage);
        $this->assertSame('a.jpg is used in 2 places', MediaReferences::message('catalog/a.jpg', $usage));
    }

    public function test_a_source_on_a_missing_table_skips_itself(): void
    {
        $this->refs()->register(ColumnReference::path('no_such_table', 'image', 'ghost'));

        $this->assertSame(0, $this->refs()->usage(['catalog/a.jpg'])['catalog/a.jpg']['total']);
        $this->assertSame([], array_filter($this->refs()->repointMany(['catalog/a.jpg' => 'catalog/b.jpg'])));
    }

    public static function unsafeMaps(): array
    {
        return [
            'dot dot' => [['catalog/../x' => 'catalog/ok.jpg']],
            'dot dot target' => [['catalog/a.jpg' => 'catalog/../x']],
            'empty segment' => [['catalog/a.jpg' => 'catalog//x']],
            'too long' => [['catalog/a.jpg' => 'catalog/'.str_repeat('x', 248).'.jpg']],
            'outside root' => [['catalog/a.jpg' => 'brand/x.jpg']],
        ];
    }

    #[DataProvider('unsafeMaps')]
    public function test_a_direct_call_with_an_unsafe_map_is_refused_whole(array $bad): void
    {
        $this->demoGallery(false);
        $id = Rows::product('catalog/a.jpg');
        $other = Rows::product('catalog/c.jpg');
        $map = $bad + ['catalog/c.jpg' => 'catalog/d.jpg'];

        foreach ([
            fn () => $this->refs()->repointMany($map),
            fn () => ColumnReference::path('demo_gallery', 'path', 'gallery')->repointMany($map),
        ] as $call) {
            try {
                $call();
                $this->fail('An unsafe map was accepted.');
            } catch (InvalidArgumentException) {
                $this->assertSame('catalog/a.jpg', Rows::image('product', $id));
                $this->assertSame('catalog/c.jpg', Rows::image('product', $other));
            }
        }
    }

    public function test_a_throwing_source_propagates(): void
    {
        $this->refs()->register(new ThrowingSource);

        $this->expectExceptionMessage('repoint failed');
        $this->refs()->repointMany(['catalog/a.jpg' => 'catalog/b.jpg']);
    }

    public function test_a_source_on_a_column_not_migrated_yet_skips_itself(): void
    {
        $this->demoGallery(false);
        DB::table('demo_gallery')->insert(['owner_id' => 1, 'path' => 'catalog/a.jpg']);
        $this->refs()->register(ColumnReference::path('demo_gallery', 'no_such_column', 'ghost'));

        $this->assertSame(0, $this->refs()->usage(['catalog/a.jpg'])['catalog/a.jpg']['total']);
        $this->assertSame([], array_filter($this->refs()->repointMany(['catalog/a.jpg' => 'catalog/b.jpg'])));
    }

    public function test_an_extra_column_not_migrated_yet_is_skipped_and_the_main_one_still_reads(): void
    {
        $this->demoGallery(false);
        $id = 7;
        DB::table('demo_gallery')->insert(['owner_id' => $id, 'path' => 'catalog/a.jpg']);
        $source = ColumnReference::path('demo_gallery', 'path', 'gallery', 'owner_id', true, ['no_such_column']);

        $this->assertSame(['catalog/a.jpg' => ['gallery:'.$id]], $source->owners(['catalog/a.jpg']));
        $this->assertSame(1, $source->repointMany(['catalog/a.jpg' => 'catalog/b.jpg']));
        $this->assertSame('catalog/b.jpg', DB::table('demo_gallery')->value('path'));
    }

    public function test_one_call_lists_the_columns_once_and_a_repoint_counts_rows_not_columns(): void
    {
        // A gallery that keeps a video's poster beside each entry, as an app may.
        $this->demoGallery();
        $id = 7;
        DB::table('demo_gallery')->insert(['owner_id' => $id, 'path' => 'catalog/a.jpg', 'poster_path' => 'catalog/a.jpg']);
        $source = ColumnReference::path('demo_gallery', 'path', 'gallery', 'owner_id', true, ['poster_path']);
        $listings = 0;
        DB::listen(function ($query) use (&$listings): void {
            if (stripos($query->sql, 'information_schema') !== false || stripos($query->sql, 'pragma') !== false) {
                $listings++;
            }
        });

        $this->assertSame(['catalog/a.jpg' => ['gallery:'.$id]], $source->owners(['catalog/a.jpg']));
        $this->assertSame(1, $listings);

        $listings = 0;
        // Both columns of the one row move: one row changed.
        $this->assertSame(1, $source->repointMany(['catalog/a.jpg' => 'catalog/b.jpg']));
        $this->assertSame(1, $listings);
        $this->assertSame(['catalog/b.jpg', 'catalog/b.jpg'], array_values((array) DB::table('demo_gallery')->first(['path', 'poster_path'])));
    }

    public function test_a_table_with_its_own_key_column_is_counted_and_repointed(): void
    {
        Schema::create('demo_things', function (Blueprint $table): void {
            $table->id('thing_id');
            $table->string('image')->nullable();
            $table->text('data')->nullable();
        });
        $a = DB::table('demo_things')->insertGetId(['image' => 'catalog/a.jpg', 'data' => '["catalog/a.jpg"]']);
        DB::table('demo_things')->insertGetId(['image' => 'catalog/b.jpg', 'data' => '["catalog/b.jpg"]']);
        $path = ColumnReference::path('demo_things', 'image', 'things', key: 'thing_id');
        $json = ColumnReference::json('demo_things', 'data', 'thing lists', key: 'thing_id');

        $this->assertSame(['catalog/a.jpg' => ['demo_things:'.$a]], $path->owners(['catalog/a.jpg']));
        $this->assertSame(['catalog/a.jpg' => ['demo_things:'.$a]], $json->owners(['catalog/a.jpg']));

        $this->assertSame(1, $path->repointMany(['catalog/a.jpg' => 'catalog/c.jpg']));
        $this->assertSame(1, $json->repointMany(['catalog/a.jpg' => 'catalog/c.jpg']));
        $this->assertSame(['catalog/c.jpg', 'catalog/b.jpg'], DB::table('demo_things')->orderBy('thing_id')->pluck('image')->all());
        $this->assertSame('["catalog/c.jpg"]', DB::table('demo_things')->where('thing_id', $a)->value('data'));
    }
}
