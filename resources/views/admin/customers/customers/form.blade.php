{{-- The customer page's fields, inside its form. A new customer starts in the default group; a
     choice of None is offered only when the stored group is none. The app's own fields
     (views.details_extra) follow the shared ones. --}}
@php
    $creating = $customer === null;
    $group = $creating ? $defaultGroup : $customer->customer_group_id;
@endphp
<section class="sheet" aria-labelledby="customer-details-title">
    <div class="sheet__head"><h2 class="sheet__title" id="customer-details-title">Details</h2></div>
    <div class="grid grid--2 cform">
        <x-ui.input name="first_name" label="First name" :value="$customer?->first_name" maxlength="128" autocomplete="off" required />
        <x-ui.input name="last_name" label="Last name" :value="$customer?->last_name" maxlength="128" autocomplete="off" required />
        <x-ui.input name="email" label="Email" type="email" :value="$customer?->email" maxlength="255" autocomplete="off" />
        <x-ui.input name="telephone" label="Telephone" type="tel" mono :value="$customer?->telephone" maxlength="32" autocomplete="off" />
        <x-ui.select name="customer_group_id" label="Group" :options="$groupNames" :value="$group"
            :placeholder="$group === null ? 'None' : null" />
        <x-ui.switch name="enabled" label="Enabled" :checked="$creating ? true : (bool) $customer->enabled" />
        @if (config('customers.views.details_extra'))
            @include(config('customers.views.details_extra'), ['customer' => $customer, 'readonly' => false])
        @endif
    </div>
</section>
