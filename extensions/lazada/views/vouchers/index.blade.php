@php
    $canManage = auth()->user()?->hasPermission('manage_lazada/voucher') ?? false;
    $statusMap = \Extensions\Lazada\Controllers\LazadaVoucherController::STATUS_MAP;
    $tones = ['success' => 'good', 'warning' => 'warn', 'danger' => 'bad', 'info' => 'info', 'neutral' => 'neutral'];
    $money = fn ($v) => is_numeric($v) ? number_format((float) $v, 2) : (string) $v;
    $when = fn ($ms) => $ms ? \Illuminate\Support\Carbon::createFromTimestampMs((int) $ms, config('app.timezone'))->format('M j, Y H:i') : null;
    $line = $vouchers === null
        ? 'Lazada did not answer.'
        : number_format($vouchers->count()) . ' ' . ($vouchers->count() === 1 ? 'voucher' : 'vouchers') . ' on Lazada right now, fetched as this page loaded.';
@endphp
<x-channel.page title="Vouchers" :line="$line">
    @if($canManage)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" data-open="voucher-new">New voucher</x-ui.button>
        </x-slot:actions>
    @endif
    @if($vouchers === null)
        <x-slot:banners>
            <x-ui.banner state="bad">@include('partials.channel-answer', ['channel' => 'Lazada', 'raw' => $liveError, 'settingsRoute' => 'ext.lazada.index', 'kit' => true])</x-ui.banner>
        </x-slot:banners>
    @endif

    <div class="ltools">
        <nav class="seg" aria-label="Voucher status">
            @foreach(['all' => 'All', 'not_start' => 'Upcoming', 'ongoing' => 'Ongoing', 'expired' => 'Expired'] as $value => $label)
                <a class="seg__opt" href="{{ route('ext.lazada.vouchers.index', $value === 'all' ? [] : ['status' => $value]) }}" @if($status === $value) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>

    @if($vouchers === null)
        <section class="sheet" aria-label="Vouchers">
            <x-ui.empty icon="alert" title="Lazada did not answer" line="The voucher list could not be fetched. Nothing shown here is guessed; reload to ask again." />
        </section>
    @elseif($vouchers->isEmpty())
        <section class="sheet" aria-label="Vouchers">
            <x-ui.empty icon="receipt" title="No vouchers here"
                :line="$status === 'all'
                    ? 'The shop has no vouchers yet.' . ($canManage ? ' Click New voucher to create the first one.' : '')
                    : 'No vouchers in that state. Switch the filter to see the rest.'">
                @if($status !== 'all')
                    <x-ui.button :href="route('ext.lazada.vouchers.index')">Show all</x-ui.button>
                @endif
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="Vouchers" phone="cards" :rows="false" class="ch-promo">
            <x-slot:head>
                <tr>
                    <th scope="col">Voucher</th>
                    <th scope="col">Reward</th>
                    <th scope="col" class="num">Min spend</th>
                    <th scope="col" class="num">Uses</th>
                    <th scope="col">Window</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="ch-promo__act"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach($vouchers as $v)
                @php
                    [$stateLabel, $stateTone] = $statusMap[$v['state']] ?? [$v['state'] !== '' ? ucfirst($v['state']) : 'Unknown', 'neutral'];
                    $isPercent = str_contains(strtoupper((string) ($v['discount_type'] ?? '')), 'PERCENT');
                    $canStop = $canManage && in_array($v['state'], ['not_start', 'upcoming', 'ongoing'], true);
                    $notStarted = in_array($v['state'], ['not_start', 'upcoming'], true);
                    $name = (string) ($v['name'] ?? '');
                @endphp
                <tr>
                    <td data-label="Voucher">
                        <span class="ch-promo__name">{{ $name }}</span>
                        <span class="rowsub">id <span class="mono">{{ $v['id'] ?? ($v['voucher_id'] ?? '') }}</span></span>
                    </td>
                    <td data-label="Reward">
                        @if($isPercent)
                            {{ (int) ($v['discount_value'] ?? 0) }}% off
                            @if(!empty($v['max_discount_offering_money_value']))
                                <span class="rowsub">up to <span class="mono">{{ $money($v['max_discount_offering_money_value']) }}</span></span>
                            @endif
                        @else
                            <span class="mono">{{ $money($v['discount_value'] ?? 0) }}</span> off
                        @endif
                    </td>
                    <td class="num" data-label="Min spend">
                        @if((float) ($v['criteria_over_money'] ?? 0) > 0)
                            <span class="mono">{{ $money($v['criteria_over_money']) }}</span>
                        @else
                            <span class="ink-3">None</span>
                        @endif
                    </td>
                    <td class="num" data-label="Uses"><span class="mono">up to {{ (int) ($v['issued'] ?? 0) }}</span></td>
                    <td data-label="Window">
                        @if($when($v['period_start_time'] ?? null))
                            <span class="mono">{{ $when($v['period_start_time']) }}</span> to <span class="mono">{{ $when($v['period_end_time'] ?? null) }}</span>
                        @else
                            <span class="ink-3">Not set</span>
                        @endif
                    </td>
                    <td data-label="Status"><x-ui.badge :state="$tones[$stateTone] ?? 'neutral'">{{ $stateLabel }}</x-ui.badge></td>
                    <td class="ch-promo__act">
                        @if($canStop)
                            <x-ui.row-menu :label="'Actions for voucher '.$name">
                                <form method="POST" action="{{ route('ext.lazada.vouchers.deactivate', $v['id'] ?? ($v['voucher_id'] ?? 0)) }}">
                                    @csrf
                                    <x-ui.menu-item type="submit" icon="x" :danger="$notStarted"
                                        :data-confirm="$notStarted ? 'Cancel voucher '.$name.' before it starts?' : 'End voucher '.$name.' now?'"
                                        :data-confirm-text="$notStarted ? 'Customers never see it, and it cannot be brought back.' : 'Customers can no longer collect or use it, and an ended voucher cannot restart.'"
                                        :data-confirm-label="$notStarted ? 'Cancel voucher' : 'End voucher'">{{ $notStarted ? 'Cancel before it starts' : 'End now' }}</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    @if($canManage)
        <x-ui.modal id="voucher-new" title="Create a voucher" size="wide" :open="$errors->any()">
            <form method="POST" action="{{ route('ext.lazada.vouchers.store') }}" id="voucher-new-form" class="stack">
                @csrf
                <p class="note">A collectible shop voucher: customers collect it and spend it on anything in the shop. Give an amount off or a percent off, not both. Lazada wants the start in the future.</p>
                <div class="grid grid--2">
                    <x-ui.input name="name" id="lv-name" label="Name (customers see this)" maxlength="50" />
                    <x-ui.input name="issued" id="lv-issued" type="number" label="How many customers can use it" step="1" min="1" placeholder="100" mono num />
                    <x-ui.input name="money_off" id="lv-amount" type="number" label="Amount off" step="0.01" min="1" placeholder="50.00" mono num />
                    <x-ui.input name="percentage_off" id="lv-percent" type="number" label="Or percent off" step="1" min="1" max="99" placeholder="10" mono num />
                    <x-ui.input name="max_discount" id="lv-cap" type="number" label="Cap (max amount a percent can take off)" step="0.01" min="1" placeholder="100.00" mono num />
                    <x-ui.input name="min_spend" id="lv-min" type="number" label="Minimum spend" step="0.01" min="0" placeholder="0" mono num />
                    <x-ui.input name="starts_at" id="lv-from" type="datetime-local" label="From" mono />
                    <x-ui.input name="ends_at" id="lv-to" type="datetime-local" label="To" mono />
                </div>
            </form>
            <x-slot:foot>
                <x-ui.button data-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" form="voucher-new-form">Create on Lazada</x-ui.button>
            </x-slot:foot>
        </x-ui.modal>
    @endif
</x-channel.page>
