<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Catalog\Category;
use App\Models\Catalog\CategoryDescription;
use App\Services\ActivityLogger;
use App\Support\Catalog\DescriptionHtml;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $all = $this->treeRows();

        $rows = $q === ''
            ? $all
            : array_values(array_filter($all, fn (array $row) => mb_stripos($row['path'], $q, 0, 'UTF-8') !== false));

        return view('catalog.categories.index', ['rows' => $rows, 'q' => $q, 'filtered' => $q !== '']);
    }

    public function move(Request $request, $id)
    {
        $data = $request->validate(['direction' => 'required|in:up,down']);

        $category = Category::where('category_id', (int) $id)->firstOrFail();
        $siblings = $this->siblingIds((int) $category->parent_id);
        $at = array_search((int) $category->category_id, $siblings, true);
        $to = $data['direction'] === 'up' ? $at - 1 : $at + 1;

        if ($at === false || $to < 0 || $to >= count($siblings)) {
            return redirect()->route('categories.index');
        }

        [$siblings[$at], $siblings[$to]] = [$siblings[$to], $siblings[$at]];
        DB::transaction(fn () => $this->renumber($siblings));

        $name = $this->nameOf((int) $category->category_id);
        ActivityLogger::log('updated', 'Category', (int) $category->category_id, $name, ['position' => [$at + 1, $to + 1]]);

        return redirect()->route('categories.index')->with('status', 'Moved '.$name.' '.$data['direction'].'.');
    }

    public function reorder(Request $request)
    {
        $data = $request->validate([
            'parent_id' => 'nullable|integer|min:0',
            'ids' => 'required|array|min:1',
            'ids.*' => 'required|integer|distinct|min:1',
        ]);

        $parentId = (int) ($data['parent_id'] ?? 0);
        $ids = array_map('intval', $data['ids']);
        $current = $this->siblingIds($parentId);
        $newcomers = array_values(array_diff($ids, $current));
        $refused = redirect()->route('categories.index')->with('error', 'The new order was not saved. Reload the page and try again.');

        if (array_diff($current, $ids) !== [] || count($newcomers) > 1) {
            return $refused;
        }

        $moving = $newcomers[0] ?? null;
        if ($moving !== null) {
            if (! Category::where('category_id', $moving)->exists()) {
                return $refused;
            }
            if ($parentId !== 0 && (! Category::where('category_id', $parentId)->exists() || $this->isWithin($parentId, $moving))) {
                return $refused;
            }
        }

        DB::transaction(function () use ($ids, $moving, $parentId) {
            if ($moving !== null) {
                Category::where('category_id', $moving)->update(['parent_id' => $parentId, 'date_modified' => now()]);
                $this->rebuildCategoryPath($moving, $parentId);
                $this->rebuildChildrenPaths($moving);
            }
            $this->renumber($ids);
        });

        ActivityLogger::log('updated', 'Category', $moving, $moving !== null ? $this->nameOf($moving) : count($ids).' categories reordered');

        return redirect()->route('categories.index')->with('status', $moving !== null ? 'Moved '.$this->nameOf($moving).'.' : 'Saved the new order.');
    }

    private function treeRows(): array
    {
        $languageId = (int) config('catalog.default_language_id');

        $records = DB::table('categories as c')
            ->leftJoinSub($this->pathsSubquery($languageId), 'cp', fn ($j) => $j->on('c.category_id', '=', 'cp.category_id'))
            ->leftJoin('category_descriptions as cd', function ($j) use ($languageId) {
                $j->on('c.category_id', '=', 'cd.category_id')->where('cd.language_id', '=', $languageId);
            })
            ->select(
                'c.category_id', 'c.parent_id', 'c.status', 'c.sort_order', 'c.image', 'cd.name', 'cp.path_name',
                DB::raw('(select count(*) from product_categories pc where pc.category_id = c.category_id) as products_count')
            )
            ->get();

        $byId = [];
        $children = [];
        foreach ($records as $record) {
            $record->name = html_entity_decode((string) ($record->name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($record->name === '') {
                $record->name = 'Category #'.$record->category_id;
            }
            $record->path_name = html_entity_decode((string) ($record->path_name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $byId[(int) $record->category_id] = $record;
        }
        foreach ($byId as $id => $record) {
            $parent = (int) $record->parent_id;
            $children[$parent !== $id && isset($byId[$parent]) ? $parent : 0][] = $record;
        }
        foreach ($children as &$group) {
            usort($group, [$this, 'treeOrder']);
        }
        unset($group);

        $rows = [];
        $seen = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$rows, &$seen, $children) {
            foreach ($children[$parent] ?? [] as $record) {
                $id = (int) $record->category_id;
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $rows[] = [
                    'category' => $record,
                    'depth' => $depth,
                    'path' => $record->path_name !== '' ? $record->path_name : $record->name,
                    'products' => (int) $record->products_count,
                    'children' => count($children[$id] ?? []),
                ];
                $walk($id, $depth + 1);
            }
        };
        $walk(0, 0);

        foreach ($byId as $id => $record) {
            if (! isset($seen[$id])) {
                $seen[$id] = true;
                $rows[] = ['category' => $record, 'depth' => 0, 'path' => $record->path_name !== '' ? $record->path_name : $record->name, 'products' => (int) $record->products_count, 'children' => count($children[$id] ?? [])];
            }
        }

        return $rows;
    }

    private function treeOrder(object $a, object $b): int
    {
        return [(int) $a->sort_order, mb_strtolower($a->name, 'UTF-8'), (int) $a->category_id]
            <=> [(int) $b->sort_order, mb_strtolower($b->name, 'UTF-8'), (int) $b->category_id];
    }

    private function siblingIds(int $parentId): array
    {
        $languageId = (int) config('catalog.default_language_id');

        $siblings = DB::table('categories as c')
            ->leftJoin('category_descriptions as cd', function ($j) use ($languageId) {
                $j->on('c.category_id', '=', 'cd.category_id')->where('cd.language_id', '=', $languageId);
            })
            ->where('c.parent_id', $parentId)
            ->where('c.category_id', '!=', $parentId)
            ->select('c.category_id', 'c.sort_order', 'cd.name')
            ->get()
            ->map(function ($row) {
                $row->name = html_entity_decode((string) ($row->name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($row->name === '') {
                    $row->name = 'Category #'.$row->category_id;
                }

                return $row;
            })
            ->all();

        usort($siblings, [$this, 'treeOrder']);

        return array_map(fn ($row) => (int) $row->category_id, $siblings);
    }

    private function renumber(array $ids): void
    {
        foreach (array_values($ids) as $position => $id) {
            Category::where('category_id', (int) $id)->update(['sort_order' => $position]);
        }
    }

    private function isWithin(int $categoryId, int $ancestorId): bool
    {
        $seen = [];
        while ($categoryId !== 0 && ! isset($seen[$categoryId])) {
            if ($categoryId === $ancestorId) {
                return true;
            }
            $seen[$categoryId] = true;
            $categoryId = (int) (Category::where('category_id', $categoryId)->value('parent_id') ?? 0);
        }

        return false;
    }

    private function nameOf(int $categoryId): string
    {
        $name = DB::table('category_descriptions')
            ->where('category_id', $categoryId)
            ->where('language_id', (int) config('catalog.default_language_id'))
            ->value('name');

        return $name !== null && $name !== '' ? html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8') : 'Category #'.$categoryId;
    }

    public function create()
    {
        $parents = $this->parentOptions();
        return view('catalog.categories.create', compact('parents'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'parent_id' => 'nullable|integer',
            'status' => 'required|in:0,1',
            'sort_order' => 'nullable|integer',
        ]);

        $languageId = (int) config('catalog.default_language_id');

        $categoryId = null;
        DB::transaction(function () use ($request, $languageId, &$categoryId) {
            $c = new Category();
            $c->image = null;
            $c->parent_id = (int) ($request->parent_id ?? 0);
            $c->top = 0;
            $c->column = 0;
            $c->sort_order = (int) ($request->sort_order ?? 0);
            $c->status = (int) $request->status;
            $c->date_added = now();
            $c->date_modified = now();
            $c->save();

            $categoryId = $c->category_id;

            $cd = new CategoryDescription();
            $cd->category_id = $c->category_id;
            $cd->language_id = $languageId;
            $cd->name = $request->name;
            // Sanitize before saving: the editor stores raw HTML and re-runs it with jQuery .html().
            $cd->description = DescriptionHtml::store($request->input('description'));
            $cd->meta_title = $request->name;
            $cd->meta_description = '';
            $cd->meta_keyword = '';
            $cd->seo_keyword = '';
            $cd->seo_h1 = '';
            $cd->seo_h2 = '';
            $cd->seo_h3 = '';
            $cd->save();

            $this->rebuildCategoryPath($c->category_id, $c->parent_id);
            $this->rebuildChildrenPaths($c->category_id);
        });

        ActivityLogger::log('created', 'Category', $categoryId, $request->name);

        return redirect()->route('categories.index')->with('status','Saved');
    }

    public function edit($id)
    {
        $languageId = (int) config('catalog.default_language_id');

        $category = DB::table('categories as c')
            ->leftJoin('category_descriptions as cd', function($j) use ($languageId) {
                $j->on('c.category_id','=','cd.category_id')->where('cd.language_id','=',$languageId);
            })
            ->select('c.*','cd.name','cd.description')
            ->where('c.category_id', (int) $id)
            ->first();

        abort_if(!$category, 404);

        // Sanitize on display too: older rows may hold hostile HTML.
        $category->description = DescriptionHtml::store($category->description ?? '');

        $parents = $this->parentOptions((int)$id);

        $cameFrom = \App\Support\BackTo::capture();
        $returnUrl = str_contains($cameFrom, '/categories') && !str_contains($cameFrom, '/categories/' . $id) ? $cameFrom : null;
        return view('catalog.categories.edit', compact('category','parents'))->with('returnUrl', $returnUrl);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'parent_id' => 'nullable|integer',
            'status' => 'required|in:0,1',
            'sort_order' => 'nullable|integer',
        ]);

        $languageId = (int) config('catalog.default_language_id');

        $changes = null;
        DB::transaction(function () use ($request, $id, $languageId, &$changes) {
            $c = Category::where('category_id', (int)$id)->firstOrFail();
            $origStatus = (string) $c->status;
            $origSortOrder = (string) $c->sort_order;
            $c->parent_id = (int) ($request->parent_id ?? 0);
            $c->sort_order = (int) ($request->sort_order ?? 0);
            $c->status = (int) $request->status;
            $c->date_modified = now();
            $c->save();

            $cd = CategoryDescription::where('category_id', (int)$id)->where('language_id', $languageId)->first();
            $origName = $cd->name ?? '';
            if (!$cd) {
                $cd = new CategoryDescription();
                $cd->category_id = (int)$id;
                $cd->language_id = $languageId;
                $cd->meta_description = '';
                $cd->meta_keyword = '';
                $cd->seo_keyword = '';
                $cd->seo_h1 = '';
                $cd->seo_h2 = '';
                $cd->seo_h3 = '';
            }
            $cd->name = $request->name;
            $cd->description = DescriptionHtml::store($request->input('description'));
            $cd->meta_title = $request->name;
            $cd->save();

            $this->rebuildCategoryPath((int)$id, $c->parent_id);
            $this->rebuildChildrenPaths((int)$id);

            $diff = [];
            if ($origName !== $request->name) $diff['name'] = [$origName, $request->name];
            if ($origStatus !== (string) $request->status) $diff['status'] = [$origStatus, (string) $request->status];
            if ($origSortOrder !== (string) ($request->sort_order ?? 0)) $diff['sort_order'] = [$origSortOrder, (string) ($request->sort_order ?? 0)];
            $changes = !empty($diff) ? $diff : null;
        });

        ActivityLogger::log('updated', 'Category', (int) $id, $request->name, $changes);

        return \App\Support\BackTo::follow($request->input('_return'), 'categories.index')->with('status', 'Saved');
    }

    public function destroy($id)
    {
        $languageId = (int) config('catalog.default_language_id');
        $name = DB::table('category_descriptions')
            ->where('category_id', (int)$id)->where('language_id', $languageId)->value('name') ?? '#' . $id;

        DB::transaction(function () use ($id) {
            DB::table('category_paths')->where('category_id', (int)$id)->delete();
            DB::table('category_descriptions')->where('category_id', (int)$id)->delete();
            DB::table('product_categories')->where('category_id', (int)$id)->delete();
            DB::table('categories')->where('category_id', (int)$id)->delete();
        });

        ActivityLogger::log('deleted', 'Category', (int) $id, $name);

        return redirect()->route('categories.index')->with('status','Saved');
    }

    public function bulkAction(Request $request)
    {
        $action = (string) $request->input('action', '');
        $ids = $request->input('ids', []);

        if (!is_array($ids)) {
            $ids = [];
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($v) => $v > 0)));

        if (empty($ids)) {
            return redirect()->route('categories.index')->with('status', 'No items selected.');
        }

        if (!in_array($action, ['enable', 'disable'], true)) {
            return redirect()->route('categories.index')->with('status', 'Invalid action.');
        }

        $newStatus = $action === 'enable' ? 1 : 0;
        DB::table('categories')->whereIn('category_id', $ids)->update(['status' => $newStatus]);

        ActivityLogger::log($action === 'enable' ? 'updated' : 'updated', 'Category', null, count($ids) . ' categories ' . $action . 'd');

        return redirect()->route('categories.index')->with('status', $newStatus === 1 ? 'Enabled selected categories.' : 'Disabled selected categories.');
    }

    public function lookup(Request $request)
    {
        $languageId = (int) config('catalog.default_language_id');
        $q = trim((string) $request->get('q', ''));

        $pathsSub = $this->pathsSubquery( $languageId);

        $rows = DB::table('categories as c')
            ->leftJoinSub($pathsSub, 'cp', function($j) {
                $j->on('c.category_id','=','cp.category_id');
            })
            ->when($q !== '', function($query) use ($q) {
                $query->where('cp.path_name', 'like', '%'.$q.'%');
            })
            ->select(
                'c.category_id',
                'c.parent_id',
                DB::raw('COALESCE(cp.path_name, CONCAT("Category #", c.category_id)) as name')
            )
            ->orderBy('name')
            ->limit(20)
            ->get();

        return response()->json($rows);
    }

    private function parentOptions(?int $excludeId = null)
    {
        $languageId = (int) config('catalog.default_language_id');

        $pathsSub = $this->pathsSubquery( $languageId);

        $q = DB::table('categories as c')
            ->leftJoinSub($pathsSub, 'cp', function($j) {
                $j->on('c.category_id','=','cp.category_id');
            })
            ->select(
                'c.category_id',
                'c.parent_id',
                DB::raw('COALESCE(cp.path_name, CONCAT("Category #", c.category_id)) as name')
            )
            ->orderBy('name');

        if ($excludeId) {
            $q->where('c.category_id','!=',$excludeId);
        }

        return $q->get();
    }

    private function pathsSubquery( int $languageId)
    {
        return DB::table('category_paths as cp')
            ->join('category_descriptions as cd', function($j) use ($languageId) {
                $j->on('cp.path_id','=','cd.category_id')
                  ->where('cd.language_id','=',$languageId);
            })
            ->select(
                'cp.category_id',
                DB::raw("GROUP_CONCAT(cd.name ORDER BY cp.level SEPARATOR ' > ') as path_name")
            )
            ->groupBy('cp.category_id');
    }

    private function ensurePathExists(int $categoryId): void
    {
        $exists = DB::table('category_paths')->where('category_id', $categoryId)->exists();
        if ($exists) return;

        DB::table('category_paths')->insert([
            'category_id' => $categoryId,
            'path_id'     => $categoryId,
            'level'       => 0,
        ]);
    }

    private function rebuildCategoryPath(int $categoryId, int $parentId): void
    {

        DB::table('category_paths')->where('category_id', $categoryId)->delete();

        $level = 0;

        if ($parentId > 0) {
            $this->ensurePathExists($parentId);

            $parentPaths = DB::table('category_paths')
                ->where('category_id', $parentId)
                ->orderBy('level')
                ->get();

            foreach ($parentPaths as $pp) {
                DB::table('category_paths')->insert([
                    'category_id' => $categoryId,
                    'path_id' => (int) $pp->path_id,
                    'level' => $level,
                ]);
                $level++;
            }
        }

        DB::table('category_paths')->insert([
            'category_id' => $categoryId,
            'path_id' => $categoryId,
            'level' => $level,
        ]);
    }

    private function rebuildChildrenPaths(int $categoryId): void
    {

        $children = DB::table('categories')
            ->where('parent_id', $categoryId)
            ->select('category_id','parent_id')
            ->get();

        foreach ($children as $child) {
            $this->rebuildCategoryPath((int)$child->category_id, (int)$child->parent_id);
            $this->rebuildChildrenPaths((int)$child->category_id);
        }
    }
}
