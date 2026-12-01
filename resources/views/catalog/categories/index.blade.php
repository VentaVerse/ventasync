@php
    $list = route('categories.index');
    $bulkForm = 'categories-bulk';
    $mayEdit = auth()->user()?->hasPermission('manage_catalog/category') ?? false;
    $firstUse = $rows === [] && ! $filtered;
    $reorder = $mayEdit && ! $filtered && count($rows) > 1;
    $orderForm = 'category-order';
    $total = count($rows);
    $line = ! $filtered && $total > 0 ? ($total === 1 ? '1 category' : number_format($total).' categories').'.' : null;
    $order = array_map(fn (array $row) => [(int) $row['category']->category_id, (int) $row['depth']], $rows);
@endphp
<x-blotter.page title="Categories" :header="true" :line="$line" :legacy-confirm="false" :band="false">
    @if ($mayEdit && ! $firstUse)
        <x-slot:actions>
            @if ($reorder)
                <x-ui.button type="submit" :form="$orderForm" class="order-save">Save order</x-ui.button>
            @endif
            <x-ui.button variant="primary" icon="plus" :href="route('categories.create')">New category</x-ui.button>
        </x-slot:actions>
    @endif
    @if ($reorder)
        <x-slot:savebar>
            <x-ui.savebar :form="$orderForm" save-label="Save order" />
        </x-slot:savebar>
    @endif

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Categories">
                <label class="lsearch">
                    <span class="sr-only">Search categories</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Category name or path" maxlength="200">
                </label>
            </form>
            @if ($filtered && $rows !== [])
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($rows === [])
        <section class="sheet" aria-label="Categories">
            @if ($filtered)
                <x-ui.empty icon="search" title="No categories match this search" line="Try another name or path.">
                    <x-ui.button :href="$list">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="box" title="No categories yet" line="Categories sort products into a tree.">
                    @if ($mayEdit)
                        <x-ui.button variant="primary" icon="plus" :href="route('categories.create')">New category</x-ui.button>
                    @endif
                </x-ui.empty>
            @endif
        </section>
    @else
        @if ($mayEdit)
            <form id="{{ $bulkForm }}" method="POST" action="{{ route('categories.bulk') }}">@csrf</form>
        @endif
        <x-ui.table caption="Categories" class="table-categories" :data-tree="$reorder ? $orderForm.'-field' : null">
            @if ($mayEdit)
                <x-slot:bulk>
                    <x-ui.bulk-bar>
                        <x-ui.button size="row" type="submit" :form="$bulkForm" name="action" value="enable">Enable</x-ui.button>
                        <x-ui.button size="row" type="submit" :form="$bulkForm" name="action" value="disable">Disable</x-ui.button>
                    </x-ui.bulk-bar>
                </x-slot:bulk>
            @endif
            <x-slot:head>
                <tr>
                    @if ($mayEdit)
                        <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every category in the list" data-all-check /></label></th>
                    @endif
                    @if ($reorder)
                        <th class="col-handle"><span class="sr-only">Move</span></th>
                    @endif
                    <th>Category</th>
                    <th class="num col-count">Products</th>
                    <th class="num col-count hide-phone">Subcategories</th>
                    <th class="col-status">Status</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($rows as $row)
                @php
                    $category = $row['category'];
                    $id = (int) $category->category_id;
                    $edit = route('categories.edit', $id);
                    $enabled = (int) $category->status === 1;
                @endphp
                <tr data-category="{{ $id }}" data-depth="{{ $row['depth'] }}" @if ($reorder) data-tree-id="{{ $id }}" @endif>
                    @if ($mayEdit)
                        <td class="col-check"><label class="checkcell"><x-ui.checkbox bare :label="'Select '.$category->name" name="ids[]" :value="$id" :form="$bulkForm" data-row-check /></label></td>
                    @endif
                    @if ($reorder)
                        <td class="col-handle">
                            <button type="button" class="tree-handle" data-tree-handle
                                aria-label="Move {{ $category->name }}: drag, or use the arrow keys"
                                title="Drag to move. Left and right change the level."><x-ui.icon name="grip" /></button>
                        </td>
                    @endif
                    <td class="who">
                        <span class="tree-name">
                            @if ($mayEdit)
                                <a class="rowlink" href="{{ $edit }}" data-tree-name>{{ $category->name }}</a>
                            @else
                                <span class="who__name" data-tree-name>{{ $category->name }}</span>
                            @endif
                            <span class="who__desc" data-path data-tree-path @if ($row['depth'] === 0) hidden @endif>{{ $row['depth'] > 0 ? $row['path'] : '' }}</span>
                        </span>
                    </td>
                    <td class="num"><span class="mono" data-products>{{ number_format($row['products']) }}</span></td>
                    <td class="num hide-phone"><span class="mono" data-children data-tree-children>{{ number_format($row['children']) }}</span></td>
                    <td class="col-status"><x-ui.badge :state="$enabled ? 'good' : 'neutral'">{{ $enabled ? 'Enabled' : 'Disabled' }}</x-ui.badge></td>
                    <td class="col-menu">
                        @if ($mayEdit)
                            <x-ui.row-menu :label="'Actions for '.$category->name" :id="'category-menu-'.$id">
                                <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                                @if ($reorder)
                                    <x-ui.menu-item icon="arrow-up" data-tree-move="up">Move up</x-ui.menu-item>
                                    <x-ui.menu-item icon="arrow-down" data-tree-move="down">Move down</x-ui.menu-item>
                                @endif
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('categories.destroy', $id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete '.$category->name.'?'"
                                        data-confirm-text="This cannot be undone. Its products stay in the catalog without it."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        @if ($reorder)
            <form id="{{ $orderForm }}" method="POST" action="{{ route('categories.arrange') }}" data-save-mode="supplied" hidden>
                @csrf
                <input type="hidden" name="order" id="{{ $orderForm }}-field" value="{{ json_encode($order) }}">
            </form>
        @endif
    @endif
</x-blotter.page>
