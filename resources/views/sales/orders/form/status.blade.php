{{-- The status the order is saved with, its tracking number on an edit, and the customer's note. --}}
<section class="sheet card" aria-labelledby="order-form-status-title" data-panel="status">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-status-title">Status</h2></div>
    <div class="stack">
        <div class="field">
            <span class="label"><label for="of-status">Status</label></span>
            <select class="select" id="of-status" name="order_status_id" data-status-select data-current-subtract="{{ $creating ? 0 : (int) ($order->status->subtract_stock ?? 0) }}" @error('order_status_id') aria-invalid="true" @enderror>
                @include('sales.orders.partials._status_options', ['statuses' => $statuses, 'selected' => (int) old('order_status_id', $creating ? 1 : $order->order_status_id)])
            </select>
            @error('order_status_id')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
            <p class="note note--under" data-status-note hidden></p>
        </div>
        @unless ($creating)
            <x-ui.input name="tracking_number" id="of-tracking" label="Tracking" :value="old('tracking_number', $order->tracking_number)" maxlength="32" mono autocomplete="off" />
        @endunless
        <div class="field">
            <span class="label"><label for="of-customer-note">Customer note</label></span>
            <textarea class="input textarea" id="of-customer-note" name="customer_note" rows="3">{{ old('customer_note', $creating ? '' : $order->customer_note) }}</textarea>
            <p class="note note--under">{{ $creating ? 'Kept with the order and shown on its first history entry.' : 'Added to the history entry this save writes.' }}</p>
        </div>
    </div>
</section>
