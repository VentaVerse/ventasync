<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\Magento\Models\MagentoListing;
use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Services\Magento\MagentoListingStates;
use Extensions\Magento\MagentoExtension;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakesMagento;
use Tests\TestCase;

class MagentoCatalogChangeTest extends TestCase
{
    use FakesMagento;
    use RefreshDatabase;

    private int $groupSeq = 0;

    private MagentoStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('magento');
        $manager->enable('magento');
        $this->app->register(MagentoExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->artisan('permissions:sync-catalog');

        $this->fakeMagento();
        $this->store = $this->magentoStore(['enabled' => false]);
    }

    private function user(bool $catalog = false): User
    {
        $keys = ['view_magento/listing', 'manage_magento/listing'];
        if ($catalog) {
            $keys[] = 'manage_catalog/product';
        }
        $group = UserGroup::create(['name' => 'Magento catalog change group ' . (++$this->groupSeq)]);
        $group->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function product(string $name, string $description): int
    {
        $id = DB::table('products')->insertGetId([
            'sku' => 'CC-' . uniqid(), 'quantity' => 5, 'price' => 130,
            'status' => 1, 'image' => 'catalog/strap.jpg', 'weight' => 0.05, 'length' => 2, 'width' => 2, 'height' => 1,
            'brand_id' => 0,
            'date_added' => now(), 'date_modified' => now()->subMinute(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => (int) config('catalog.default_language_id'),
            'name' => $name, 'description' => $description,
            'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $id;
    }

    private function listing(int $productId): MagentoListing
    {
        return MagentoListing::query()->create(['store_id' => $this->store->id, 'product_id' => $productId]);
    }

    private function editCatalog(int $productId, array $words): void
    {
        DB::table('product_descriptions')->where('product_id', $productId)->update($words);
        DB::table('products')->where('product_id', $productId)->update(['date_modified' => now()->addMinute()]);
    }

    private function route(string $name, int $productId): string
    {
        return route('ext.magento.listings.' . $name, ['store' => $this->store->id, 'productId' => $productId]);
    }

    public function test_a_new_listing_starts_as_a_copy_and_a_catalog_edit_shows_on_the_listing_page(): void
    {
        $pid = $this->product('Guitar strap', '<p>First words.</p>');
        $listing = $this->listing($pid);

        $this->assertSame('Guitar strap', $listing->name);
        $this->assertSame('<p>First words.</p>', $listing->description);
        $this->assertSame(['catalog/strap.jpg'], $listing->image_order);
        $this->assertSame([], $listing->fresh()->catalogChange());

        $this->editCatalog($pid, ['description' => '<p>Catalog words now.</p>']);

        $this->assertSame('<p>First words.</p>', $listing->fresh()->description, 'the listing keeps its own copy');
        $this->actingAs($this->user())->get($this->route('edit', $pid))
            ->assertOk()
            ->assertSee('data-lcx-open', false)
            ->assertSee('data-lcx-panel', false)
            ->assertSee('Catalog words now.')
            ->assertSee('Magento: Gear Depot');

        $states = MagentoListingStates::for((int) $this->store->id);
        $this->assertSame(1, $states->summary()['drift']);
        $this->assertSame([$pid], $states->productIdsIn('drift'));
        $this->assertSame('Master Catalog change', $states->forProducts([$pid])[$pid]->driftLabel());

        $this->actingAs($this->user())->get(route('ext.magento.listings.index', ['sync_status' => 'all', 'store' => $this->store->id]))
            ->assertOk()
            ->assertSee('Master Catalog change')
            ->assertSee('compare=1', false);
    }

    public function test_ignore_clears_the_catalog_change_and_keeps_the_listing(): void
    {
        $pid = $this->product('Guitar strap', '<p>Words.</p>');
        $this->listing($pid);
        $this->editCatalog($pid, ['name' => 'Guitar strap, renamed']);

        $this->actingAs($this->user())->post($this->route('catalog_change_ignore', $pid), ['back' => '/channels'])
            ->assertRedirect('/channels')
            ->assertSessionHas('status', 'Catalog change ignored.');

        $listing = MagentoListing::query()->where('product_id', $pid)->first();
        $this->assertSame('Guitar strap', $listing->name);
        $this->assertSame([], $listing->catalogChange());
        $this->actingAs($this->user())->get($this->route('edit', $pid))->assertOk()->assertDontSee('data-lcx-panel', false);
    }

    public function test_save_writes_only_the_listing_and_clears_the_catalog_change(): void
    {
        $pid = $this->product('Guitar strap', '<p>First words.</p>');
        $this->listing($pid);
        $this->editCatalog($pid, ['description' => '<p>Catalog words.</p>']);

        $this->actingAs($this->user(true))->post($this->route('catalog_change_save', $pid), [
            'back' => '/channels',
            'listing' => ['title' => 'Strap for the store', 'description' => '<p>Catalog words.</p>', 'description_edited' => '1', 'price' => '130'],
            'catalog' => ['title' => 'Guitar strap, catalog name', 'description_edited' => '0'],
        ])->assertRedirect($this->route('edit', $pid) . '?back=' . urlencode('/channels'))
            ->assertSessionHas('status', 'Saved.');

        $this->assertSame('Guitar strap', DB::table('product_descriptions')->where('product_id', $pid)->value('name'), 'nothing on a channel page writes the Master Catalog');
        $listing = MagentoListing::query()->where('product_id', $pid)->first();
        $this->assertSame('Strap for the store', $listing->name);
        $this->assertSame('<p>Catalog words.</p>', $listing->description);
        $this->assertNull($listing->price);
        $this->assertSame([], $listing->catalogChange());
    }

    public function test_a_listing_save_keeps_its_own_words_and_a_missing_listing_is_a_404(): void
    {
        $pid = $this->product('Guitar strap', '<p>First words.</p>');
        $this->listing($pid);
        $this->editCatalog($pid, ['name' => 'Guitar strap v2', 'description' => '<p>Newer words.</p>']);

        $this->actingAs($this->user())->put($this->route('update', $pid), ['markup_percent' => '5', 'description' => '<p>Newer words.</p>', 'description_edited' => '0'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $listing = MagentoListing::query()->where('product_id', $pid)->first();
        $this->assertSame('Guitar strap', $listing->name, 'a save without the field leaves the title alone');
        $this->assertSame('<p>First words.</p>', $listing->description, 'an untouched editor keeps the listing\'s words');

        $this->actingAs($this->user())->put($this->route('update', $pid), ['name' => ''])->assertSessionHasErrors('name');

        $other = $this->product('Capo', '<p>Capo words.</p>');
        $this->actingAs($this->user())->post($this->route('catalog_change_ignore', $other))->assertNotFound();
    }
}
