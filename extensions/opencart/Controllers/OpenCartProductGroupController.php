<?php

namespace Extensions\OpenCart\Controllers;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use Extensions\OpenCart\Models\OpenCartListingLink;
use Extensions\OpenCart\Models\OpenCartProductGroup;
use Extensions\OpenCart\Models\OpenCartProductGroupProduct;
use Extensions\OpenCart\Models\OpenCartStore;
use Extensions\OpenCart\Services\OpenCart\OpenCartClient;
use Extensions\OpenCart\Services\OpenCart\OpenCartProductSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OpenCartProductGroupController extends Controller
{
    private function store_(int $storeId): OpenCartStore
    {
        return OpenCartStore::findOrFail($storeId);
    }

    public function index(int $store)
    {
        $setting = $this->store_($store);
        $langId = (int) config('catalog.default_language_id');

        $groups = OpenCartProductGroup::where('store_id', $store)->orderByDesc('id')->get();

        $productCounts = [];
        foreach ($groups as $g) {
            $productCounts[$g->id] = count($this->getMatchingProductIds($g));
        }

        return view('ext-opencart::product-groups.index', [
            'setting' => $setting,
            'groups' => $groups,
            'productCounts' => $productCounts,
        ]);
    }

    public function create(int $store)
    {
        $setting = $this->store_($store);
        return $this->form($setting, new OpenCartProductGroup(['store_id' => $store]), 'create');
    }

    public function edit(int $store, int $group)
    {
        $setting = $this->store_($store);
        $g = OpenCartProductGroup::where('store_id', $store)->findOrFail($group);
        return $this->form($setting, $g, 'edit');
    }

    private function form(OpenCartStore $store, OpenCartProductGroup $group, string $mode)
    {
        $langId = (int) config('catalog.default_language_id');

        $catalogCategories = DB::table('category_descriptions')
            ->where('language_id', $langId)
            ->orderBy('name')
            ->get(['category_id', 'name']);

        $brands = DB::table('brands')
            ->orderBy('name')
            ->get(['brand_id', 'name']);

        $productCount = count($this->getMatchingProductIds($group));

        return view('ext-opencart::product-groups.form', [
            'setting' => $store,
            'group' => $group,
            'mode' => $mode,
            'catalogCategories' => $catalogCategories,
            'brands' => $brands,
            'productCount' => $productCount,
        ]);
    }

    public function store(Request $request, int $store)
    {
        $setting = $this->store_($store);

        $data = $request->validate([
            'name' => 'required|string|max:255',
        ]);


        $group = OpenCartProductGroup::create([
            'store_id' => $store,
            'name' => $data['name'],
        ]);

        ActivityLogger::log('created', 'OpenCart Product Group', $group->id, $group->name);

        return redirect()->route('ext.opencart.product-groups.edit', [$store, $group->id])
            ->with('status', 'Product group created.');
    }

    public function update(Request $request, int $store, int $group)
    {
        $setting = $this->store_($store);
        $g = OpenCartProductGroup::where('store_id', $store)->findOrFail($group);

        $data = $request->validate([
            'name' => 'required|string|max:255',
        ]);


        $g->update([
            'name' => $data['name'],
        ]);

        ActivityLogger::log('updated', 'OpenCart Product Group', $g->id, $g->name);

        return redirect()->route('ext.opencart.product-groups.edit', [$store, $g->id])
            ->with('status', 'Product group saved.');
    }

    public function destroy(int $store, int $group)
    {
        $setting = $this->store_($store);
        $g = OpenCartProductGroup::where('store_id', $store)->findOrFail($group);
        $name = $g->name;
        $g->delete();

        ActivityLogger::log('deleted', 'OpenCart Product Group', (int) $group, $name);

        return redirect()->route('ext.opencart.product-groups.index', $store)
            ->with('status', 'Product group "' . e($name) . '" deleted.');
    }

    public function products(Request $request, int $store, int $group)
    {
        $setting = $this->store_($store);
        $g = OpenCartProductGroup::where('store_id', $store)->findOrFail($group);
        $langId = (int) config('catalog.default_language_id');

        $productIds = $this->getMatchingProductIds($g);

        if (empty($productIds)) {
            return view('ext-opencart::product-groups.products', [
                'setting' => $setting,
                'group' => $g,
                'products' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, 50),
                'links' => collect(),
                'manualIds' => [],
            ]);
        }

        $q = trim((string) $request->input('q'));

        $query = DB::table('products as p')
            ->join('product_descriptions as pd', function ($j) use ($langId) {
                $j->on('p.product_id', '=', 'pd.product_id')
                    ->where('pd.language_id', '=', $langId);
            })
            ->whereIn('p.product_id', $productIds)
            ->select('p.product_id', 'pd.name', 'p.sku', 'p.price', 'p.quantity', 'p.status', 'p.image');

        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('pd.name', 'like', "%{$q}%")
                    ->orWhere('p.sku', 'like', "%{$q}%");
            });
        }

        $products = $query->orderBy('p.product_id', 'desc')->paginate(50)->withQueryString();

        $links = OpenCartListingLink::where('store_id', $store)
            ->whereIn('product_id', $productIds)
            ->get()
            ->keyBy('product_id');

        $manualIds = $g->groupProducts()->pluck('product_id')->toArray();

        return view('ext-opencart::product-groups.products', [
            'setting' => $setting,
            'group' => $g,
            'products' => $products,
            'links' => $links,
            'manualIds' => $manualIds,
            'q' => $q,
        ]);
    }

    public function removeProduct(int $store, int $group, int $product)
    {
        $setting = $this->store_($store);
        $g = OpenCartProductGroup::where('store_id', $store)->findOrFail($group);

        OpenCartProductGroupProduct::where('opencart_product_group_id', $g->id)
            ->where('product_id', $product)
            ->delete();

        return redirect()->route('ext.opencart.product-groups.products', [$store, $group])
            ->with('status', 'Product removed from product group.');
    }

    private function getMatchingProductIds(OpenCartProductGroup $group): array
    {
        return $group->exists
            ? $group->groupProducts()->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all()
            : [];
    }
}
