{{-- VentaSync's receivables: what was paid against this order and what is still owed. --}}
<section class="sheet" aria-labelledby="order-payments-title" data-panel="payments">
    <div class="sheet__head">
        <h2 class="sheet__title" id="order-payments-title">Payments</h2>
        @if ($order->track_payments)
            @if ($balance <= 0 && $orderTotal > 0)
                <x-ui.badge state="good">Paid in full</x-ui.badge>
            @elseif ($totalPaid > 0)
                <x-ui.badge state="warn">Partly paid</x-ui.badge>
            @endif
            @if ($canManagePayments)
                <span class="sheet__tools">
                    <x-ui.row-menu label="Receivables actions" id="order-receivables-more">
                        <form method="POST" action="{{ route('orders.toggle_payments', $id) }}">
                            @csrf
                            <x-ui.menu-item icon="x" type="submit" data-confirm="Remove this order from receivables?" data-confirm-label="Remove">Remove from receivables</x-ui.menu-item>
                        </form>
                    </x-ui.row-menu>
                </span>
            @endif
        @endif
    </div>
    @if ($order->track_payments)
        <dl class="figs opay__figs">
            <div><dt>Total paid</dt><dd class="mono">{{ \App\Support\Money::base($totalPaid) }}</dd></div>
            <div><dt>Balance</dt><dd @class(['mono', 'is-warn' => $balance > 0])>{{ \App\Support\Money::base(max(0, $balance)) }}</dd></div>
        </dl>
        @if ($payments->count())
            <ul class="opay">
                @foreach ($payments as $pay)
                    <li class="opay__row">
                        <span class="mono opay__when">{{ $pay->paid_at->format('Y-m-d') }}</span>
                        <span class="opay__what">{{ $pay->payment_method }}@if ($pay->reference_no) <span class="mono">{{ $pay->reference_no }}</span>@endif @if ($pay->note)<span class="note">{{ $pay->note }}</span>@endif</span>
                        <span class="mono opay__amount">{{ \App\Support\Money::base((float) $pay->amount) }}</span>
                        @if ($canManagePayments)
                            <x-ui.row-menu :label="'Actions for the payment of '.$pay->paid_at->format('Y-m-d')" :id="'payment-menu-'.$pay->id">
                                <form method="POST" action="{{ route('orders.destroy_payment', [$id, $pay->id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger data-confirm="Delete this payment?" data-confirm-label="Delete">Delete payment</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        @endif
                    </li>
                @endforeach
            </ul>
        @elseif ($orderTotal > 0)
            <p class="note">No payments recorded.</p>
        @endif
        @if ($canManagePayments)
            <details class="odisc">
                <summary><x-ui.icon name="plus" />Record a payment</summary>
                <form method="POST" action="{{ route('orders.store_payment', $id) }}" class="odisc__form">
                    @csrf
                    <div class="grid2">
                        <x-ui.input name="paid_at" id="od-pay-date" label="Date" type="date" mono :value="date('Y-m-d')" />
                        <x-ui.input name="amount" id="od-pay-amount" label="Amount" type="number" step="0.01" min="0.01" mono num :prefix="$defaultSymbol"
                            :value="$balance > 0 ? number_format($balance, 2, '.', '') : null" />
                        <x-ui.select name="payment_method" id="od-pay-method" label="Method"
                            :options="array_combine(\App\Services\Sales\Receivables::METHODS, \App\Services\Sales\Receivables::METHODS)" />
                        <x-ui.input name="reference_no" id="od-pay-ref" label="Reference number" autocomplete="off" />
                        <x-ui.input name="note" id="od-pay-note" label="Note" autocomplete="off" />
                    </div>
                    <x-ui.button type="submit">Add payment</x-ui.button>
                </form>
            </details>
        @endif
    @elseif ($canManageOrders)
        <p class="note">Not in receivables.</p>
        <form method="POST" action="{{ route('orders.toggle_payments', $id) }}" class="opay__add">
            @csrf
            <x-ui.button size="row" type="submit">Add to receivables</x-ui.button>
        </form>
    @endif
</section>
