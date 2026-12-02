@php
    $list = route('currencies.index');
    $canManage = auth()->user()?->hasPermission('manage_settings/currency') ?? false;
    $defaultCode = \App\Support\Money::defaultCode();
    $filtered = ($q ?? '') !== '';
    $total = $currencies->total();
    $cronLine = '/usr/bin/php '.base_path('artisan').' currencies:update-rates';
    $rateOf = fn ($c) => rtrim(rtrim(number_format((float) $c->exchange_rate, 8, '.', ''), '0'), '.');
    $line = 'A rate says how much of '.$defaultCode.' one unit of that currency is worth.';
@endphp
<x-settings.shell active="currencies" :line="$line" wide>
    @if ($canManage)
        <x-slot:actions>
            <form method="POST" action="{{ route('currencies.update_rates') }}">
                @csrf
                <x-ui.button type="submit">Refresh rates</x-ui.button>
            </form>
            <x-ui.button variant="primary" icon="plus" :href="route('currencies.create')">New currency</x-ui.button>
        </x-slot:actions>
    @endif

    @if ($total > 0 || $filtered)
        <div class="ltools">
            <form class="ltools__search" method="GET" action="{{ $list }}" role="search" aria-label="Currencies">
                <label class="lsearch">
                    <span class="sr-only">Search currencies</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Code or name" maxlength="200">
                </label>
            </form>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>
    @endif

    @if ($total === 0)
        <section class="sheet" aria-label="Currencies">
            @if ($filtered)
                <x-ui.empty icon="search" title="No currencies match this search" line="Try another code or name.">
                    <x-ui.button :href="$list">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="wallet" title="No currencies yet" line="Add the currencies you sell and buy in. One is the default every figure is reported in.">
                    @if ($canManage)
                        <x-ui.button variant="primary" icon="plus" :href="route('currencies.create')">New currency</x-ui.button>
                    @endif
                </x-ui.empty>
            @endif
        </section>
    @else
        <x-ui.table caption="Currencies" class="table-currencies">
            <x-slot:head>
                <tr>
                    <th>Currency</th>
                    <th class="hide-phone">Name</th>
                    <th class="hide-phone col-symbol">Symbol</th>
                    <th class="num col-rate">Rate</th>
                    <th class="col-status">On</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($currencies as $c)
                @php
                    $id = (int) $c->id;
                    $rate = $rateOf($c);
                    $edit = route('currencies.edit', $id);
                @endphp
                <tr data-currency="{{ $id }}">
                    <td class="who">
                        <span class="who__line">
                            @if ($canManage)
                                <a class="rowlink mono" href="{{ $edit }}">{{ $c->code }}</a>
                            @else
                                <span class="mono">{{ $c->code }}</span>
                            @endif
                            @if ($c->is_default)
                                <x-ui.badge state="info" data-default>Default</x-ui.badge>
                            @endif
                        </span>
                    </td>
                    <td class="hide-phone">{{ $c->name }}</td>
                    <td class="hide-phone col-symbol">{{ $c->symbol }}</td>
                    <td class="num col-rate">
                        <span class="mono">{{ $rate }}</span>
                        <span class="rowsub mono">1 {{ $c->code }} = {{ $rate }} {{ $defaultCode }}</span>
                    </td>
                    <td class="col-status"><x-ui.badge :state="$c->status ? 'good' : 'neutral'">{{ $c->status ? 'On' : 'Off' }}</x-ui.badge></td>
                    <td class="col-menu">
                        @if ($canManage)
                            <x-ui.row-menu :label="'Actions for '.$c->code" :id="'currency-menu-'.$id">
                                <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                                @unless ($c->is_default)
                                    <hr class="menu__sep">
                                    <form method="POST" action="{{ route('currencies.destroy', $id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.menu-item icon="trash" type="submit" danger
                                            :data-confirm="'Delete '.$c->code.'?'"
                                            :data-confirm-text="$c->name.' is removed from currency pickers. Amounts already stored in it are unaffected.'"
                                            data-confirm-label="Delete">Delete</x-ui.menu-item>
                                    </form>
                                @endunless
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager class="fixed-pager" :paginator="$currencies" :default="50" />
    @endif

    <x-ui.settings-sheet title="Keeping rates up to date" class="set-after"
        line="Rates come from the European Central Bank through frankfurter.app, once every business day at about 16:00 CET. Refresh rates does it now for every active currency except the default. Add this line to your cron jobs to do it daily at 17:00.">
        <div class="set-sheet__pad">
            <div class="set-code">
                <textarea id="st-cron-cmd" class="set-code__text" rows="1" readonly aria-label="Rate refresh command" spellcheck="false" data-select-all>{{ $cronLine }}</textarea>
                <x-ui.button size="row" icon="copy" data-copy="st-cron-cmd">Copy</x-ui.button>
            </div>
        </div>
    </x-ui.settings-sheet>
</x-settings.shell>
