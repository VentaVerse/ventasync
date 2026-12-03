@php
    $canManageTiktok = auth()->user()?->hasPermission('manage_tiktok/category') ?? false;

    $q = (string) ($q ?? '');
    $hasSearch = $q !== '';
    $indexUrl = route('ext.tiktok.categories.index');
    $line = number_format($categories->total()) . ' ' . ($categories->total() === 1 ? 'category' : 'categories') . ' cached from TikTok Shop.';
@endphp
<x-channel.page title="Categories" :line="$line">
    @if($canManageTiktok)
        <x-slot:actions>
            <form method="POST" action="{{ route('ext.tiktok.categories.sync') }}">
                @csrf
                <x-ui.button type="submit" variant="primary" icon="history"
                    title="Pulls TikTok Shop's category tree into the local cache. Presets pick their TikTok category from this list, so refresh it when TikTok adds one.">Fetch categories</x-ui.button>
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
                    :line="$canManageTiktok
                        ? 'Nothing has been cached yet. Click Fetch categories to pull the tree from TikTok Shop.'
                        : 'Nothing has been cached yet. Someone with the manage tier needs to fetch the tree from TikTok Shop.'" />
            @endif
        </section>
    @else
        <x-ui.table caption="Categories" :rows="false" class="ch-cats">
            <x-slot:head>
                <tr>
                    <th class="ch-cats__id">Category ID</th>
                    <th>Name</th>
                    <th class="ch-cats__leaf">Can list here</th>
                    <th class="ch-cats__id hide-phone">Parent ID</th>
                    <th class="hide-phone">Selling permissions</th>
                </tr>
            </x-slot:head>
            @foreach($categories as $c)
                @php
                    $perms = is_array($c->permission_statuses)
                        ? $c->permission_statuses
                        : (json_decode((string) $c->permission_statuses, true) ?: []);
                    $perms = array_values(array_filter(array_map(
                        fn ($p) => is_scalar($p) ? trim((string) $p) : '',
                        $perms
                    ), fn ($p) => $p !== ''));
                @endphp
                <tr>
                    <td class="ch-cats__id" data-label="Category ID"><span class="mono">{{ $c->id }}</span></td>
                    <td data-label="Name">{{ $c->name }}</td>
                    <td class="ch-cats__leaf" data-label="Can list here">
                        @if($c->is_leaf)<x-ui.badge state="good">Yes</x-ui.badge>@else<span class="ink-3">No</span>@endif
                    </td>
                    <td class="ch-cats__id hide-phone" data-label="Parent ID">
                        @if($c->parent_id)<span class="mono">{{ $c->parent_id }}</span>@else<span class="ink-3">Top level</span>@endif
                    </td>
                    <td class="hide-phone" data-label="Selling permissions">
                        @if(count($perms) === 0)<span class="ink-3">None stated</span>@else<span class="ch-cats__sub mono">{{ implode(', ', $perms) }}</span>@endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        @include('partials.channel-pages', ['paginator' => $categories])
    @endif
</x-channel.page>
