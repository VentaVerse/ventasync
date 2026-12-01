{{-- The status for every reader; for the manage tier the change form with its note, and the
     status override, which stops a channel sync from changing it. --}}
<section class="sheet card" aria-labelledby="order-status-title" data-panel="status" data-order-status>
    <div class="sheet__head">
        <h2 class="sheet__title" id="order-status-title">Status</h2>
        @if ($statusName !== null)
            <x-ui.badge :state="$statusState" data-status-now>{{ $statusName }}</x-ui.badge>
        @else
            <span class="note" data-status-now>-</span>
        @endif
    </div>
    @if ($canManageOrders)
        <form method="POST" action="{{ route('orders.update_status', $id) }}" class="stack" data-status-form>
            @csrf
            <div class="field">
                <span class="label"><label for="od-status">Status</label></span>
                <select id="od-status" class="select" name="order_status_id" data-status-select
                        data-current="{{ (int) $order->order_status_id }}"
                        data-current-subtract="{{ (int) ($order->status->subtract_stock ?? 0) }}"
                        data-units="{{ (int) $products->sum('quantity') }}">
                    @include('sales.orders.partials._status_options', ['statuses' => $statuses, 'selected' => $order->order_status_id])
                </select>
            </div>
            <div class="field">
                <span class="label"><label for="od-status-note">Note</label></span>
                <textarea class="input textarea" id="od-status-note" name="note" rows="2"></textarea>
            </div>
            <p class="note note--under" data-status-note data-note-default="Moving to or from a status that takes stock changes stock the moment you update.">Moving to or from a status that takes stock changes stock the moment you update.</p>
            <x-ui.button variant="primary" type="submit" data-status-submit>Update status</x-ui.button>
        </form>
        <form method="POST" action="{{ route('orders.toggle_override', $id) }}" class="ooverride">
            @csrf
            <p class="note">
                @if ($order->sync_override)
                    Status override is on. A channel sync no longer changes this order's status or its stock.
                @else
                    Status override is off. Take over to stop a channel sync changing this order's status.
                @endif
            </p>
            <x-ui.button size="row" type="submit">{{ $order->sync_override ? 'Hand back to the channel' : 'Take over the status' }}</x-ui.button>
        </form>
    @endif
</section>
