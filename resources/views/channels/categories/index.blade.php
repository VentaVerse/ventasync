@php
    $line = number_format($total) . ' ' . ($total === 1 ? 'category' : 'categories') . ' cached from ' . $storeName
        . ($fetchedAt ? ', fetched ' . $fetchedAt->timezone(config('app.timezone'))->format('j M Y, g:i A') : '') . '.';
@endphp
<x-channel.page title="Categories" :line="$line">
    @if($canManage)
        <x-slot:actions>
            <form method="POST" action="{{ $fetchUrl }}">
                @csrf
                <x-ui.button type="submit" variant="primary" icon="history"
                    :title="'Pulls '.$storeName.'\'s whole category tree and replaces the cached copy. Fetch again when the store adds a category.'">Fetch categories</x-ui.button>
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
        @if($q !== '')
            <x-ui.button variant="ghost" class="ltools__clear" :href="$indexUrl">Clear search</x-ui.button>
        @endif
    </div>

    @if($categories->count() === 0)
        <section class="sheet" aria-label="Categories">
            @if($q !== '')
                <x-ui.empty icon="search" title="No categories here" line="Nothing matches that name or ID. Clear the search to see the whole tree.">
                    <x-ui.button :href="$indexUrl">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="layers" title="No categories here"
                    :line="$canManage
                        ? 'Nothing has been cached yet. Click Fetch categories to pull the tree from ' . $storeName . '.'
                        : 'Nothing has been cached yet. Someone with the manage tier needs to fetch the tree from ' . $storeName . '.'" />
            @endif
        </section>
    @else
        <x-ui.table caption="Categories" :rows="false" class="ch-cats">
            <x-slot:head>
                <tr>
                    <th class="ch-cats__id">Category ID</th>
                    <th>Name</th>
                    @if($leafOnly)
                        <th class="ch-cats__leaf">Can list here</th>
                    @endif
                    <th class="ch-cats__id hide-phone">Parent ID</th>
                    <th class="num hide-phone">Level</th>
                </tr>
            </x-slot:head>
            @foreach($categories as $c)
                <tr>
                    <td class="ch-cats__id" data-label="Category ID"><span class="mono">{{ $c->id }}</span></td>
                    <td data-label="Name">{{ $c->path }}</td>
                    @if($leafOnly)
                        <td class="ch-cats__leaf" data-label="Can list here">
                            @if($c->leaf)
                                <x-ui.badge state="good">Yes</x-ui.badge>
                            @else
                                <span class="ink-3">No</span>
                            @endif
                        </td>
                    @endif
                    <td class="ch-cats__id hide-phone" data-label="Parent ID">
                        @if($c->parent_id)<span class="mono">{{ $c->parent_id }}</span>@else<span class="ink-3">Top level</span>@endif
                    </td>
                    <td class="num hide-phone" data-label="Level"><span class="mono">{{ $c->level }}</span></td>
                </tr>
            @endforeach
        </x-ui.table>
        @include('partials.channel-pages', ['paginator' => $categories])
    @endif
</x-channel.page>
