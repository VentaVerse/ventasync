{{-- The customer's details: the page form for a reader who can edit, else the details read only. --}}
@use('App\Support\Customers\Customers')
@if ($mayEdit)
    {{-- autocomplete off: a browser would otherwise fill the admin's own saved sign-in details
         into a customer's fields. --}}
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
