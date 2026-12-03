@php
    $total = $templates->total();
    $filtered = $q !== '';
@endphp
<x-channel.page title="Watermarks" :line="number_format($total).' '.Str::plural('template', $total).'.'">
    @if($canManage && ($total > 0 || $filtered))
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="$createUrl">New template</x-ui.button>
        </x-slot:actions>
    @endif

    @if($total > 0 || $filtered)
        <div class="ltools">
            <form class="ltools__search" method="GET" action="{{ $indexUrl }}" role="search" aria-label="Watermark templates">
                <label class="lsearch">
                    <span class="sr-only">Search templates</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Search templates" maxlength="200">
                </label>
            </form>
            @if($filtered)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$indexUrl">Clear search</x-ui.button>
            @endif
        </div>
    @endif

    @if($templates->count() === 0)
        <section class="sheet" aria-label="Watermarks">
            @if($filtered)
                <x-ui.empty icon="search" title="Nothing matches that">
                    <x-ui.button :href="$indexUrl">Show all</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="image" title="No watermark templates yet">
                    @if($canManage)
                        <x-ui.button variant="primary" icon="plus" :href="$createUrl">New template</x-ui.button>
                    @endif
                </x-ui.empty>
            @endif
        </section>
    @else
        <x-ui.table caption="Watermark templates, and what each one puts on a picture" :rows="$canManage" class="ch-wm">
            <x-slot:head>
                <tr>
                    <th class="ch-wm__mark">Mark</th>
                    <th>Name</th>
                    <th class="hide-phone">Where</th>
                    <th class="num hide-phone">Size</th>
                    <th>Used by</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach($templates as $t)
                @php $used = $usedBy($t->id); @endphp
                <tr>
                    <td class="ch-wm__mark" data-label="Mark"><span class="wm-chip"><img src="{{ $t->markUrl() }}" alt="" loading="lazy"></span></td>
                    <td data-label="Name">
                        @if($canManage)
                            <a class="rowlink" href="{{ $editUrl($t->id) }}">{{ $t->name }}</a>
                        @else
                            <span class="rowlink">{{ $t->name }}</span>
                        @endif
                    </td>
                    <td class="hide-phone" data-label="Where">{{ ucfirst(str_replace('-', ' ', (string) $t->position)) }}</td>
                    <td class="num hide-phone" data-label="Size"><span class="mono">{{ rtrim(rtrim(number_format((float) $t->size_percent, 2), '0'), '.') }}%</span></td>
                    <td data-label="Used by">@if($used !== ''){{ $used }}@else<span class="ink-3">Not used</span>@endif</td>
                    <td class="col-menu">
                        @if($canManage)
                            <x-ui.row-menu :label="'Actions for '.$t->name" :id="'wm-menu-'.$t->id">
                                <x-ui.menu-item icon="pencil" :href="$editUrl($t->id)">Edit</x-ui.menu-item>
                                <hr class="menu__sep">
                                <form method="POST" action="{{ $destroyUrl($t->id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger :disabled="$used !== ''"
                                        :title="$used !== '' ? 'In use: '.$used : null"
                                        :data-confirm="'Delete the template “'.$t->name.'”?'"
                                        data-confirm-text="This cannot be undone."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        @include('partials.channel-pages', ['paginator' => $templates])
    @endif
</x-channel.page>
