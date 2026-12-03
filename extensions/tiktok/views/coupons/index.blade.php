@php
    $canManage = auth()->user()?->hasPermission('manage_tiktok/coupon') ?? false;
    $statusMap = \Extensions\TikTok\Controllers\TikTokCouponController::STATUS_MAP;
    $tones = ['success' => 'good', 'warning' => 'warn', 'danger' => 'bad', 'info' => 'info', 'neutral' => 'neutral'];
    $money = fn ($v) => is_numeric($v) ? number_format((float) $v, 2) : (string) $v;
    $at = fn ($ts) => \Illuminate\Support\Carbon::createFromTimestamp((int) $ts, config('app.timezone'))->format('M j, Y H:i');
    $line = $coupons === null
        ? 'TikTok did not answer.'
        : number_format($coupons->count()) . ' ' . ($coupons->count() === 1 ? 'coupon' : 'coupons') . ' on TikTok Shop right now, fetched as this page loaded.';
    $segs = ['all' => 'All'];
    foreach ($statusMap as $value => [$label, $tone]) {
        $segs[strtolower($value)] = $label;
    }
@endphp
<x-channel.page title="Coupons" :line="$line">
    @if($canManage)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" data-open="coupon-new">New coupon</x-ui.button>
        </x-slot:actions>
    @endif
    @if($coupons === null)
        <x-slot:banners>
            <x-ui.banner state="bad">@include('partials.channel-answer', ['channel' => 'TikTok Shop', 'raw' => $liveError, 'settingsRoute' => 'ext.tiktok.index', 'kit' => true])</x-ui.banner>
        </x-slot:banners>
    @endif

    <div class="ltools">
        <nav class="seg" aria-label="Coupon status">
            @foreach($segs as $value => $label)
                <a class="seg__opt" href="{{ route('ext.tiktok.coupons.index', $value === 'all' ? [] : ['status' => $value]) }}" @if($status === $value) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>

    @if($coupons === null)
        <section class="sheet" aria-label="Coupons">
            <x-ui.empty icon="alert" title="TikTok did not answer" line="The coupon list could not be fetched. Nothing shown here is guessed; reload to ask again." />
        </section>
    @elseif($coupons->isEmpty())
        <section class="sheet" aria-label="Coupons">
            <x-ui.empty icon="receipt" title="No coupons here"
                :line="$status === 'all'
                    ? 'The shop has no coupons yet.' . ($canManage ? ' Click New coupon to create the first one.' : '')
                    : 'No coupons in that state. Switch the filter to see the rest.'">
                @if($status !== 'all')
                    <x-ui.button :href="route('ext.tiktok.coupons.index')">Show all</x-ui.button>
                @endif
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="Coupons" phone="cards" :rows="false" class="ch-promo">
            <x-slot:head>
                <tr>
                    <th scope="col">Coupon</th>
                    <th scope="col">Reward</th>
                    <th scope="col" class="num">Min spend</th>
                    <th scope="col" class="num">Uses</th>
                    <th scope="col">Window</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="ch-promo__act"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach($coupons as $cp)
                @php
                    $state = (string) ($cp['status'] ?? '');
                    [$stateLabel, $stateTone] = $statusMap[$state] ?? [$state ?: 'Unknown', 'neutral'];
                    $discount = $cp['discount'] ?? [];
                    $threshold = $cp['threshold'] ?? [];
                    $limits = $cp['usage_limits'] ?? [];
                    $window = $cp['redemption_duration'] ?? ($cp['claim_duration'] ?? []);
                    $canStop = $canManage && in_array($state, ['NOT_START', 'ONGOING'], true);
                    $notStarted = $state === 'NOT_START';
                    $title = (string) ($cp['title'] ?? '');
                @endphp
                <tr>
                    <td data-label="Coupon">
                        <span class="ch-promo__name">{{ $title }}</span>
                        <span class="rowsub">id <span class="mono">{{ $cp['id'] ?? '' }}</span></span>
                    </td>
                    <td data-label="Reward">
                        @if(($discount['type'] ?? '') === 'PERCENTAGE_OFF')
                            {{ (int) ($discount['percentage_off'] ?? 0) }}% off
                            @if(!empty($discount['max_discount']))
                                <span class="rowsub">up to <span class="mono">{{ $money($discount['max_discount']) }}</span></span>
                            @endif
                        @else
                            <span class="mono">{{ $money($discount['money_off'] ?? 0) }}</span> off
                        @endif
                    </td>
                    <td class="num" data-label="Min spend">
                        @if(($threshold['type'] ?? '') === 'MIN_SPEND')
                            <span class="mono">{{ $money($threshold['min_spend'] ?? 0) }}</span>
                        @else
                            <span class="ink-3">None</span>
                        @endif
                    </td>
                    <td class="num" data-label="Uses"><span class="mono">{{ (int) ($cp['claimed_count'] ?? ($limits['claimed_count'] ?? 0)) }} of {{ (int) ($limits['total_claim_count'] ?? 0) }}</span></td>
                    <td data-label="Window">
                        @if(!empty($window['start_time']))
                            <span class="mono">{{ $at($window['start_time']) }}</span> to <span class="mono">{{ $at($window['end_time'] ?? 0) }}</span>
                        @else
                            <span class="ink-3">Not set</span>
                        @endif
                    </td>
                    <td data-label="Status"><x-ui.badge :state="$tones[$stateTone] ?? 'neutral'">{{ $stateLabel }}</x-ui.badge></td>
                    <td class="ch-promo__act">
                        @if($canStop)
                            <x-ui.row-menu :label="'Actions for coupon '.$title">
                                <form method="POST" action="{{ route('ext.tiktok.coupons.deactivate', $cp['id']) }}">
                                    @csrf
                                    <x-ui.menu-item type="submit" icon="x" :danger="$notStarted"
                                        :data-confirm="$notStarted ? 'Cancel coupon '.$title.' before it starts?' : 'End coupon '.$title.' now?'"
                                        :data-confirm-text="$notStarted ? 'Customers never see it, and it cannot be brought back.' : 'Customers can no longer claim or use it, and an ended coupon cannot restart.'"
                                        :data-confirm-label="$notStarted ? 'Cancel coupon' : 'End coupon'">{{ $notStarted ? 'Cancel before it starts' : 'End now' }}</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    @if($canManage)
        <x-ui.modal id="coupon-new" title="Create a coupon" size="wide" :open="$errors->any()">
            <form method="POST" action="{{ route('ext.tiktok.coupons.store') }}" id="coupon-new-form" class="stack">
                @csrf
                <p class="note">A shop coupon: customers claim it and spend it on anything in the shop. Give an amount off or a percent off, not both. TikTok wants the start in the future.</p>
                <div class="grid grid--2">
                    <x-ui.input name="title" id="cp-title" label="Name (customers see this)" maxlength="50" />
                    <x-ui.input name="total_claim_count" id="cp-claims" type="number" label="How many customers can use it" step="1" min="1" placeholder="100" mono num />
                    <x-ui.input name="money_off" id="cp-amount" type="number" label="Amount off" step="0.01" min="1" placeholder="50.00" mono num />
                    <x-ui.input name="percentage_off" id="cp-percent" type="number" label="Or percent off" step="1" min="1" max="99" placeholder="10" mono num />
                    <x-ui.input name="max_discount" id="cp-cap" type="number" label="Cap (max amount a percent can take off)" step="0.01" min="1" placeholder="100.00" mono num />
                    <x-ui.input name="min_spend" id="cp-min" type="number" label="Minimum spend" step="0.01" min="0" placeholder="0" mono num />
                    <x-ui.input name="starts_at" id="cp-from" type="datetime-local" label="From" mono />
                    <x-ui.input name="ends_at" id="cp-to" type="datetime-local" label="To" mono />
                </div>
            </form>
            <x-slot:foot>
                <x-ui.button data-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" form="coupon-new-form">Create on TikTok Shop</x-ui.button>
            </x-slot:foot>
        </x-ui.modal>
    @endif
</x-channel.page>
