{{-- One address of a customer, for adding ($address null) or changing. The fields are the app's
     own partial (views.address_fields) when it has one, else the shared address fields; Default
     follows them. Discard and Save sit at the form's end; saving returns to the customer page's
     Addresses tab. --}}
@use('App\Support\Customers\Customers')
@php
    $creating = $address === null;
    $formId = 'address-form';
    $back = Customers::url('customers.edit', [$customer->getKey(), 'tab' => 'addresses']);
    $name = trim($customer->first_name.' '.$customer->last_name);
    $title = $creating ? 'New address' : 'Edit address';
    $fields = config('customers.views.address_fields') ?: 'customers::customers.address-fields';
    $failed = $errors->any();
@endphp
<x-dynamic-component :component="config('customers.layout')" :title="$title" :header="true"
    :trail="[['Customers', Customers::url('customers.index')], [$name, $back]]" :styles="['resources/css/pages/customers.css']">
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <x-ui.form :id="$formId" mode="beside" autocomplete="off" :cancel="$creating ? $back : null"
        :save-label="$creating ? 'Add address' : 'Save'" :method="$creating ? 'POST' : 'PATCH'"
        :action="$creating ? Customers::url('customers.addresses.store', $customer->getKey()) : Customers::url('customers.addresses.update', [$customer->getKey(), $address->getKey()])">
        <section class="sheet" aria-labelledby="address-title">
            <div class="sheet__head"><h2 class="sheet__title" id="address-title">Address</h2></div>
            @include($fields, ['customer' => $customer, 'address' => $address])
            <div class="address-default">
                <x-ui.switch name="is_default" label="Default address" :checked="$creating ? false : (bool) $address->is_default" />
            </div>
        </section>
    </x-ui.form>
</x-dynamic-component>
