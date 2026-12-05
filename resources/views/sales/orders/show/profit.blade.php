{{-- What the order earned: sales, cost of goods, shipping, the normalized fees and the fees added
     by hand, then net profit. The manage tier edits the shipping cost and its own fees in place. --}}
@php
    $netProfit = $orderProfit->netProfit();
    $shippingTotal = $orderProfit->shippingCost();
    $shippingEditable = $canManageOrders && $orderProfit->reportedShippingCost == 0.0;
    $cogsForeign = $dual ? \App\Services\OrderCurrencyService::toForeign($orderProfit->cogs, $orderRate) : null;
    $shippingText = $shippingTotal > 0 ? '-'.\App\Support\Money::base($shippingTotal) : \App\Support\Money::base(0);
@endphp
<section class="sheet" aria-labelledby="order-profit-title" data-panel="profit">
    <div class="sheet__head"><h2 class="sheet__title" id="order-profit-title">Profit</h2></div>
    <dl class="oledger">
        <div>
            <dt>Sales</dt>
            <dd class="mono">{{ \App\Support\Money::base($orderProfit->revenue) }}</dd>
        </div>
        <div>
            <dt>Cost of goods</dt>
            @if ($orderProfit->cogsMissing())
                <dd class="mono">-</dd>
            @else
                <dd @class(['mono', 'is-neg' => $orderProfit->cogs > 0])><x-money :php="-$orderProfit->cogs" :foreign="$cogsForeign !== null ? -$cogsForeign : null" :foreign-code="$order->currency_code" /></dd>
            @endif
        </div>
        @if ($orderProfit->shippingIncome() > 0)
            <div>
                <dt>Shipping the customer paid <button type="button" class="help" data-tip="On your own store the customer pays shipping to you, and you pay the courier. The customer's shipping is your income; what you paid the courier is the shipping cost below." aria-label="Why the customer's shipping counts">?</button></dt>
                <dd class="mono is-pos">+{{ \App\Support\Money::base($orderProfit->shippingIncome()) }}</dd>
            </div>
        @endif
        <div>
            <dt>Shipping cost</dt>
            <dd class="mono">
                @if ($shippingEditable)
                    <button type="button" @class(['od-edit', 'mono', 'is-neg' => $shippingTotal > 0]) data-edit="shipping" data-cost="{{ $orderProfit->ownShippingCost }}" aria-label="Edit shipping cost, now {{ $shippingText }}">{{ $shippingText }}</button>
                @else
                    <span @class(['is-neg' => $shippingTotal > 0])>{{ $shippingText }}</span>
                @endif
            </dd>
        </div>
        @foreach ($orderProfit->fees as $fee)
            @php $ownFee = $fee['fee_id'] !== null && $canManageOrders; @endphp
            <div data-fee-row>
                <dt>
                    @if ($ownFee)
                        <button type="button" class="od-edit" data-edit="fee-label" data-fee-id="{{ $fee['fee_id'] }}" data-label="{{ $fee['label'] }}" data-amount="{{ $fee['amount'] }}" aria-label="Rename the fee {{ $fee['label'] }}">{{ $fee['label'] }}</button>
                    @else
                        {{ $fee['label'] }}
                    @endif
                </dt>
                <dd class="mono is-neg">
                    @if ($ownFee)
                        <button type="button" class="od-edit mono is-neg" data-edit="fee-amount" data-fee-id="{{ $fee['fee_id'] }}" data-amount="{{ $fee['amount'] }}" aria-label="Edit the amount of {{ $fee['label'] }}">-{{ \App\Support\Money::base($fee['amount']) }}</button>
                        <form method="POST" action="{{ route('orders.destroy_fee', [$id, $fee['fee_id']]) }}" class="oledger__del">
                            @csrf
                            @method('DELETE')
                            <x-ui.button variant="ghost" size="row" icon="trash" type="submit" :label="'Remove fee '.$fee['label']"
                                data-confirm="Remove this fee?" data-confirm-label="Remove" />
                        </form>
                    @else
                        -{{ \App\Support\Money::base($fee['amount']) }}
                    @endif
                </dd>
            </div>
        @endforeach
        <div class="oledger__total">
            <dt>
                Net profit
                @unless ($orderProfit->costMissing())
                    <span class="oledger__rates">
                        <span @class(['mono', $marginTone($orderProfit->margin())])>{{ number_format($orderProfit->margin(), 1) }}% margin</span>
                        <span @class(['mono', $marginTone($orderProfit->markup())])>{{ number_format($orderProfit->markup(), 1) }}% markup</span>
                    </span>
                @endunless
            </dt>
            @if ($orderProfit->costMissing())
                <dd class="mono">-</dd>
            @else
                <dd @class(['mono', 'is-neg' => $netProfit < 0])>{{ \App\Support\Money::base($netProfit) }}</dd>
            @endif
        </div>
    </dl>
    @if ($canManageOrders)
        <details class="odisc">
            <summary><x-ui.icon name="plus" />Add fee</summary>
            <form method="POST" action="{{ route('orders.store_fee', $id) }}" class="odisc__form odisc__form--fee">
                @csrf
                <x-ui.input name="label" id="od-fee-label" label="Fee" maxlength="128" required autocomplete="off" />
                <x-ui.input name="amount" id="od-fee-amount" label="Amount" type="number" step="0.01" min="0.01" mono num required :prefix="$defaultSymbol" />
                <x-ui.button type="submit">Add fee</x-ui.button>
            </form>
        </details>
    @endif
</section>
