{{-- The customer's details: the page form. --}}
@use('App\Support\Customers\Customers')
{{-- autocomplete off: a browser would otherwise fill the admin's own saved sign-in details
     into a customer's fields. --}}
<x-ui.form :id="$formId" mode="page" autocomplete="off" :method="$creating ? 'POST' : 'PATCH'"
    :action="$creating ? Customers::url('customers.store') : Customers::url('customers.update', $customer->getKey())">
    @include('customers::customers.form')
</x-ui.form>
