{{-- A customer's addresses, the default first: a few lines each, a Default badge, and a row menu
     with Edit, Make default and Delete for a reader who can edit. --}}
@use('App\Support\Customers\Customers')
@php
    $hasForms = $mayEdit && Customers::hasRoute('customers.addresses.create');
    $customerId = $customer->getKey();
@endphp
<section class="sheet sheet--flush" aria-labelledby="customer-addresses-title" data-addresses>
    <div class="sheet__head">
        <h2 class="sheet__title" id="customer-addresses-title">Addresses</h2>
        @if ($hasForms)
            <div class="sheet__tools">
                <x-ui.button icon="plus" :href="Customers::url('customers.addresses.create', $customerId)">Add address</x-ui.button>
            </div>
        @endif
    </div>
    @if ($addresses->isEmpty())
        <x-ui.empty icon="pin" title="No addresses" />
    @else
        <table class="table caddr">
            <caption class="sr-only">Addresses</caption>
            <thead class="sr-only">
                <tr>
                    <th>Address</th>
                    @if ($hasForms)
                        <th class="col-menu"><span class="sr-only">Actions</span></th>
                    @endif
                </tr>
            </thead>
            <tbody>
            @foreach ($addresses as $address)
                @php
                    $id = (int) $address->getKey();
                    $who = trim($address->first_name.' '.$address->last_name);
                    $place = collect([$address->barangay, $address->district, $address->city, $address->state, $address->postcode, $address->country])->filter(fn ($v) => filled($v))->implode(', ');
                    $lines = collect([$who, $address->company, $address->address_1, $address->address_2, $place, $address->telephone])->filter(fn ($v) => filled($v))->values();
                @endphp
                <tr data-address="{{ $id }}">
                    <td>
                        @forelse ($lines as $line)
                            <div>{{ $line }}@if ($loop->first && $address->is_default)<x-ui.badge state="info" data-default>Default</x-ui.badge>@endif</div>
                        @empty
                            @if ($address->is_default)<x-ui.badge state="info" data-default>Default</x-ui.badge>@endif
                        @endforelse
                    </td>
                    @if ($hasForms)
                        <td class="col-menu">
                            <x-ui.row-menu label="Address actions" :id="'address-menu-'.$id">
                                <x-ui.menu-item icon="pencil" :href="Customers::url('customers.addresses.edit', [$customerId, $id])">Edit</x-ui.menu-item>
                                @unless ($address->is_default)
                                    <form method="POST" action="{{ Customers::url('customers.addresses.default', [$customerId, $id]) }}">
                                        @csrf
                                        <x-ui.menu-item icon="check" type="submit">Make default</x-ui.menu-item>
                                    </form>
                                @endunless
                                <hr class="menu__sep">
                                <form method="POST" action="{{ Customers::url('customers.addresses.destroy', [$customerId, $id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger data-confirm="Delete this address?" data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        </td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
