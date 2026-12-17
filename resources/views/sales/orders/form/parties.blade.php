{{-- Customer, Shipping address and Billing address. The shipping address is the one typed; Same
     as shipping hides the billing address and copies the shipping one into it on save. An order
     whose billing address is blank, or the same as its shipping one, opens with that box on and
     the shipping address in both. --}}
@php
    $o = $order;
    $fields = [
        ['firstname', 'First name', 32, false],
        ['lastname', 'Last name', 32, false],
        ['country', 'Country', 128, false],
        ['zone', 'Province or region', 128, false],
        ['city', 'City', 128, false],
        ['postcode', 'Postcode', 10, false],
        ['address_1', 'Address', 128, true],
        ['address_2', 'Address 2', 128, false],
        ['company', 'Company', 40, false],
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
<section class="sheet" aria-labelledby="order-form-customer-title" data-panel="customer">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-customer-title">Customer</h2></div>
    <div class="grid grid--2">
        <x-ui.input name="firstname" id="of-firstname" label="First name" :value="$value('firstname')" maxlength="32" required autocomplete="off" />
        <x-ui.input name="lastname" id="of-lastname" label="Last name" :value="$value('lastname')" maxlength="32" autocomplete="off" />
        <x-ui.input name="email" id="of-email" label="Email" type="email" :value="$value('email')" maxlength="96" autocomplete="off" />
        <x-ui.input name="telephone" id="of-telephone" label="Telephone" :value="$value('telephone')" maxlength="32" mono autocomplete="off" />
        <x-ui.input name="customer_tin" id="of-customer-tin" label="Customer TIN" :value="$value('customer_tin')" maxlength="32" mono autocomplete="off" />
    </div>
</section>

<section class="sheet" aria-labelledby="order-form-shipping-title" data-panel="shipping">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-shipping-title">Shipping address</h2></div>
    <div class="grid grid--2">
        @foreach ($fields as [$field, $label, $max, $full])
            @if ($full)<div class="span-all">@endif
            <x-ui.input :name="'shipping_'.$field" :id="'of-ship-'.$field" :label="$label" :value="$value('shipping_'.$field)" :maxlength="$max"
                class="of-ship" :data-field="$field" autocomplete="off" />
            @if ($full)</div>@endif
        @endforeach
    </div>
</section>

<section class="sheet" aria-labelledby="order-form-billing-title" data-panel="billing">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-billing-title">Billing address</h2></div>
    <div class="stack">
        <x-ui.checkbox label="Same as shipping" id="of-same" :checked="$same" />
        <div class="grid grid--2" id="of-billing" @if ($same) hidden @endif>
            @foreach ($fields as [$field, $label, $max, $full])
                @if ($full)<div class="span-all">@endif
                <x-ui.input :name="'payment_'.$field" :id="'of-pay-'.$field" :label="$label" :value="$billingValue($field)" :maxlength="$max"
                    class="of-pay" :data-field="$field" autocomplete="off" />
                @if ($full)</div>@endif
            @endforeach
        </div>
    </div>
</section>
