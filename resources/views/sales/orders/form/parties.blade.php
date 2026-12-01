{{-- Customer, Shipping, Billing and Payment method. The shipping address is the one typed; Same
     as shipping hides the billing address and copies the shipping one into it on save. An order
     whose billing address is blank, or the same as its shipping one, opens with that box on and
     the shipping address in both. --}}
@php
    $o = $order;
    $fields = [
        ['firstname', 'First name', 32],
        ['lastname', 'Last name', 32],
        ['company', 'Company', 40],
        ['address_1', 'Address', 128],
        ['address_2', 'Address 2', 128],
        ['city', 'City', 128],
        ['postcode', 'Postcode', 10],
        ['zone', 'Province or region', 128],
        ['country', 'Country', 128],
    ];
    $same = $o === null;
    if ($o !== null) {
        $pick = fn (string $prefix) => array_map(fn ($k) => trim((string) ($o->{$prefix.'_'.$k} ?? '')), ['firstname', 'lastname', 'address_1', 'city', 'postcode']);
        $billing = $pick('payment');
        $shipping = $pick('shipping');
        $same = implode('|', $billing) === '||||' || $billing === $shipping;
    }
    $value = fn (string $field) => old($field, $o?->{$field});
    $billingValue = fn (string $k) => old('payment_'.$k, $o === null ? null : ($same ? $o->{'shipping_'.$k} : $o->{'payment_'.$k}));
@endphp
<section class="sheet card" aria-labelledby="order-form-customer-title" data-panel="customer">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-customer-title">Customer</h2></div>
    <div class="stack">
        <x-ui.input name="firstname" id="of-firstname" label="First name" :value="$value('firstname')" maxlength="32" required autocomplete="off" />
        <x-ui.input name="lastname" id="of-lastname" label="Last name" :value="$value('lastname')" maxlength="32" autocomplete="off" />
        <x-ui.input name="email" id="of-email" label="Email" type="email" :value="$value('email')" maxlength="96" autocomplete="off" />
        <x-ui.input name="telephone" id="of-telephone" label="Telephone" :value="$value('telephone')" maxlength="32" mono autocomplete="off" />
        <x-ui.input name="customer_tin" id="of-customer-tin" label="Customer TIN" :value="$value('customer_tin')" maxlength="32" mono autocomplete="off" />
    </div>
</section>

<section class="sheet card" aria-labelledby="order-form-shipping-title" data-panel="shipping">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-shipping-title">Shipping</h2></div>
    <div class="stack">
        <div class="oaddr">
            @foreach ($fields as [$field, $label, $max])
                <x-ui.input :name="'shipping_'.$field" :id="'of-ship-'.$field" :label="$label" :value="$value('shipping_'.$field)" :maxlength="$max"
                    class="of-ship" :data-field="$field" autocomplete="off" />
            @endforeach
        </div>
        <x-ui.input name="shipping_method" id="of-ship-method" label="Shipping method" :value="$value('shipping_method')" autocomplete="off" />
    </div>
</section>

<section class="sheet card" aria-labelledby="order-form-billing-title" data-panel="billing">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-billing-title">Billing</h2></div>
    <div class="stack">
        <x-ui.checkbox label="Same as shipping" id="of-same" :checked="$same" />
        <div class="oaddr" id="of-billing" @if ($same) hidden @endif>
            @foreach ($fields as [$field, $label, $max])
                <x-ui.input :name="'payment_'.$field" :id="'of-pay-'.$field" :label="$label" :value="$billingValue($field)" :maxlength="$max"
                    class="of-pay" :data-field="$field" autocomplete="off" />
            @endforeach
        </div>
    </div>
</section>

<section class="sheet card" aria-labelledby="order-form-payment-title" data-panel="payment">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-payment-title">Payment method</h2></div>
    <x-ui.input name="payment_method" id="of-pay-method" label="Payment method" :value="$value('payment_method')" maxlength="128" autocomplete="off" />
</section>
