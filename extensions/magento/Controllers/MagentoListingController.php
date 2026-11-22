<?php

namespace Extensions\Magento\Controllers;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use Extensions\Magento\Models\MagentoListing;
use Extensions\Magento\Models\MagentoProductGroup;
use Extensions\Magento\Models\MagentoProductGroupProduct;
use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Services\Magento\MagentoClient;
use Extensions\Magento\Services\Magento\MagentoLinkCheck;
use Extensions\Magento\Services\Magento\MagentoListingMirror;
use Extensions\Magento\Services\Magento\MagentoListingStates;
use Extensions\Magento\Services\Magento\MagentoProductPush;
use Extensions\Magento\Services\Magento\MagentoStoreProducts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MagentoListingController extends Controller
{
    use \App\Http\Controllers\Channels\Concerns\RefreshesListingLists;

    protected function listingLists(): \App\Channels\Contracts\ListingLists
    {
        return app(\Extensions\Magento\Services\Magento\MagentoListingLists::class);
    }

    use \App\Http\Controllers\Concerns\ServesCategoryTree;

    protected function categoryChannel(): string
    {
        return 'magento';
    }
    use \App\Http\Controllers\Concerns\ComparesWithTheCatalog;

    protected function catalogChangeListing(int $productId): \Illuminate\Database\Eloquent\Model
    {
        $store = app('magento.route-store');
        $listing = MagentoListing::query()->where('store_id', $store->id)->where('product_id', $productId)->first();
        abort_if($listing === null, 404);

        return $listing;
    }

    protected function catalogChangeFallback(int $productId): string
    {
        return route('ext.magento.listings.edit', ['store' => app('magento.route-store')->id, 'productId' => $productId]);
    }

    public function index(Request $request)
    {
        $store = app('magento.route-store');
        $langId = (int) config('catalog.default_language_id');
        $q = trim((string) $request->query('q', ''));
        $groupFilter = \App\Channels\Listings\StatusMenu::group($request->query('group'));
        $catalogStatus = (string) $request->query('catalog_status', 'all');
        $syncStatus = (string) $request->query('sync_status', \App\Channels\Listings\StatusMenu::DEFAULT);
        $syncStatus = ['listed' => 'uploaded', 'not_listed' => 'not_uploaded'][$syncStatus] ?? $syncStatus;
        if ($syncStatus !== 'error') {
            $syncStatus = \App\Channels\Listings\StatusMenu::stand($syncStatus);
        }
        $failedFlag = $request->boolean('failed') || $syncStatus === 'error';
        $changeFlag = $request->boolean('change');
        if ($syncStatus === 'error') {
            $syncStatus = 'all';
        }
        $tab = (string) $request->query('store_tab', 'all');
        if (! array_key_exists($tab, MagentoListingMirror::TABS)) {
            $tab = 'all';
        }
        $sortColumns = ['id' => 'p.product_id', 'product' => 'pd.name', 'quantity' => 'p.quantity', 'price' => 'p.price'];
        $sort = array_key_exists((string) $request->query('sort', 'id'), $sortColumns) ? (string) $request->query('sort', 'id') : 'id';
        $dir = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $mirror = MagentoListingMirror::for($store);
        $liveCounts = [];
        $liveCheckedAt = $mirror->checkedAt();

        $liveTabError = ($store->enabled && $store->isConnected()) ? null : 'Missing ' . $store->store_name . ' settings.';

        $scopeIds = MagentoStoreProducts::ids((int) $store->id);
        $linkedProductIds = MagentoListingLink::query()->where('store_id', $store->id)->whereNull('product_variation_value_id')->pluck('product_id')->map(fn ($v) => (int) $v)->all();
        $groupsByProductId = DB::table('ch_magento_product_group_products as gp')
            ->join('ch_magento_product_groups as g', 'g.id', '=', 'gp.magento_product_group_id')
            ->where('g.store_id', $store->id)
            ->get(['gp.product_id', 'g.id', 'g.name'])->groupBy('product_id')
            ->map(fn ($rows) => $rows->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name])->all());

        $query = DB::table('products as p')
            ->leftJoin('product_descriptions as pd', fn ($j) => $j->on('p.product_id', '=', 'pd.product_id')->where('pd.language_id', '=', $langId))
            ->leftJoin('brands as m', 'p.brand_id', '=', 'm.brand_id')
            ->whereIn('p.product_id', $scopeIds ?: [0])
            ->select('p.product_id', 'pd.name', 'p.image', 'p.sku', 'p.price', 'p.quantity', 'p.status', 'm.name as brand_name');
        $groupedIds = MagentoProductGroupProduct::query()
            ->whereIn('magento_product_group_id', MagentoProductGroup::query()->where('store_id', $store->id)->select('id'))
            ->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        $applyGroup = function ($query, string $choice) use ($groupedIds) {
            if ($choice === 'none') {
                return $groupedIds === [] ? $query : $query->whereNotIn('p.product_id', $groupedIds);
            }
            if ($choice === 'all') {
                return $query;
            }
            $ids = MagentoProductGroupProduct::query()->where('magento_product_group_id', (int) $choice)
                ->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all();

            return $query->whereIn('p.product_id', $ids ?: [0]);
        };
        if ($catalogStatus === 'enabled') {
            $query->where('p.status', 1);
        } elseif ($catalogStatus === 'disabled') {
            $query->where('p.status', 0);
        }
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('pd.name', 'like', '%' . $q . '%')->orWhere('p.sku', 'like', '%' . $q . '%')
                ->orWhereIn('p.product_id', MagentoListing::query()->where('store_id', $store->id)->where('name', 'like', '%' . $q . '%')->select('product_id')));
        }
        $states = MagentoListingStates::for((int) $store->id);
        $troubleFilter = \App\Channels\Listings\ListingTrouble::asked($request->query('state'));
        if ($troubleFilter !== null) {
            $query->whereIn('p.product_id', MagentoListingStates::for((int) $store->id)->productIdsIn($troubleFilter) ?: [0]);
        }

        $listed = fn ($query) => $query->whereIn('p.product_id', $linkedProductIds ?: [0]);
        $notListed = fn ($query) => $query->whereNotIn('p.product_id', $linkedProductIds ?: [0]);
        $applySync = function ($query, string $status) use ($listed, $notListed) {
            match ($status) {
                'uploaded' => $listed($query),
                'not_uploaded' => $notListed($query),
                default => $query,
            };

            return $query;
        };

        $errored = $states->erroredProductIds();
        $changed = $states->productIdsIn('drift');

        $applyMenu = function ($query) use ($applySync, $applyGroup, $syncStatus, $groupFilter, $failedFlag, $changeFlag, $errored, $changed) {
            $applyGroup($query, $groupFilter);
            $applySync($query, $syncStatus);
            if ($failedFlag) {
                $query->whereIn('p.product_id', $errored ?: [0]);
            }
            if ($changeFlag) {
                $query->whereIn('p.product_id', $changed ?: [0]);
            }

            return $query;
        };
        $applyTab = function ($query) use ($tab, $store, $linkedProductIds) {
            if ($tab !== 'all') {
                $query->whereIn('p.product_id', MagentoListing::query()->where('store_id', $store->id)
                    ->whereIn('product_id', $linkedProductIds ?: [0])
                    ->where('live_status', MagentoListingMirror::TABS[$tab][1])
                    ->select('product_id'));
            }

            return $query;
        };
        $tabCounts = function ($query) use ($store, $linkedProductIds): array {
            $byStatus = MagentoListing::query()->where('store_id', $store->id)
                ->whereIn('product_id', $linkedProductIds ?: [0])
                ->whereIn('product_id', (clone $query)->select('p.product_id'))
                ->whereNotNull('live_status')
                ->selectRaw('live_status, COUNT(DISTINCT product_id) as n')->groupBy('live_status')
                ->pluck('n', 'live_status');
            $out = [];
            foreach (MagentoListingMirror::TABS as $key => [$label, $status]) {
                if ($status !== null) {
                    $out[$key] = (int) ($byStatus[$status] ?? 0);
                }
            }

            return $out;
        };

        $menuBase = $applyTab(clone $query);
        $withFlags = function ($sub) use ($failedFlag, $changeFlag, $errored, $changed) {
            if ($failedFlag) {
                $sub->whereIn('p.product_id', $errored ?: [0]);
            }
            if ($changeFlag) {
                $sub->whereIn('p.product_id', $changed ?: [0]);
            }

            return $sub;
        };

        $standBase = $withFlags($applyGroup(clone $menuBase, $groupFilter));
        $menuCounts = ['all' => (clone $standBase)->count()];
        foreach (['not_uploaded', 'uploaded'] as $status) {
            $menuCounts[$status] = $applySync(clone $standBase, $status)->count();
        }
        $filterBase = fn () => $applySync($applyGroup(clone $menuBase, $groupFilter), $syncStatus);
        $failedIn = $filterBase();
        if ($changeFlag) {
            $failedIn->whereIn('p.product_id', $changed ?: [0]);
        }
        $menuCounts['failed'] = $failedIn->whereIn('p.product_id', $errored ?: [0])->count();
        $changeIn = $filterBase();
        if ($failedFlag) {
            $changeIn->whereIn('p.product_id', $errored ?: [0]);
        }
        $menuCounts['change'] = $changeIn->whereIn('p.product_id', $changed ?: [0])->count();

        $railBase = clone $menuBase;
        $menuCounts['store'] = (clone $railBase)->count();
        $groupRail = [];
        foreach (MagentoProductGroup::query()->where('store_id', $store->id)->orderBy('name')->get(['id', 'name']) as $group) {
            $groupRail[] = [
                'id' => (string) $group->id,
                'name' => (string) $group->name,
                'count' => $applyGroup(clone $railBase, (string) $group->id)->count(),
            ];
        }
        $groupRail[] = [
            'id' => 'none',
            'name' => \App\Channels\Listings\StatusMenu::UNGROUPED,
            'count' => $applyGroup(clone $railBase, 'none')->count(),
        ];

        $tabBase = $applyMenu(clone $query);
        $catalogTotal = (clone $tabBase)->count();
        $liveCounts = $tabCounts($tabBase);

        $applyMenu($query);
        $applyTab($query);
        $storeId = \App\Channels\Listings\ListingStore::id('magento');
        $sortMenu = \Extensions\Magento\Services\MagentoListingSort::columns($storeId);
        $order = \App\Channels\Listings\ListingSort::chosen($request, 'magento.listings.' . $storeId);
        if ($request->filled('sort')) {
            $query->orderBy($sortColumns[$sort], $dir);
            if ($sortColumns[$sort] !== 'p.product_id') {
                $query->orderBy('p.product_id', 'asc');
            }
        } else {
            \Extensions\Magento\Services\MagentoListingSort::join($query, $storeId);
            \App\Channels\Listings\ListingSort::apply($query, $order, $sortMenu);
        }
        $products = $query->paginate(50)->withQueryString();
        foreach ($products as $row) {
            $row->name = html_entity_decode((string) ($row->name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $pageIds = $products->pluck('product_id')->map(fn ($v) => (int) $v)->all();
        $linksByProductId = MagentoListingLink::query()->where('store_id', $store->id)->whereIn('product_id', $pageIds ?: [0])->whereNull('product_variation_value_id')->get()->keyBy(fn ($l) => (int) $l->product_id);
        $fillError = null;
        if ($store->enabled && $store->isConnected() && $linksByProductId->isNotEmpty() && $mirror->fillBlanks($linksByProductId, 10, $fillError) > 0) {
            $liveCounts = $tabCounts($tabBase);
            $liveCheckedAt = $mirror->checkedAt();
        }
        if ($fillError !== null) {
            session()->now('error', \App\Channels\Listings\BlankFillRefusal::sentence((string) $store->store_name, $fillError));
        }
        $listingsByProductId = MagentoListing::query()->where('store_id', $store->id)->whereIn('product_id', $pageIds ?: [0])->get()->keyBy(fn ($l) => (int) $l->product_id);

        return view('ext-magento::listings.index', [
            'setting' => $store,
            'products' => $products,
            'rowTitles' => \App\Channels\Listings\ListingContent::rowTitles($products, $listingsByProductId),
            'q' => $q, 'sort' => $sort, 'dir' => $dir,
            'order' => $order, 'orderVariations' => \App\Channels\Listings\ListingSort::options(array_keys($sortMenu)),
            'groupFilter' => $groupFilter, 'catalogStatus' => $catalogStatus, 'syncStatus' => $syncStatus,
            'allGroups' => MagentoProductGroup::query()->where('store_id', $store->id)->orderBy('name')->pluck('name', 'id'),
            'groupsByProductId' => $groupsByProductId,
            'variationRowsByProductId' => \App\Support\VariationRows::forListing($pageIds, 'magento', (int) $store->id),
            'linksByProductId' => $linksByProductId,
            'listingsByProductId' => $listingsByProductId,
            'listingStates' => $states->forProducts($pageIds),
            'rowErrors' => $states->errors($pageIds),
            'storeTab' => $tab,
            'tabDefs' => $this->storeTabDefs($liveCounts, $tab),
            'catalogTotal' => $catalogTotal,
            'liveCounts' => $liveCounts,
            'liveCheckedAt' => $liveCheckedAt,
            'liveTabError' => $liveTabError,
            'troubleFilter' => $troubleFilter,
            'failedFlag' => $failedFlag,
            'changeFlag' => $changeFlag,
            'statusMenu' => \App\Channels\Listings\StatusMenu::build([
                'url' => fn (array $params) => route('ext.magento.listings.index', array_merge(['store' => $store->id], $params)),
                'query' => $request->query(),
                'sync' => $syncStatus,
                'failed' => $failedFlag,
                'change' => $changeFlag,
                'counts' => $menuCounts,
                'group' => $groupFilter,
                'groups' => $groupRail,
                'newGroup' => route('ext.magento.product-groups.create', ['store' => $store->id]),
                'store' => (string) $store->store_name,
            ]),
        ]);
    }

    private function storeTabDefs(array $counts, string $current): array
    {
        $defs = [];
        foreach (MagentoListingMirror::TABS as $key => [$label, $status]) {
            if ($status === null) {
                continue;
            }
            $defs[$key] = $label;
        }

        return $defs;
    }

    private function readyByProduct(int $storeId, array $scopeIds): array
    {
        return array_map(fn (array $a) => (bool) $a['ready'], $this->readinessRich($storeId, $scopeIds));
    }

    private function gapsByProduct(int $storeId, array $scopeIds): array
    {
        return array_map(
            fn (array $a) => array_values(array_map(fn ($g) => (string) ($g['code'] ?? ''), (array) $a['gaps'])),
            $this->readinessRich($storeId, $scopeIds)
        );
    }

    private array $readinessRich = [];

    private function readinessRich(int $storeId, array $scopeIds): array
    {
        if (isset($this->readinessRich[$storeId])) {
            return $this->readinessRich[$storeId];
        }
        $ids = array_values(array_unique(array_map('intval', $scopeIds)));

        return $this->readinessRich[$storeId] = \App\Channels\Listings\ReadinessCache::resolve(
            'magento', $storeId, $ids,
            fn (array $x) => $this->magentoReadinessStamps($x),
            fn (array $x) => $this->magentoReadinessCompute($x),
        );
    }

    private function magentoReadinessStamps(array $ids): array
    {
        $prod = DB::table('products')->whereIn('product_id', $ids)->pluck('date_modified', 'product_id');

        $out = [];
        foreach ($ids as $pid) {
            $out[(int) $pid] = md5((string) ($prod[$pid] ?? ''));
        }

        return $out;
    }

    private function magentoReadinessCompute(array $ids): array
    {
        $readiness = \Extensions\Magento\Services\Magento\MagentoListingReadiness::forProducts($ids);
        $out = [];
        foreach ($ids as $pid) {
            $answer = $readiness[(int) $pid] ?? null;
            $gaps = array_values((array) ($answer['gaps'] ?? []));
            $out[(int) $pid] = ['ready' => $answer !== null && $gaps === [], 'gaps' => $gaps];
        }

        return $out;
    }

    public function importPage(Request $request)
    {
        $store = app('magento.route-store');
        $fetched = null;
        $fetchError = null;
        if ($request->boolean('fetch')) {
            [$fetched, $fetchError] = $this->fetchUnmatched($store);
        }

        return view('ext-magento::products.import', ['setting' => $store, 'fetched' => $fetched, 'fetchError' => $fetchError]);
    }

    private function fetchUnmatched($store): array
    {
        if (! $store->enabled || ! $store->isConnected()) {
            return [null, 'That store is turned off or has no keys, so nothing was fetched.'];
        }
        $client = MagentoClient::forStore($store);
        $known = $this->knownSkus();
        $mediaBase = \Extensions\Magento\Services\Magento\MagentoItemImport::mediaBase($client);
        $found = 0;
        $rows = [];
        $page = 1;
        $query = ['fields' => 'items[id,sku,name,type_id,media_gallery_entries,extension_attributes],total_count'];
        do {
            $answer = $client->get('products', MagentoClient::search([['type_id', 'simple,configurable', 'in'], ['visibility', '1', 'neq']], $page, MagentoClient::PAGE_SIZE) + $query);
            if (! ($answer['ok'] ?? false) || ! is_array($answer['body'])) {
                return [null, $store->store_name . ' did not answer the fetch: ' . \Extensions\Magento\Services\Magento\MagentoAnswer::text($answer)
                    . ($found > 0 ? " ({$found} products were read before it stopped.)" : '')];
            }
            $items = array_values(array_filter((array) ($answer['body']['items'] ?? []), 'is_array'));
            foreach ($items as $item) {
                $found++;
                $sku = trim((string) ($item['sku'] ?? ''));
                if ($sku !== '' && isset($known[strtolower($sku)])) {
                    continue;
                }
                $entry = $item['media_gallery_entries'][0] ?? null;
                $rows[] = [
                    'ref' => (int) $item['id'],
                    'sku' => $sku,
                    'skus' => $sku !== '' ? [$sku] : [],
                    'name' => Str::limit(html_entity_decode((string) ($item['name'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 250, ''),
                    'image_url' => is_array($entry) ? \Extensions\Magento\Services\Magento\MagentoItemImport::pictureUrl($mediaBase, $entry) : '',
                    'variants' => count((array) ($item['extension_attributes']['configurable_product_links'] ?? [])),
                ];
            }
            $pages = $client->totalPages($answer, MagentoClient::PAGE_SIZE);
            $page++;
        } while ($page <= $pages && count($items) > 0 && $page <= 100);

        return [['found' => $found, 'rows' => $rows], null];
    }

    private function knownSkus(): \Illuminate\Support\Collection
    {

        return collect()
            ->merge(DB::table('products')->whereNotNull('sku')->where('sku', '!=', '')->pluck('sku'))
            ->merge(DB::table('product_variation_values')->whereNotNull('sku')->where('sku', '!=', '')->pluck('sku'))
            ->merge(DB::table('product_variations')->whereNotNull('sku')->where('sku', '!=', '')->pluck('sku'))
            ->map(fn ($v) => strtolower(trim((string) $v)))
            ->flip();
    }

    public function importOne(Request $request)
    {
        $store = app('magento.route-store');
        $data = $request->validate(['ref' => 'required|integer|min:1']);
        if (! $store->isConnected()) {
            return back()->with('error', 'Save the store\'s keys first.');
        }
        $r = \Extensions\Magento\Services\Magento\MagentoItemImport::for($store)->import((int) $data['ref']);

        return back()->with($r['ok'] ? 'status' : 'error', $r['message']);
    }

    public function importSelected(Request $request)
    {
        $store = app('magento.route-store');
        $data = $request->validate(['refs' => 'required|array|min:1', 'refs.*' => 'integer|min:1']);
        if (! $store->isConnected()) {
            return back()->with('error', 'Save the store\'s keys first.');
        }
        $import = \Extensions\Magento\Services\Magento\MagentoItemImport::for($store);
        $refs = array_values(array_unique(array_map('intval', $data['refs'])));
        $done = 0;
        $failed = [];
        $missing = 0;
        foreach ($refs as $ref) {
            $r = $import->import($ref);
            ($r['ok'] ?? false) ? $done++ : $failed[] = $ref . ': ' . ($r['message'] ?? 'not imported');
            $missing += (int) ($r['missing_pictures'] ?? 0);
        }
        $line = \App\Support\BulkImportSummary::line($done, count($refs), $failed);
        if ($missing > 0) {
            $line['message'] .= ' ' . $missing . ' ' . Str::plural('picture', $missing) . ' could not be downloaded from ' . $store->store_name . '; add ' . ($missing === 1 ? 'it' : 'them') . ' to the Master Catalog products.';
        }

        return back()->with($line['tone'], $line['message']);
    }

    public function linkItem(Request $request)
    {
        $store = app('magento.route-store');
        $data = $request->validate(['ref' => 'required|integer|min:1', 'sku' => 'nullable|string|max:191', 'product_id' => 'required|integer|min:1']);
        if (! DB::table('products')->where('product_id', (int) $data['product_id'])->exists()) {
            return back()->with('error', 'That Master Catalog product does not exist.');
        }
        $held = MagentoListingLink::query()->where('store_id', $store->id)->where('product_id', (int) $data['product_id'])
            ->whereNull('product_variation_value_id')->whereNotNull('magento_product_id')->first();
        if ($held && (int) $held->magento_product_id !== (int) $data['ref']) {
            return back()->with('error', 'Master Catalog product #' . $data['product_id'] . ' is already linked to Magento product ' . $held->magento_product_id . '. Unlink it first.');
        }
        $clash = MagentoProductPush::for($store)->linkProductTo((int) $data['product_id'], (int) $data['ref'], (string) ($data['sku'] ?? ''));
        if ($clash) {
            return back()->with('error', $clash);
        }
        MagentoListing::query()->firstOrCreate(['store_id' => $store->id, 'product_id' => (int) $data['product_id']]);

        return back()->with('status', 'Linked store product ' . (int) $data['ref'] . ' to Master Catalog product #' . (int) $data['product_id'] . '.');
    }

    public function searchCatalog(Request $request)
    {
        $store = app('magento.route-store');

        return response()->json(\App\Support\CatalogPickerSearch::items((string) $request->query('q', ''), function (array $ids) use ($store) {
            return MagentoListingLink::query()->where('store_id', $store->id)->whereIn('product_id', $ids)
                ->whereNull('product_variation_value_id')->whereNotNull('magento_product_id')
                ->get(['product_id', 'magento_product_id'])
                ->mapWithKeys(fn ($l) => [(int) $l->product_id => 'Magento product ' . $l->magento_product_id])->all();
        }));
    }

    public function catalogSearch(Request $request)
    {
        $store = app('magento.route-store');
        $langId = (int) config('catalog.default_language_id');
        $q = trim((string) $request->query('q', ''));
        $showAll = $request->boolean('all');
        $limit = 25;
        $query = DB::table('products as p')
            ->leftJoin('product_descriptions as pd', fn ($j) => $j->on('p.product_id', '=', 'pd.product_id')->where('pd.language_id', '=', $langId))
            ->leftJoinSub(MagentoStoreProducts::query((int) $store->id), 'os', 'os.product_id', '=', 'p.product_id')
            ->select('p.product_id', 'pd.name', 'p.image', 'p.sku', 'p.quantity', 'p.price', 'os.product_id as on_store_pid')
            ->where('p.status', 1);
        if ($q !== '') {
            $query->where(fn ($sub) => $sub->where('pd.name', 'like', '%' . $q . '%')->orWhere('p.sku', 'like', '%' . $q . '%'));
        }
        if (! $showAll) {
            $query->whereNull('os.product_id');
        }
        $total = (clone $query)->count();
        $rows = $query->orderBy('pd.name')->orderBy('p.product_id')->limit($limit)->get();
        $items = $rows->map(fn ($r) => [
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

    public function addToStore(Request $request, int $productId)
    {
        $store = app('magento.route-store');
        abort_unless(DB::table('products')->where('product_id', $productId)->exists(), 404);
        $wasOn = MagentoStoreProducts::has((int) $store->id, $productId);
        MagentoListing::query()->firstOrCreate(['store_id' => $store->id, 'product_id' => $productId]);

        $groupId = (int) $request->input('group', 0);
        if ($groupId > 0) {
            \App\Channels\OneGroupRule::place('ch_magento_product_group_products', 'magento_product_group_id', 'ch_magento_product_groups', 'store_id', (int) $store->id, $groupId, $productId);
        }
        if ($request->wantsJson()) {
            return response()->json(['ok' => true, 'product_id' => $productId, 'added' => ! $wasOn]);
        }

        return redirect()->back()->with('status', 'Added to this store. Configure and push it from Products whenever you are ready.');
    }

    public function addToStoreBulk(Request $request)
    {
        $store = app('magento.route-store');
        $data = $request->validate(['product_ids' => ['required', 'array'], 'product_ids.*' => ['integer']]);
        $valid = DB::table('products')->whereIn('product_id', array_map('intval', $data['product_ids']))->pluck('product_id')->all();
        $added = 0;
        foreach ($valid as $pid) {
            $wasOn = MagentoStoreProducts::has((int) $store->id, (int) $pid);
            MagentoListing::query()->firstOrCreate(['store_id' => $store->id, 'product_id' => (int) $pid]);
            $added += $wasOn ? 0 : 1;
        }

        return redirect()->back()->with('status', number_format($added) . ' ' . Str::plural('product', $added) . ' added to this store.');
    }

    public function removeFromStore(int $productId)
    {
        $store = app('magento.route-store');
        abort_unless(MagentoStoreProducts::has((int) $store->id, $productId), 404);
        $magentoIds = MagentoListingLink::query()->where('store_id', $store->id)->where('product_id', $productId)->whereNull('product_variation_value_id')->pluck('magento_product_id')->filter()->unique();
        MagentoListingStates::for((int) $store->id)->clearErrors([$productId]);
        MagentoProductGroupProduct::query()->where('product_id', $productId)
            ->whereIn('magento_product_group_id', MagentoProductGroup::query()->where('store_id', $store->id)->select('id'))->delete();
        MagentoListing::query()->where('store_id', $store->id)->where('product_id', $productId)->delete();
        MagentoListingLink::query()->where('store_id', $store->id)->where('product_id', $productId)->delete();

        return redirect()->back()->with('status', "Removed product #{$productId} from this store." . ($magentoIds->isNotEmpty()
            ? ' It no longer syncs; Magento product ' . $magentoIds->implode(', ') . ' stays up until you remove it there.'
            : ' It no longer syncs.'));
    }

    public function refreshStatus()
    {
        $store = app('magento.route-store');
        if (! $store->enabled || ! $store->isConnected()) {
            return redirect()->back()->with('error', 'That store is turned off or has no keys, so it was not asked.');
        }
        $result = MagentoListingMirror::for($store)->refresh();
        if ($result['error'] !== null) {
            return redirect()->back()->with('error', $result['error'] . ' The statuses shown are from the last refresh.');
        }
        $checked = app(\Extensions\Magento\Services\Magento\MagentoLinkCheck::class)->runNext($store);
        $parts = [];
        foreach ($result['counts'] as $status => $n) {
            $parts[] = number_format($n) . ' ' . strtolower(MagentoListingMirror::STATUS_MAP[$status][0] ?? $status);
        }

        return redirect()->back()->with('status', 'Refreshed from ' . $store->store_name . ': ' . ($parts ? implode(', ', $parts) : 'no linked products') . '.'
            . ($checked ? ' ' . $checked['summary'] : ''));
    }

    public function check(Request $request, MagentoLinkCheck $check)
    {
        $store = app('magento.route-store');
        if (! $store->enabled || ! $store->isConnected()) {
            return redirect()->back()->with('error', 'That store is turned off or has no keys, so nothing could be checked.');
        }
        $ids = array_values(array_unique(array_map('intval', array_filter((array) $request->input('product_ids', [])))));
        if ($ids === []) {
            $ids = MagentoListingLink::query()->where('store_id', $store->id)->whereNull('product_variation_value_id')->orderBy('product_id')->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        }
        if ($ids === []) {
            return redirect()->back()->with('error', 'Nothing is linked to this store yet, so there is nothing to check.');
        }
        $r = $check->run($store, $ids);

        return redirect()->back()->with($r['tone'], $r['summary']);
    }

    public function pushStock(int $productId)
    {
        return $this->figures([$productId], true, false, 'Stock');
    }

    public function pushPrice(int $productId)
    {
        return $this->figures([$productId], false, true, 'Price');
    }

    public function bulkPushStock(Request $request)
    {
        return $this->figures($this->tickedIds($request), true, false, 'Stock');
    }

    public function bulkPushPrices(Request $request)
    {
        return $this->figures($this->tickedIds($request), false, true, 'Price');
    }

    private function figures(array $ids, bool $stock, bool $price, string $what)
    {
        $store = app('magento.route-store');
        if (! $store->enabled || ! $store->isConnected()) {
            return redirect()->back()->with('error', 'That store is turned off or has no keys, so nothing was sent to it.');
        }
        if ($ids === []) {
            return redirect()->back()->with('error', 'No products selected.');
        }
        $r = \Extensions\Magento\Services\Magento\MagentoStockPricePush::for($store)->push($ids, $stock, $price);
        $msg = "{$what} pushed to {$store->store_name}: {$r['ok']} updated" . ($r['failed'] > 0 ? ", {$r['failed']} failed" : '') . ($r['skipped'] > 0 ? ", {$r['skipped']} skipped (not linked)" : '') . '.';

        return redirect()->back()->with($r['failed'] > 0 ? ($r['ok'] > 0 ? 'warning' : 'error') : 'status', $msg);
    }

    public function unlink(int $productId)
    {
        $store = app('magento.route-store');
        $removed = MagentoListingLink::query()->where('store_id', $store->id)->where('product_id', $productId)->delete();
        MagentoListing::query()->where('store_id', $store->id)->where('product_id', $productId)->update(['live_status' => null, 'live_checked_at' => null]);
        \App\Support\ChannelProductStatus::write('ch_magento_product_group_products', 'magento_product_group_id',
            MagentoProductGroup::query()->where('store_id', $store->id)->pluck('id')->all(), $productId,
            ['sync_status' => 'pending', 'magento_product_id' => null, 'push_error' => null]);
        MagentoListingStates::for((int) $store->id)->clearErrors([$productId]);

        return redirect()->back()->with('status', $removed > 0
            ? 'Unlinked. The store product stays up; Link ID or a push connects this product again.'
            : 'That product was not linked, so there was nothing to unlink.');
    }

    public function deleteFromStore(int $productId)
    {
        return $this->deleteOnStore([$productId]);
    }

    public function bulkDeleteFromStore(Request $request)
    {
        return $this->deleteOnStore($this->tickedIds($request));
    }

    private function deleteOnStore(array $ids)
    {
        $store = app('magento.route-store');
        if (! $store->enabled || ! $store->isConnected()) {
            return redirect()->back()->with('error', 'That store is turned off or has no keys, so nothing was sent to it.');
        }
        if ($ids === []) {
            return redirect()->back()->with('error', 'No products selected.');
        }
        $client = \Extensions\Magento\Services\Magento\MagentoClient::forStore($store);
        $deleted = 0;
        $skipped = 0;
        $errors = [];
        $groupIds = MagentoProductGroup::query()->where('store_id', $store->id)->pluck('id')->all();
        $states = MagentoListingStates::for((int) $store->id);
        foreach ($ids as $pid) {
            $link = MagentoListingLink::query()->where('store_id', $store->id)->where('product_id', $pid)->whereNull('product_variation_value_id')->first();
            if (! $link || ! $link->magento_product_id) {
                $skipped++;
                continue;
            }
            $text = $this->removeOnStore($client, $link->sku, $link);
            if ($text !== null) {
                $errors[] = "#{$pid}: " . $text;
                $states->recordOutcome((int) $pid, 'Delete failed: ' . $text);
                continue;
            }
            MagentoListingLink::query()->where('store_id', $store->id)->where('product_id', $pid)->delete();
            MagentoListing::query()->where('store_id', $store->id)->where('product_id', $pid)->update(['live_status' => null, 'live_checked_at' => null]);
            \App\Support\ChannelProductStatus::write('ch_magento_product_group_products', 'magento_product_group_id', $groupIds, $pid,
                ['sync_status' => 'pending', 'magento_product_id' => null, 'push_error' => null, 'last_pushed_at' => null]);
            $states->clearErrors([(int) $pid]);
            $deleted++;
        }
        $msg = "Delete from {$store->store_name}: {$deleted} deleted" . ($skipped > 0 ? ", {$skipped} skipped (not on the store)" : '') . ($errors ? ', ' . count($errors) . ' failed. ' . implode('; ', array_slice($errors, 0, 3)) : '') . '.';

        return redirect()->back()->with($errors ? ($deleted > 0 ? 'warning' : 'error') : 'status', $msg);
    }

    private function removeOnStore(\Extensions\Magento\Services\Magento\MagentoClient $client, ?string $parentSku, MagentoListingLink $parent): ?string
    {
        $failure = null;
        $targets = [['sku' => (string) $parentSku, 'link' => $parent]];
        $children = MagentoListingLink::query()->where('store_id', $parent->store_id)->where('product_id', $parent->product_id)
            ->whereNotNull('product_variation_value_id')->orderBy('id')->get();
        foreach ($children as $child) {
            $targets[] = ['sku' => (string) $child->sku, 'link' => $child];
        }
        foreach ($targets as $target) {
            if ($target['sku'] === '') {
                continue;
            }
            $r = $client->delete('products/' . \Extensions\Magento\Services\Magento\MagentoClient::sku($target['sku']), 'all');
            if (! ($r['ok'] ?? false) && ! \Extensions\Magento\Services\Magento\MagentoAnswer::isMissing($r)) {
                if ($target['link'] === $parent) {
                    return \Extensions\Magento\Services\Magento\MagentoAnswer::text($r);
                }
                $failure ??= \Extensions\Magento\Services\Magento\MagentoAnswer::text($r);
                continue;
            }
            if ($target['link'] !== $parent) {
                $target['link']->delete();
            }
        }

        return $failure;
    }

    public function bulkRemoveFromStore(Request $request)
    {
        $store = app('magento.route-store');
        $n = 0;
        foreach ($this->tickedIds($request) as $pid) {
            if (! MagentoStoreProducts::has((int) $store->id, $pid)) {
                continue;
            }
            MagentoListingStates::for((int) $store->id)->clearErrors([$pid]);
            MagentoProductGroupProduct::query()->where('product_id', $pid)
                ->whereIn('magento_product_group_id', MagentoProductGroup::query()->where('store_id', $store->id)->select('id'))->delete();
            MagentoListing::query()->where('store_id', $store->id)->where('product_id', $pid)->delete();
            MagentoListingLink::query()->where('store_id', $store->id)->where('product_id', $pid)->delete();
            $n++;
        }

        return redirect()->back()->with('status', "Removed {$n} " . ($n === 1 ? 'product' : 'products') . ' from this channel. Anything already on the store stays up until you delete it there.');
    }

    private function tickedIds(Request $request): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array) $request->input('product_ids', [])), fn ($v) => $v > 0)));
    }

    public function bulkToggle(Request $request)
    {
        $request->validate(['action' => 'required|in:draft,publish', 'product_ids' => 'required|array|min:1', 'product_ids.*' => 'integer']);
        $store = app('magento.route-store');
        if (! $store->enabled || ! $store->isConnected()) {
            return redirect()->back()->with('error', 'That store is turned off or has no keys, so nothing was changed on it.');
        }
        $status = (string) $request->input('action');
        $verb = $status === 'publish' ? 'Published' : 'Set to draft';
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('product_ids'))));
        $linked = MagentoListingLink::query()->where('store_id', $store->id)->whereIn('product_id', $ids)->whereNull('product_variation_value_id')->whereNotNull('magento_product_id')->pluck('product_id')->map(fn ($v) => (int) $v)->all();
        $notOnStore = count($ids) - count($linked);
        if ($linked === []) {
            return redirect()->back()->with('error', 'None of the selected products is on ' . $store->store_name . '.');
        }
        $already = MagentoListing::query()->where('store_id', $store->id)->whereIn('product_id', $linked)->where('live_status', $status)->pluck('product_id')->map(fn ($v) => (int) $v)->all();
        $linked = array_values(array_diff($linked, $already));
        $push = MagentoProductPush::for($store);
        $states = MagentoListingStates::for((int) $store->id);
        $done = 0;
        $refused = [];
        foreach ($linked as $pid) {
            $result = $push->setStatus($pid, $status);
            if (! $result['ok']) {
                $refused[] = $result['message'];
                $states->recordOutcome($pid, ($status === 'publish' ? 'Publish' : 'Draft') . ' failed: ' . $result['message']);
                continue;
            }
            $listing = MagentoListing::query()->firstOrNew(['store_id' => $store->id, 'product_id' => $pid]);
            $listing->mirror($status);
            $states->recordOutcome($pid, null);
            $done++;
        }
        $parts = [];
        if ($done > 0) {
            $parts[] = $verb . ' ' . $done . ' ' . ($done === 1 ? 'item' : 'items') . ' on ' . $store->store_name . '.';
        }
        if ($refused !== []) {
            $parts[] = count($refused) . ' refused: ' . Str::limit($refused[0], 160) . '.';
        }
        if ($already !== []) {
            $parts[] = count($already) . ' already ' . ($status === 'publish' ? 'published' : 'in draft') . ', left as is.';
        }
        if ($notOnStore > 0) {
            $parts[] = $notOnStore . ' skipped, not on ' . $store->store_name . '.';
        }

        return redirect()->back()->with($done === 0 && $refused !== [] ? 'error' : 'status', implode(' ', $parts));
    }

    public function edit(int $productId)
    {
        $store = app('magento.route-store');
        $push = MagentoProductPush::for($store);
        $product = $push->product($productId);
        abort_unless((bool) $product, 404);
        $listing = MagentoListing::query()->where('store_id', $store->id)->where('product_id', $productId)->first();
        $link = MagentoListingLink::query()->where('store_id', $store->id)->where('product_id', $productId)->whereNull('product_variation_value_id')->first();
        $live = null;
        $liveError = null;
        if ($store->enabled && $store->isConnected() && MagentoProductPush::skuOf($product) !== '') {
            $live = $push->read($productId);
            if ($live['state'] === 'unreachable') {
                $liveError = $live['message'];
                $live = null;
            } else {
                $mirror = $listing ?? new MagentoListing(['store_id' => $store->id, 'product_id' => $productId]);
                $mirror->mirror($live['status']);
                $listing = $mirror;
                if ($live['state'] === 'found' && $live['variations_read']) {
                    $push->rememberHeld($productId, array_column($live['variations'], 'sku'));
                }
                if ($live['state'] === 'found' && ! $link && $live['magento_id'] && $push->linkProductTo($productId, $live['magento_id'], $live['sku']) === null) {
                    $link = MagentoListingLink::query()->where('store_id', $store->id)->where('product_id', $productId)->whereNull('product_variation_value_id')->first();
                }
            }
        }
        $groupBand = \App\Channels\Listings\ListingGroup::band([
            'pivot' => 'ch_magento_product_group_products', 'fk' => 'magento_product_group_id',
            'groups' => 'ch_magento_product_groups', 'storeFk' => 'store_id', 'storeId' => (int) $store->id,
        ], $productId, 'ext.magento.product-groups.edit', ['store' => $store->id], 'group');

        $fill = \App\Channels\Listings\Templates\TemplateFill::onto(
            new \Extensions\Magento\Services\Magento\MagentoTemplateFields((int) $store->id), $listing instanceof MagentoListing ? $listing : null,
            \Extensions\Magento\Models\MagentoListingTemplate::class, (int) $store->id,
            (auth()->user()?->hasPermission('manage_magento/listing') ?? false) ? request('fill') : null
        );
        $shownCategoryId = MagentoListing::categoryFor($listing instanceof MagentoListing ? $listing : null);
        $markupPercent = $listing?->markup_percent;
        $markupFixed = $listing?->markup_fixed;
        $hasVariations = MagentoListing::catalogHasVariations($productId);
        $ruleListing = $listing instanceof MagentoListing ? $listing : null;
        $pushPrice = MagentoListing::ruleFor($ruleListing)(MagentoListing::startingPrice($ruleListing, (float) $product->price, $hasVariations));

        return view('ext-magento::listings.edit', \App\Channels\Listings\ListingImages::cardData($productId, $listing->image_order ?? null, $listing ?? null, 'magento', \App\Channels\Listings\ListingStore::id('magento')) + [
            'readiness' => \Extensions\Magento\Services\Magento\MagentoListingReadiness::forProducts([$productId])[$productId] ?? null,
            'setting' => $store, 'product' => $product, 'sku' => MagentoProductPush::skuOf($product),
            'listing' => $listing, 'link' => $link, 'live' => $live, 'liveError' => $liveError,
            ...\App\Channels\Listings\ListingVariations::cardData(
                'magento', (int) $store->id, $productId,
                ($live['state'] ?? '') === 'found' ? collect($live['variations'] ?? [])->pluck('sku')->all() : ($link ? null : [])
            ),
            'groupBand' => $groupBand,
            'fill' => $fill,
            'storeCategories' => DB::table('ch_magento_categories')->where('store_id', $store->id)->orderBy('name')->get(['magento_category_id', 'name']),
            'shownCategoryId' => $shownCategoryId,
            'markupPercent' => $markupPercent, 'markupFixed' => $markupFixed,
            'hasVariations' => $hasVariations, 'pushPrice' => $pushPrice,
            'storeId' => (int) $store->id,
            'descriptionTemplates' => \App\Models\DescriptionTemplate::forStore('magento', (int) $store->id),
        ]);
    }

    public function update(Request $request, int $productId)
    {
        $store = app('magento.route-store');
        abort_unless((bool) MagentoProductPush::for($store)->product($productId), 404);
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
            'watermark_template_id' => 'nullable|integer',
            'watermark_all_images' => 'nullable|boolean',
            'description_suffix_id' => 'nullable|integer',
            'image_order' => 'nullable|string|max:20000',
            'magento_category_id' => 'nullable|integer|min:0',
            ...\App\Channels\Listings\ListingVariations::rules(),
            ...\App\Channels\Listings\VariationPrices::rules(),
        ]);

        $images = $request->has('image_order')
            ? ['image_order' => \App\Channels\Listings\ListingImages::submitted($productId, $data['image_order'] ?? null),
               'image_off' => \App\Channels\Listings\ListingImages::submittedOff($productId, $request->input('image_off'))]
            : [];

        $blank = fn ($v) => ($v === null || trim((string) $v) === '') ? null : $v;
        $rawCategory = $data['magento_category_id'] ?? null;
        $ownCategory = ($rawCategory === null || $rawCategory === '') ? null : (int) $rawCategory;
        if ($ownCategory && ! DB::table('ch_magento_categories')->where('store_id', $store->id)->where('magento_category_id', $ownCategory)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['magento_category_id' => 'Pick one of this store\'s categories.']);
        }

        $content = [];
        if ($request->has('name')) {
            $content['name'] = \App\Channels\Listings\ListingContent::own($data['name'] ?? null);
        }
        if ($request->has('description')) {
            $currentDescription = MagentoListing::query()->where('store_id', $store->id)->where('product_id', $productId)->value('description');
            $content['description'] = \App\Channels\Listings\ListingContent::descriptionToSave($data['description'] ?? null, $currentDescription, $request->input('description_edited'));
        }
        MagentoListing::query()->updateOrCreate(
            ['store_id' => $store->id, 'product_id' => $productId],
            $images + $content + ($request->has('magento_category_id') ? ['magento_category_id' => $ownCategory] : []) + [
                'markup_percent' => $blank($data['markup_percent'] ?? null),
                'markup_fixed' => $blank($data['markup_fixed'] ?? null),
                'price' => MagentoListing::catalogHasVariations($productId) ? null : $blank($data['price'] ?? null),
                'weight' => $blank($data['weight'] ?? null),
                'package_length' => $blank($data['package_length'] ?? null),
                'package_width' => $blank($data['package_width'] ?? null),
                'package_height' => $blank($data['package_height'] ?? null),
                'description_prefix_id' => ((int) ($data['description_prefix_id'] ?? 0)) ?: null,
                ...\App\Channels\Listings\ListingImages::submittedWatermark($request, 'magento', \App\Channels\Listings\ListingStore::id('magento')),
                ...\App\Channels\Listings\ListingVideo::submitted($request),
                'description_suffix_id' => ((int) ($data['description_suffix_id'] ?? 0)) ?: null,
            ]
        );

        $savedRow = MagentoListing::query()->where('store_id', $store->id)->where('product_id', $productId)->first();
        if ($savedRow && $savedRow->magento_category_id !== null && (int) $savedRow->magento_category_id === 0) {
            $savedRow->forceFill(['magento_category_id' => null])->save();
        }

        if (($sellHere = \App\Channels\Listings\ListingVariations::submitted($request)) !== null) {
            \App\Channels\Listings\ListingVariations::save('magento', (int) $store->id, $productId, $sellHere);
        }
        if (($variationPrices = \App\Channels\Listings\VariationPrices::submitted($request)) !== null) {
            \App\Channels\Listings\VariationPrices::save('magento', (int) $store->id, $productId, $variationPrices);
        }

        $back = \App\Support\BackTo::safe($request->input('back'), '');

        if ($request->boolean('push_after')) {
            return $this->push($request, $productId);
        }

        return redirect()->route('ext.magento.listings.edit', $back !== '' ? ['store' => $store->id, 'productId' => $productId, 'back' => $back] : ['store' => $store->id, 'productId' => $productId])
            ->with('status', 'Listing saved.');
    }

    public function push(Request $request, int $productId)
    {
        $store = app('magento.route-store');
        if (! $store->enabled || ! $store->isConnected()) {
            return redirect()->back()->with('error', 'That store is turned off or has no keys, so nothing was sent to it.');
        }
        $answer = $this->pushOne($store, $productId);
        if (! $answer['ok']) {
            return redirect()->back()->with('error', 'Push failed: ' . $answer['message']);
        }

        $back = \App\Support\BackTo::safe($request->input('back'), '');

        return ($back !== '' ? redirect()->to($back) : redirect()->route('ext.magento.listings.edit', ['store' => $store->id, 'productId' => $productId]))
            ->with(! empty($answer['warning']) ? 'warning' : 'status', $answer['message']);
    }

    private function pushOne(MagentoStore $store, int $productId): array
    {
        $listing = MagentoListing::query()->firstOrNew(['store_id' => $store->id, 'product_id' => $productId]);
        $categoryId = MagentoListing::categoryFor($listing);
        $outcome = MagentoProductPush::for($store)->push($productId, $listing->overrides(), MagentoListing::ruleFor($listing), $categoryId);
        $states = MagentoListingStates::for((int) $store->id);
        if (! $outcome['ok']) {
            $states->recordOutcome($productId, (string) $outcome['message']);

            return ['ok' => false, 'message' => (string) $outcome['message']];
        }
        $payload = $outcome['payload']['product'] ?? [];
        $listing->forceFill([
            'last_pushed_at' => now(), 'last_push_source' => 'listing', 'last_push_error' => null, 'last_push_failed_at' => null,
            'last_push_settings' => ['state' => $outcome['state'], 'price' => $payload['price'] ?? null, 'markup_percent' => $listing->markup_percent, 'markup_fixed' => $listing->markup_fixed, 'overrides' => array_keys($listing->overrides()), 'variations' => $outcome['variations'], 'category' => $categoryId ?: null, 'images' => count($outcome['payload']['images'] ?? [])],
        ])->save();
        $listing->mirror(MagentoProductPush::statusWord($payload['status'] ?? 1));
        \App\Support\ChannelProductStatus::write('ch_magento_product_group_products', 'magento_product_group_id',
            MagentoProductGroup::query()->where('store_id', $store->id)->pluck('id')->all(), $productId,
            ['sync_status' => 'pushed', 'magento_product_id' => $outcome['magento_id'], 'push_error' => null, 'last_pushed_at' => now()]);
        $states->recordOutcome($productId, null);
        ActivityLogger::log('pushed', 'MagentoListing', (int) $listing->id, ucfirst($outcome['state']) . ' product #' . $productId . ' on ' . $store->store_name, ['magento_id' => $outcome['magento_id'], 'settings' => $listing->last_push_settings]);

        return ['ok' => true, 'message' => (string) $outcome['message'], 'warning' => $outcome['warning'] ?? null, 'switched' => $outcome['switched'] ?? null];
    }

    public function bulkPush(Request $request)
    {
        $store = app('magento.route-store');
        if (! $store->enabled || ! $store->isConnected()) {
            return redirect()->back()->with('error', 'That store is turned off or has no keys, so nothing was sent to it.');
        }

        $switched = [];
        $answer = \App\Channels\Push\BulkPushRun::over(
            (array) $request->input('product_ids', []),
            (string) $store->store_name,
            function (int $productId) use ($store, &$switched) {
                $one = $this->pushOne($store, $productId);
                if (($one['ok'] ?? false) && ! empty($one['switched'])) {
                    $switched[] = \App\Channels\Push\BulkPushRun::label($productId) . ': ' . $one['switched'];
                }

                return $one;
            }
        );

        return redirect()->back()->with($answer['key'], $answer['message'] . ($switched !== [] ? ' ' . implode(' ', $switched) : ''));
    }

    public function toggle(Request $request, int $productId)
    {
        $request->validate(['action' => 'required|in:draft,publish']);
        $store = app('magento.route-store');
        if (! $store->enabled || ! $store->isConnected()) {
            return redirect()->back()->with('error', 'That store is turned off or has no keys, so nothing was changed on it.');
        }
        $status = (string) $request->input('action');
        $result = MagentoProductPush::for($store)->setStatus($productId, $status);
        $states = MagentoListingStates::for((int) $store->id);
        if (! $result['ok']) {
            $states->recordOutcome($productId, ($status === 'publish' ? 'Publish' : 'Draft') . ' failed: ' . $result['message']);

            return redirect()->back()->with('error', ($status === 'publish' ? 'Publish' : 'Draft') . ' failed: ' . $result['message']);
        }
        $listing = MagentoListing::query()->firstOrNew(['store_id' => $store->id, 'product_id' => $productId]);
        $listing->mirror($status);
        $states->recordOutcome($productId, null);
        ActivityLogger::log($status === 'publish' ? 'published' : 'drafted', 'MagentoListing', (int) $listing->id, ucfirst($status) . ' product #' . $productId . ' on ' . $store->store_name);

        return redirect()->back()->with('status', $result['message']);
    }
}
