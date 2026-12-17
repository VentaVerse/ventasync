{{-- Payment and status: the payment method, the status the order is saved with, the order's
     currency and its rate, and the customer's note. --}}
<section class="sheet" aria-labelledby="order-form-status-title" data-panel="status">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-status-title">Payment and status</h2></div>
    <div class="grid grid--2">
        <x-ui.input name="payment_method" id="of-pay-method" label="Payment method" :value="old('payment_method', $order?->payment_method)" maxlength="128" autocomplete="off" />
        <div class="field">
            <span class="label"><label for="of-status">Status</label></span>
            <select class="select" id="of-status" name="order_status_id" @error('order_status_id') aria-invalid="true" @enderror>
                @include('sales.orders.partials._status_options', ['statuses' => $statuses, 'selected' => (int) old('order_status_id', $creating ? 1 : $order->order_status_id)])
            </select>
            @error('order_status_id')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
        </div>
        @include('sales.orders.partials._currency', $currency)
        <div class="field span-all">
            <span class="label"><label for="of-customer-note">Customer note</label></span>
            <textarea class="input textarea" id="of-customer-note" name="customer_note" rows="3">{{ old('customer_note', $creating ? '' : $order->customer_note) }}</textarea>
        </div>
    </div>
</section>
