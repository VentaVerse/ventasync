<?php

namespace Extensions\OpenCart\Controllers;

use App\Channels\Listings\AddToStore;
use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use Extensions\OpenCart\Models\OpenCartListing;
use Extensions\OpenCart\Models\OpenCartListingLink;
use Extensions\OpenCart\Models\OpenCartStore;
use Extensions\OpenCart\Services\OpenCart\OpenCartClient;
use Extensions\OpenCart\Services\OpenCart\OpenCartListingStates;
use Extensions\OpenCart\Services\OpenCart\OpenCartProductsSource;
use Extensions\OpenCart\Services\OpenCart\OpenCartProductPush;
use Extensions\OpenCart\Services\OpenCart\OpenCartStoreProducts;
use Extensions\OpenCart\Services\OpenCartListingSort;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OpenCartListingController extends Controller
{
    use \App\Http\Controllers\Concerns\ComparesWithTheCatalog;
    use \App\Http\Controllers\Channels\Concerns\RefreshesListingLists;
    use \App\Http\Controllers\Concerns\ServesCategoryTree;

    protected function listingLists(): \App\Channels\Contracts\ListingLists
    {
        return app(\Extensions\OpenCart\Services\OpenCart\OpenCartListingLists::class);
    }

    protected function categoryChannel(): string
    {
        return 'opencart';
    }

    private ?array $ping = null;

    private function store(): OpenCartStore
    {
        return app('opencart.route-store');
    }

    private function live(OpenCartStore $store): bool
    {
        return (bool) $store->enabled && $store->isConnected();
    }

    protected function catalogChangeListing(int $productId): \Illuminate\Database\Eloquent\Model
    {
        $listing = OpenCartListing::query()->where('store_id', $this->store()->id)->where('product_id', $productId)->first();
        abort_if($listing === null, 404);

        return $listing;
    }

    protected function catalogChangeFallback(int $productId): string
    {
        return route('ext.opencart.listings.edit', ['store' => $this->store()->id, 'productId' => $productId]);
    }

    public function index(Request $request)
    {
        $store = $this->store();
        $storeId = (int) $store->id;
        $source = new OpenCartProductsSource($storeId, (string) $store->store_name);
        $filters = \App\Channels\Listings\ProductsFilters::from($request->query(), $source);
        $sortColumns = ['id' => 'p.product_id', 'product' => 'pd.name', 'quantity' => 'p.quantity', 'price' => 'p.price'];
        $sort = array_key_exists((string) $request->query('sort', 'id'), $sortColumns) ? (string) $request->query('sort', 'id') : 'id';
        $dir = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $states = OpenCartListingStates::for($storeId);
        $menuCounts = $filters->counts($source, fn () => $source->base());
        $query = $filters->query($source);
        $onChannel = (int) $source->linked((clone $query)->reorder())->distinct()->count('p.product_id');

        $sortMenu = OpenCartListingSort::columns($storeId);
        $order = \App\Channels\Listings\ListingSort::chosen($request, 'opencart.listings.' . $storeId);
        if ($request->filled('sort')) {
            $query->orderBy($sortColumns[$sort], $dir);
            if ($sortColumns[$sort] !== 'p.product_id') {
                $query->orderBy('p.product_id', 'asc');
            }
        } else {
            OpenCartListingSort::join($query, $storeId);
            \App\Channels\Listings\ListingSort::apply($query, $order, $sortMenu);
        }
        $products = $query->paginate(50)->withQueryString();
        foreach ($products as $row) {
            $row->name = html_entity_decode((string) ($row->name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $pageIds = $products->pluck('product_id')->map(fn ($v) => (int) $v)->all();
        $linksByProductId = OpenCartListingLink::query()->linked()->where('store_id', $storeId)->whereIn('product_id', $pageIds ?: [0])
            ->whereNotNull('opencart_product_id')->get()->keyBy(fn ($l) => (int) $l->product_id);
        $listingsByProductId = OpenCartListing::query()->where('store_id', $storeId)->whereIn('product_id', $pageIds ?: [0])->get()->keyBy(fn ($l) => (int) $l->product_id);

        return view('ext-opencart::listings.index', [
            'addPanel' => AddToStore::panel('opencart', $storeId, $store),
            'setting' => $store,
            'products' => $products,
            'rowTitles' => \App\Channels\Listings\ListingContent::rowTitles($products, $listingsByProductId),
            'sort' => $sort, 'dir' => $dir, 'filters' => $filters,
            'order' => $order, 'orderVariations' => \App\Channels\Listings\ListingSort::options(array_keys($sortMenu)),
            'variationRowsByProductId' => \App\Support\VariationRows::forListing($pageIds, 'opencart', $storeId),
            'linksByProductId' => $linksByProductId,
            'listingsByProductId' => $listingsByProductId,
            'listingStates' => $states->forProducts($pageIds),
            'rowErrors' => $states->errors($pageIds),
            'onChannel' => $onChannel,
            'liveTabError' => $this->live($store) ? null : 'Missing ' . $store->store_name . ' settings.',
            'statusMenu' => \App\Channels\Listings\StatusMenu::build([
                'url' => fn (array $params) => route('ext.opencart.listings.index', array_merge(['store' => $storeId], $params)),
                'query' => $request->query(),
                'filters' => $filters,
                'counts' => $menuCounts,
                'offers' => $source->offers(),
                'store' => $source->label(),
            ]),
        ]);
    }

    public function catalogSearch(Request $request)
    {
        $store = $this->store();
        $langId = (int) config('catalog.default_language_id');
        $q = trim((string) $request->query('q', ''));
        $limit = 25;
        $query = DB::table('products as p')
            ->leftJoin('product_descriptions as pd', fn ($j) => $j->on('p.product_id', '=', 'pd.product_id')->where('pd.language_id', '=', $langId))
            ->leftJoinSub(OpenCartStoreProducts::query((int) $store->id), 'os', 'os.product_id', '=', 'p.product_id')
            ->select('p.product_id', 'pd.name', 'p.image', 'p.sku', 'p.quantity', 'p.price', 'os.product_id as on_store_pid')
            ->where('p.status', 1);
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(fn ($sub) => $sub->where('pd.name', 'like', $like)->orWhere('p.sku', 'like', $like));
        }
        if (! $request->boolean('all')) {
            $query->whereNull('os.product_id');
        }
        $total = (clone $query)->count();
        $items = $query->orderBy('pd.name')->orderBy('p.product_id')->limit($limit)->get()->map(fn ($r) => [
            'id' => (int) $r->product_id,
            'name' => html_entity_decode((string) ($r->name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8') ?: 'Unnamed product',
            'sku' => (string) ($r->sku ?? ''),
            'quantity' => (int) ($r->quantity ?? 0),
            'price' => \App\Support\Money::base((float) ($r->price ?? 0)),
            'thumb' => trim((string) ($r->image ?? '')) !== '' ? \App\Services\Media\ImageCache::url((string) $r->image) : null,
            'on_store' => ! is_null($r->on_store_pid),
        ])->values();

        return response()->json(['total' => $total, 'shown' => $items->count(), 'limit' => $limit, 'items' => $items]);
    }

    public function addToStore(\App\Http\Requests\Channels\AddToStoreRequest $request)
    {
        $store = $this->store();
        $storeId = (int) $store->id;
        $result = AddToStore::add($store, $request->ids(), fn (int $pid) => OpenCartListing::query()->firstOrCreate(['store_id' => $storeId, 'product_id' => $pid]));

        return AddToStore::respond('opencart', $storeId, $result, route('ext.opencart.listings.index', ['store' => $storeId]));
    }

    public function addToStoreMoved()
    {
        return $this->toAddPanel();
    }

    private function toAddPanel()
    {
        return redirect()->route('ext.opencart.listings.index', ['store' => (int) $this->store()->id, 'add' => 1]);
    }

    public function edit(int $productId)
    {
        $store = $this->store();
        $product = $this->product($productId);
        abort_unless($product !== null, 404);
        $listing = OpenCartListing::query()->where('store_id', $store->id)->where('product_id', $productId)->first();
        if ($listing === null) {
            return AddToStore::openFor($this->toAddPanel());
        }
        $link = OpenCartListingLink::query()->linked()->where('store_id', $store->id)->where('product_id', $productId)->first();
        $hasVariations = OpenCartListing::catalogHasVariations($productId);

        return view('ext-opencart::listings.edit', \App\Channels\Listings\ListingImages::cardData($productId, $listing->image_order, $listing, 'opencart', (int) $store->id) + [
            'setting' => $store, 'product' => $product, 'sku' => trim((string) ($product->sku ?? '')),
            'listing' => $listing, 'link' => $link,
            'hasVariations' => $hasVariations,
            'shownCategoryId' => ($shown = OpenCartListing::categoryFor($listing)) !== null
                && \Extensions\OpenCart\Models\OpenCartCategory::query()->where('store_id', $store->id)->where('opencart_category_id', $shown)->exists() ? $shown : null,
            'pushPrice' => $listing->itemPriceFor((float) $product->price, $hasVariations),
            'descriptionTemplates' => \App\Models\DescriptionTemplate::forStore('opencart', (int) $store->id),
        ]);
    }

    private function product(int $productId): ?object
    {
        $langId = (int) config('catalog.default_language_id');

        return DB::table('products as p')
            ->leftJoin('product_descriptions as pd', fn ($j) => $j->on('p.product_id', '=', 'pd.product_id')->where('pd.language_id', '=', $langId))
            ->where('p.product_id', $productId)
            ->first(['p.product_id', 'p.sku', 'p.price', 'p.quantity', 'p.status', 'p.weight', 'p.length', 'p.width', 'p.height', 'p.image', 'pd.name', 'pd.description']);
    }

    public function update(Request $request, int $productId)
    {
        $store = $this->store();
        abort_unless($this->product($productId) !== null, 404);
        $current = OpenCartListing::query()->where('store_id', $store->id)->where('product_id', $productId)->first();
        if ($current === null) {
            return AddToStore::openFor($this->toAddPanel());
        }
        $data = $request->validate([
            'markup_percent' => 'nullable|numeric|min:0|max:1000',
            'markup_fixed' => 'nullable|numeric|min:0|max:1000000',
            'price' => 'nullable|numeric|min:0|max:99999999999',
            'weight' => 'nullable|numeric|min:0.001|max:99999',
            'package_length' => 'nullable|numeric|min:0.01|max:100000',
            'package_width' => 'nullable|numeric|min:0.01|max:100000',
            'package_height' => 'nullable|numeric|min:0.01|max:100000',
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string|max:20000',
            'description_prefix_id' => 'nullable|integer',
            'description_suffix_id' => 'nullable|integer',
            'watermark_template_id' => 'nullable|integer',
            'watermark_all_images' => 'nullable|boolean',
            'image_order' => 'nullable|string|max:20000',
            'opencart_category_id' => 'nullable|integer|min:0|max:4294967295',
        ]);

        $rawCategory = $data['opencart_category_id'] ?? null;
        $ownCategory = ($rawCategory === null || $rawCategory === '' || (int) $rawCategory === 0) ? null : (int) $rawCategory;
        if ($ownCategory !== null && ! \Extensions\OpenCart\Models\OpenCartCategory::query()->where('store_id', $store->id)->where('opencart_category_id', $ownCategory)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['opencart_category_id' => 'Pick one of this store\'s categories.']);
        }

        $templates = \App\Models\DescriptionTemplate::forStore('opencart', (int) $store->id)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $template = function ($value) use ($templates): ?int {
            $id = (int) ($value ?? 0);

            return in_array($id, $templates, true) ? $id : null;
        };

        $images = $request->has('image_order')
            ? ['image_order' => \App\Channels\Listings\ListingImages::submitted($productId, $data['image_order'] ?? null),
               'image_off' => \App\Channels\Listings\ListingImages::submittedOff($productId, $request->input('image_off'))]
            : [];
        $blank = fn ($v) => ($v === null || trim((string) $v) === '') ? null : $v;

        $content = [];
        if ($request->has('name')) {
            $content['name'] = \App\Channels\Listings\ListingContent::own($data['name'] ?? null);
        }
        if ($request->has('description')) {
            $content['description'] = \App\Channels\Listings\ListingContent::descriptionToSave($data['description'] ?? null, $current->description, $request->input('description_edited'));
        }
        $current->fill($images + $content + ($request->has('opencart_category_id') ? ['opencart_category_id' => $ownCategory] : []) + [
            'markup_percent' => $blank($data['markup_percent'] ?? null),
            'markup_fixed' => $blank($data['markup_fixed'] ?? null),
            'price' => OpenCartListing::catalogHasVariations($productId) ? null : $blank($data['price'] ?? null),
            'weight' => $blank($data['weight'] ?? null),
            'package_length' => $blank($data['package_length'] ?? null),
            'package_width' => $blank($data['package_width'] ?? null),
            'package_height' => $blank($data['package_height'] ?? null),
            'description_prefix_id' => $template($data['description_prefix_id'] ?? null),
            'description_suffix_id' => $template($data['description_suffix_id'] ?? null),
            ...\App\Channels\Listings\ListingImages::submittedWatermark($request, 'opencart', (int) $store->id),
        ])->save();

        if ($request->boolean('push_after')) {
            $held = \App\Channels\Push\PushLock::hold('opencart', (int) $store->id, $productId);
            if ($held === null) {
                return redirect()->back()->with('warning', 'Saved, but not pushed: ' . \App\Channels\Push\PushLock::BUSY);
            }
            try {
                return $this->push($request, $productId);
            } finally {
                $held->release();
            }
        }

        $back = \App\Support\BackTo::safe($request->input('back'), '');

        return redirect()->route('ext.opencart.listings.edit', ['store' => $store->id, 'productId' => $productId] + ($back !== '' ? ['back' => $back] : []))
            ->with('status', 'Listing saved.');
    }

    public function push(Request $request, int $productId)
    {
        $store = $this->store();
        if (! OpenCartListing::query()->where('store_id', $store->id)->where('product_id', $productId)->exists()) {
            return AddToStore::openFor($this->toAddPanel());
        }
        if (! $this->live($store)) {
            return redirect()->back()->with('error', 'That store is turned off or has no keys, so nothing was sent to it.');
        }
        $answer = $this->pushOne($store, $productId);
        if (! $answer['ok']) {
            return redirect()->back()->with('error', 'Push failed: ' . $answer['message']);
        }
        $back = \App\Support\BackTo::safe($request->input('back'), '');

        return ($back !== '' ? redirect()->to($back) : redirect()->route('ext.opencart.listings.edit', ['store' => $store->id, 'productId' => $productId]))
            ->with(! empty($answer['warning']) ? 'warning' : 'status', trim($answer['message'] . ' ' . ($answer['note'] ?? '')));
    }

    private function pushOne(OpenCartStore $store, int $productId): array
    {
        $listing = OpenCartListing::query()->where('store_id', $store->id)->where('product_id', $productId)->first();
        if ($listing === null) {
            return ['ok' => false, 'message' => AddToStore::NOT_ON_STORE];
        }
        $client = new OpenCartClient($store);
        $ping = $this->ping ??= $client->ping();
        if (! ($ping['ok'] ?? false)) {
            $reason = 'Cannot connect to ' . $store->store_name . ': ' . OpenCartClient::errorText($ping['body']['error'] ?? null, 'no answer') . '.';
            OpenCartListingStates::for((int) $store->id)->recordOutcome($productId, $reason);

            return ['ok' => false, 'message' => $reason];
        }
        $result = (new OpenCartProductPush($client, $store))->push([$productId]);
        if ($result['failed'] > 0) {
            return ['ok' => false, 'message' => OpenCartClient::errorText($result['errors'][0]['error'] ?? null, 'It gave no answer.')];
        }
        ActivityLogger::log('pushed', 'OpenCartListing', (int) $listing->id, ($result['created'] > 0 ? 'Created' : 'Updated') . ' product #' . $productId . ' on ' . $store->store_name);
        $note = (string) ($result['notices'][$productId] ?? '');

        return ['ok' => true, 'message' => ($result['created'] > 0 ? 'Created on ' : 'Updated on ') . $store->store_name . '.']
            + ($note !== '' ? ['warning' => true, 'note' => $note] : []);
    }

    public function bulkPush(Request $request)
    {
        $store = $this->store();
        if (! $this->live($store)) {
            return redirect()->back()->with('error', 'That store is turned off or has no keys, so nothing was sent to it.');
        }
        $answer = \App\Channels\Push\BulkPushRun::over(
            (array) $request->input('product_ids', []),
            (string) $store->store_name,
            fn (int $productId) => $this->pushOne($store, $productId)
        );

        return redirect()->back()->with($answer['key'], $answer['message']);
    }

    public function pushStock(int $productId)
    {
        return $this->figures([$productId], 'stock');
    }

    public function pushPrice(int $productId)
    {
        return $this->figures([$productId], 'price');
    }

    public function bulkPushStock(Request $request)
    {
        return $this->figures($this->tickedIds($request), 'stock');
    }

    public function bulkPushPrices(Request $request)
    {
        return $this->figures($this->tickedIds($request), 'price');
    }

    private function figures(array $ids, string $kind)
    {
        $store = $this->store();
        if (! $this->live($store)) {
            return redirect()->back()->with('error', 'That store is turned off or has no keys, so nothing was sent to it.');
        }
        if ($ids === []) {
            return redirect()->back()->with('error', 'No products selected.');
        }
        $linked = OpenCartStoreProducts::pushable((int) $store->id)->whereIn('l.product_id', $ids)->pluck('l.product_id')->map(fn ($v) => (int) $v)->all();
        $skipped = count($ids) - count($linked);
        $sync = new OpenCartProductPush(new OpenCartClient($store), $store);
        $log = $linked === [] ? null : ($kind === 'price' ? $sync->pushPrices($linked) : $sync->pushQuantities($linked));
        if ($log !== null && $log->status === 'failed') {
            return redirect()->back()->with('error', ($kind === 'price' ? 'Price' : 'Stock') . ' push failed: ' . ($log->error_message ?: 'OpenCart did not answer.'));
        }
        $ok = (int) ($log->records_updated ?? 0);
        $failed = (int) ($log->records_failed ?? 0);
        $msg = ($kind === 'price' ? 'Price' : 'Stock') . " pushed to {$store->store_name}: {$ok} updated" . ($failed > 0 ? ", {$failed} failed" : '') . ($skipped > 0 ? ", {$skipped} skipped (not linked)" : '') . '.';

        return redirect()->back()->with($failed > 0 ? ($ok > 0 ? 'warning' : 'error') : 'status', $msg);
    }

    public function removeFromStore(int $productId)
    {
        $store = $this->store();
        abort_unless(OpenCartStoreProducts::has((int) $store->id, $productId), 404);
        $this->forget((int) $store->id, $productId);

        return redirect()->back()->with('status', "Removed product #{$productId} from this channel. Anything already on {$store->store_name} stays up until you delete it there.");
    }

    public function bulkRemoveFromStore(Request $request)
    {
        $store = $this->store();
        $n = 0;
        foreach ($this->tickedIds($request) as $pid) {
            if (! OpenCartStoreProducts::has((int) $store->id, $pid)) {
                continue;
            }
            $this->forget((int) $store->id, $pid);
            $n++;
        }

        return redirect()->back()->with('status', "Removed {$n} " . ($n === 1 ? 'product' : 'products') . " from this channel. Anything already on {$store->store_name} stays up until you delete it there.");
    }

    private function forget(int $storeId, int $productId): void
    {
        DB::transaction(function () use ($storeId, $productId) {
            OpenCartListing::query()->where('store_id', $storeId)->where('product_id', $productId)->delete();
            OpenCartListingLink::query()->linked()->where('store_id', $storeId)->where('product_id', $productId)->update(['unlinked_at' => now()]);
        });
    }

    private function tickedIds(Request $request): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array) $request->input('product_ids', [])), fn ($v) => $v > 0)));
    }
}
