{{-- The status for every reader; for the manage tier the change form, and the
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
            <x-ui.button variant="primary" type="submit" data-status-submit>Update status</x-ui.button>
        </form>
        <form method="POST" action="{{ route('orders.toggle_override', $id) }}" class="ooverride">
            @csrf
            <x-ui.button size="row" type="submit">{{ $order->sync_override ? 'Hand back to the channel' : 'Take over the status' }}</x-ui.button>
        </form>
    @endif
</section>
