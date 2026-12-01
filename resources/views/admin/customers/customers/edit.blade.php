{{-- The customer page, for adding a customer ($customer null) or for one customer. One page form
     posting to the customer doors; Save sits in the header and in the save bar, and Delete in the
     header's overflow menu behind the kit's confirm. Under the details come the addresses, the
     latest orders (for a reader the app lets see orders) and the app's own panels. The app's own
     header actions (views.record_actions) come first in the header. Without customers.edit the
     customer is shown read only, with no save, address or delete control. --}}
@use('App\Support\Customers\Customers')
@php
    $creating = $customer === null;
    $formId = 'customer-form';
    $list = Customers::url('customers.index');
    $name = $creating ? 'New customer' : trim($customer->first_name.' '.$customer->last_name);
    $saveLabel = $creating ? 'Create customer' : 'Save';
    $refusal = $errors->first('customer') ?: null;
    $failed = $refusal === null && $errors->any();
    $recordActions = $creating ? null : config('customers.views.record_actions');
    $recordPanels = $creating ? null : config('customers.views.record_panels');
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString('<span>ID <span class="mono">'.e((string) $customer->getKey()).'</span></span>'
        .($customer->created_at ? '<span>Added <span class="mono">'.e($customer->created_at->format('Y-m-d')).'</span></span>' : ''));
@endphp
<x-dynamic-component :component="config('customers.layout')" :title="$name" :stamp="$stamp" :header="true"
    :trail="[['Customers', $list]]" :styles="['resources/css/pages/customers.css']">
    @if ($mayEdit || $recordActions)
        <x-slot:actions>
            @if ($recordActions)
                @include($recordActions, ['customer' => $customer, 'mayEdit' => $mayEdit])
            @endif
            @if ($mayEdit)
                @unless ($creating)
                    <x-ui.row-menu :label="'More actions for '.$name" id="customer-more">
                        <form method="POST" action="{{ Customers::url('customers.destroy', $customer->getKey()) }}">
                            @csrf
                            @method('DELETE')
                            <x-ui.menu-item icon="trash" type="submit" danger
                                :data-confirm="'Delete '.$name.'?'"
                                data-confirm-text="This cannot be undone. Their addresses go with them; their orders stay."
                                data-confirm-label="Delete">Delete</x-ui.menu-item>
                        </form>
                    </x-ui.row-menu>
                @endunless
                <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
            @endif
        </x-slot:actions>
    @endif
    @if ($mayEdit)
        <x-slot:savebar>
            <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
        </x-slot:savebar>
    @endif
    @if ($refusal !== null || $failed)
        <x-slot:banners>
            @if ($refusal !== null)
                <x-ui.banner state="bad" data-refusal><strong>{{ $refusal }}</strong></x-ui.banner>
            @else
                <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
            @endif
        </x-slot:banners>
    @endif

    <div class="cstack">
        @if ($mayEdit)
            {{-- autocomplete off: a browser would otherwise fill the admin's own saved sign-in
                 details into a customer's fields. --}}
            <x-ui.form :id="$formId" mode="page" autocomplete="off" :method="$creating ? 'POST' : 'PATCH'"
                :action="$creating ? Customers::url('customers.store') : Customers::url('customers.update', $customer->getKey())">
                @include('customers::customers.form')
            </x-ui.form>
        @else
            <section class="sheet" aria-labelledby="customer-details-title">
                <div class="sheet__head"><h2 class="sheet__title" id="customer-details-title">Details</h2></div>
                <div class="kvs">
                    <div class="kv"><span>First name</span><span>{{ $customer->first_name }}</span></div>
                    <div class="kv"><span>Last name</span><span>{{ $customer->last_name }}</span></div>
                    <div class="kv"><span>Email</span>@if (filled($customer->email))<span>{{ $customer->email }}</span>@else<span class="ink-3">None</span>@endif</div>
                    <div class="kv"><span>Telephone</span>@if (filled($customer->telephone))<span>{{ $customer->telephone }}</span>@else<span class="ink-3">None</span>@endif</div>
                    <div class="kv"><span>Group</span>@if ($customer->customer_group_id !== null && isset($groupNames[$customer->customer_group_id]))<span>{{ $groupNames[$customer->customer_group_id] }}</span>@else<span class="ink-3">None</span>@endif</div>
                    <div class="kv"><span>Enabled</span><span>{{ $customer->enabled ? 'Yes' : 'No' }}</span></div>
                    @if (config('customers.views.details_extra'))
                        @include(config('customers.views.details_extra'), ['customer' => $customer, 'readonly' => true])
                    @endif
                </div>
            </section>
        @endif

        @unless ($creating)
            @include('customers::customers.addresses')
            @if ($orders !== null)
                @include('customers::customers.orders')
            @endif
            @if ($recordPanels)
                @include($recordPanels, ['customer' => $customer, 'mayEdit' => $mayEdit])
            @endif
        @endunless
    </div>
</x-dynamic-component>
