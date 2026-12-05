{{-- The customer page, for adding a customer ($customer null) or for one customer. One page form
     posting to the customer doors; Save sits in the header and in the save bar, and Delete in the
     header's overflow menu behind the kit's confirm. A saved customer's page is in tabs: Details,
     Addresses (with a count), Orders (for a reader the app lets see orders) and then the app's own
     tabs (CustomerRecordTabs). The open tab is in the address (?tab=), and a form that came back
     with errors opens Details. The app's own header actions (views.record_actions) come first in
     the header. Without customers.edit the customer is shown read only, with no save, address or
     delete control. --}}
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
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString('<span>ID <span class="mono">'.e((string) $customer->getKey()).'</span></span>'
        .($customer->created_at ? '<span>Added <span class="mono">'.e($customer->created_at->format('Y-m-d')).'</span></span>' : ''));

    // The tabs of a saved customer. The app's own keys never replace the shared three.
    $tabs = [];
    if (! $creating) {
        $tabs['details'] = ['label' => 'Details'];
        $tabs['addresses'] = ['label' => 'Addresses', 'count' => $addresses->count()];
        if ($orders !== null) {
            $tabs['orders'] = ['label' => 'Orders', 'count' => $orders->total()];
        }
        foreach ($appTabs ?? [] as $key => $tab) {
            $tabs[$key] ??= $tab;
        }
    }
    $asked = (string) request('tab', '');
    $open = $failed || ! array_key_exists($asked, $tabs) ? 'details' : $asked;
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

    @if ($creating)
        <div class="cstack">
            @include('customers::customers.details')
        </div>
    @else
        <div class="tabs" role="tablist" aria-label="Customer sections" data-tabs="tab">
            @foreach ($tabs as $key => $tab)
                <button type="button" class="tab" role="tab" id="customer-tab-{{ $key }}" aria-controls="customer-panel-{{ $key }}" data-tab="{{ $key }}"
                    aria-selected="{{ $key === $open ? 'true' : 'false' }}" tabindex="{{ $key === $open ? '0' : '-1' }}"
                    @if ($failed && $key === 'details') data-tab-start @endif>
                    {{ $tab['label'] }}
                    @if (($tab['count'] ?? null) !== null)
                        <span @class(['tab__count', 'is-zero' => (int) $tab['count'] === 0])>{{ number_format((int) $tab['count']) }}</span>
                    @endif
                </button>
            @endforeach
        </div>
        @foreach ($tabs as $key => $tab)
            <div class="cstack" role="tabpanel" id="customer-panel-{{ $key }}" aria-labelledby="customer-tab-{{ $key }}" tabindex="0" @if ($key !== $open) hidden @endif>
                @if ($key === 'details')
                    @include('customers::customers.details')
                @elseif ($key === 'addresses')
                    @include('customers::customers.addresses')
                @elseif ($key === 'orders')
                    @include('customers::customers.orders')
                @else
                    @include($tab['view'], ['customer' => $customer, 'mayEdit' => $mayEdit])
                @endif
            </div>
        @endforeach
    @endif
</x-dynamic-component>
