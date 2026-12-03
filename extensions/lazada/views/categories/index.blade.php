@php
    $canManageLazada = auth()->user()?->hasPermission('manage_lazada/category') ?? false;

    $q = (string) ($q ?? '');
    $hasSearch = $q !== '';
    $indexUrl = route('ext.lazada.categories.index');
    $line = number_format($categories->total()) . ' ' . ($categories->total() === 1 ? 'category' : 'categories') . ' cached from Lazada.';
@endphp
<x-channel.page title="Categories" :line="$line">
    @if($canManageLazada)
        <x-slot:actions>
            <form method="POST" action="{{ route('ext.lazada.categories.fetch') }}">
                @csrf
                <x-ui.button type="submit" variant="primary" icon="history"
                    title="Pulls Lazada's whole category tree and replaces the cached copy. Presets and listings map to categories from this list, so refresh it when Lazada adds one.">Fetch categories</x-ui.button>
            </form>
        </x-slot:actions>
    @endif

    <div class="ltools">
        <form class="ltools__search" method="GET" action="{{ $indexUrl }}" role="search" aria-label="Categories">
            <label class="lsearch">
                <span class="sr-only">Search categories by name or ID</span>
                <x-ui.icon name="search" />
                <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Category name or ID" maxlength="200">
            </label>
        </form>
        @if($hasSearch)
            <x-ui.button variant="ghost" class="ltools__clear" :href="$indexUrl">Clear search</x-ui.button>
        @endif
    </div>

    @if($categories->count() === 0)
        <section class="sheet" aria-label="Categories">
            @if($hasSearch)
                <x-ui.empty icon="search" title="No categories here" line="Nothing matches that name or ID. Clear the search to see the whole tree.">
                    <x-ui.button :href="$indexUrl">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="layers" title="No categories here"
                    :line="$canManageLazada
                        ? 'Nothing has been cached yet. Click Fetch categories to pull the tree from Lazada.'
                        : 'Nothing has been cached yet. Someone with the manage tier needs to fetch the tree from Lazada.'" />
            @endif
        </section>
    @else
        <x-ui.table caption="Categories" class="ch-cats">
            <x-slot:head>
                <tr>
                    <th class="ch-cats__id">Category ID</th>
                    <th>Name</th>
                    <th class="ch-cats__leaf">Can list here</th>
                    <th class="ch-cats__id hide-phone">Parent ID</th>
                    <th class="num hide-phone">Level</th>
                    <th class="ch-cats__leaf hide-phone">Has variations</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach($categories as $c)
                @php
                    $level = (int) $c->level;
                    $attrUrl = route('ext.lazada.categories.attributes.show', $c->category_id);
                @endphp
                <tr>
                    <td class="ch-cats__id" data-label="Category ID"><span class="mono">{{ $c->category_id }}</span></td>
                    <td data-label="Name">
                        <span class="ch-tree" data-level="{{ min($level, 5) }}"><a class="rowlink" href="{{ $attrUrl }}">{{ $c->name }}</a></span>
                    </td>
                    <td class="ch-cats__leaf" data-label="Can list here">
                        @if($c->leaf)<x-ui.badge state="good">Yes</x-ui.badge>@else<span class="ink-3">No</span>@endif
                    </td>
                    <td class="ch-cats__id hide-phone" data-label="Parent ID">
                        @if($c->parent_id)<span class="mono">{{ $c->parent_id }}</span>@else<span class="ink-3">Top level</span>@endif
                    </td>
                    <td class="num hide-phone" data-label="Level"><span class="mono">{{ $level }}</span></td>
                    <td class="ch-cats__leaf hide-phone" data-label="Has variations">
                        @if(is_null($c->var))<span class="ink-3">Not stated</span>@elseif($c->var)Yes @else<span class="ink-3">No</span>@endif
                    </td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for category '.$c->category_id" :id="'cat-menu-'.$c->category_id">
                            <x-ui.menu-item icon="list" :href="$attrUrl">View attributes</x-ui.menu-item>
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        @include('partials.channel-pages', ['paginator' => $categories])
    @endif
</x-channel.page>
