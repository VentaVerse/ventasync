{{-- Where it goes and who it is billed to, side by side. --}}
@php
    $addressLines = function (string $prefix) use ($order): array {
        $get = fn (string $k) => trim((string) ($order->{$prefix.'_'.$k} ?? ''));
        return array_values(array_filter([
            trim($get('firstname').' '.$get('lastname')),
            $get('company'),
            $get('address_1'),
            $get('address_2'),
            trim($get('city').' '.$get('postcode')),
            $get('zone'),
            $get('country'),
        ], fn ($line) => $line !== ''));
    };
    $shipping = $addressLines('shipping');
    $billing = $addressLines('payment');
@endphp
@if (count($shipping) || count($billing))
    <section class="sheet" aria-labelledby="order-addresses-title" data-panel="addresses">
        <div class="sheet__head"><h2 class="sheet__title" id="order-addresses-title">Addresses</h2></div>
        <div class="grid grid--2 oaddrs">
            <div data-panel="shipping-address">
                <p class="label">Ship to</p>
                @forelse ($shipping as $line)
                    <p @class(['note', 'note--ink' => $loop->first])>{{ $line }}</p>
                @empty
                    <p class="note">No shipping address</p>
                @endforelse
            </div>
            <div data-panel="billing">
                <p class="label">Bill to</p>
                @if ($billing !== [] && $billing === $shipping)
                    <p class="note">Same as shipping</p>
                @else
                    @forelse ($billing as $line)
                        <p @class(['note', 'note--ink' => $loop->first])>{{ $line }}</p>
                    @empty
                        <p class="note">No billing address</p>
                    @endforelse
                @endif
            </div>
        </div>
    </section>
@endif
