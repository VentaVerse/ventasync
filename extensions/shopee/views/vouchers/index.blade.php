@php
    $canManage = auth()->user()?->hasPermission('manage_shopee/voucher') ?? false;

    $stateMap = [
        'upcoming' => ['Upcoming', 'info'],
        'ongoing' => ['Ongoing', 'good'],
        'expired' => ['Expired', 'neutral'],
    ];
    $line = $vouchers === null
        ? 'Shopee did not answer.'
        : number_format($vouchers->count()) . ' ' . ($vouchers->count() === 1 ? 'voucher' : 'vouchers') . ' on Shopee right now, fetched as this page loaded.';
    $at = fn ($ts) => \Illuminate\Support\Carbon::createFromTimestamp((int) $ts, config('app.timezone'))->format('M j, Y H:i');
@endphp
<x-channel.page title="Vouchers" :line="$line">
    @if($canManage)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" data-open="voucher-new">New voucher</x-ui.button>
        </x-slot:actions>
    @endif
    @if($vouchers === null)
        <x-slot:banners>
            <x-ui.banner state="bad">@include('partials.channel-answer', ['channel' => 'Shopee', 'raw' => $liveError, 'settingsRoute' => 'ext.shopee.index', 'kit' => true])</x-ui.banner>
        </x-slot:banners>
    @endif

    <div class="ltools">
        <nav class="seg" aria-label="Voucher status">
            @foreach(['all' => 'All', 'upcoming' => 'Upcoming', 'ongoing' => 'Ongoing', 'expired' => 'Expired'] as $value => $label)
                <a class="seg__opt" href="{{ route('ext.shopee.vouchers.index', $value === 'all' ? [] : ['status' => $value]) }}" @if($status === $value) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>

    @if($vouchers === null)
        <section class="sheet" aria-label="Vouchers">
            <x-ui.empty icon="alert" title="Shopee did not answer" line="The voucher list could not be fetched. Nothing shown here is guessed; reload to ask again." />
        </section>
    @elseif($vouchers->isEmpty())
        <section class="sheet" aria-label="Vouchers">
            <x-ui.empty icon="receipt" title="No vouchers here"
                :line="$status === 'all'
                    ? 'The shop has no vouchers yet.' . ($canManage ? ' Click New voucher to create the first one.' : '')
                    : 'No vouchers in that state. Switch the filter to see the rest.'">
                @if($status !== 'all')
                    <x-ui.button :href="route('ext.shopee.vouchers.index')">Show all</x-ui.button>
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
                    [$stateLabel, $stateTone] = $stateMap[$v['state']] ?? [$v['state'], 'neutral'];
                    $isPercent = (int) ($v['reward_type'] ?? 0) === 2 || isset($v['percentage']);
                    $code = (string) ($v['voucher_code'] ?? '');
                @endphp
                <tr>
                    <td data-label="Voucher">
                        <span class="ch-promo__name">{{ $v['voucher_name'] ?? '' }}</span>
                        <span class="rowsub"><span class="mono">{{ $code }}</span> &middot; id <span class="mono">{{ $v['voucher_id'] ?? '' }}</span></span>
                    </td>
                    <td data-label="Reward">
                        @if($isPercent)
                            {{ (int) ($v['percentage'] ?? 0) }}% off
                            @if(!empty($v['max_price']))
                                <span class="rowsub">up to <x-money :php="(float) $v['max_price']" /></span>
                            @endif
                        @else
                            <span class="mono"><x-money :php="(float) ($v['discount_amount'] ?? 0)" /></span> off
                        @endif
                    </td>
                    <td class="num" data-label="Min spend">
                        @if((float) ($v['min_basket_price'] ?? 0) > 0)
                            <span class="mono"><x-money :php="(float) $v['min_basket_price']" /></span>
                        @else
                            <span class="ink-3">None</span>
                        @endif
                    </td>
                    <td class="num" data-label="Uses"><span class="mono">{{ (int) ($v['current_usage'] ?? 0) }} of {{ (int) ($v['usage_quantity'] ?? 0) }}</span></td>
                    <td data-label="Window"><span class="mono">{{ $at($v['start_time'] ?? 0) }}</span> to <span class="mono">{{ $at($v['end_time'] ?? 0) }}</span></td>
                    <td data-label="Status"><x-ui.badge :state="$stateTone">{{ $stateLabel }}</x-ui.badge></td>
                    <td class="ch-promo__act">
                        @if($canManage && in_array($v['state'], ['upcoming', 'ongoing'], true))
                            <x-ui.row-menu :label="'Actions for voucher '.$code">
                                @if($v['state'] === 'upcoming')
                                    <form method="POST" action="{{ route('ext.shopee.vouchers.delete', $v['voucher_id']) }}">
                                        @csrf
                                        <x-ui.menu-item type="submit" icon="trash" danger
                                            :data-confirm="'Delete voucher '.$code.' before it starts?'"
                                            data-confirm-text="Customers never see it, and this cannot be undone."
                                            data-confirm-label="Delete voucher">Delete</x-ui.menu-item>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('ext.shopee.vouchers.end', $v['voucher_id']) }}">
                                        @csrf
                                        <x-ui.menu-item type="submit" icon="x"
                                            :data-confirm="'End voucher '.$code.' now?'"
                                            data-confirm-text="Customers can no longer claim or use it, and an ended voucher cannot restart."
                                            data-confirm-label="End voucher">End now</x-ui.menu-item>
                                    </form>
                                @endif
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    @if($canManage)
        <x-ui.modal id="voucher-new" title="Create a voucher" size="wide" :open="$errors->any()">
            <form method="POST" action="{{ route('ext.shopee.vouchers.store') }}" id="voucher-new-form" class="stack">
                @csrf
                <p class="note">A shop voucher: customers claim it and spend it on anything in the shop. Give an amount off or a percent off, not both. Shopee wants the start in the future.</p>
                <div class="grid grid--2">
                    <x-ui.input name="voucher_name" id="vc-name" label="Name (customers see this)" maxlength="20" />
                    <x-ui.input name="voucher_code" id="vc-code" label="Code (5 letters or numbers)" maxlength="5" placeholder="CODE5" mono />
                    <x-ui.input name="discount_amount" id="vc-amount" type="number" label="Amount off" step="0.01" min="1" placeholder="50.00" mono num />
                    <x-ui.input name="percentage" id="vc-percent" type="number" label="Or percent off" step="1" min="1" max="99" placeholder="10" mono num />
                    <x-ui.input name="max_price" id="vc-cap" type="number" label="Cap (max amount a percent can take off)" step="0.01" min="1" placeholder="100.00" mono num />
                    <x-ui.input name="min_basket_price" id="vc-min" type="number" label="Minimum spend" step="0.01" min="0" placeholder="0" mono num />
                    <x-ui.input name="usage_quantity" id="vc-qty" type="number" label="How many customers can use it" step="1" min="1" placeholder="100" mono num />
                    <x-ui.input name="starts_at" id="vc-from" type="datetime-local" label="From" mono />
                    <x-ui.input name="ends_at" id="vc-to" type="datetime-local" label="To" mono />
                </div>
            </form>
            <x-slot:foot>
                <x-ui.button data-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" form="voucher-new-form">Create on Shopee</x-ui.button>
            </x-slot:foot>
        </x-ui.modal>
    @endif
</x-channel.page>
