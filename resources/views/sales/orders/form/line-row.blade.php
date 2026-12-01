{{-- One line of the order form. The hidden inputs are what posts; the quantity and price boxes
     only feed them. A channel order's line ($ro) is read only. The template copy carries empty
     values and is filled by the page script. --}}
@php
    $ro ??= false;
    $k = $line['idx'];
    $p = 'products['.$k.']';
@endphp
<tr data-line="{{ $k }}" @class(['oline-ro' => $ro])>
    <td>
        <span data-line-hidden>@if ($k !== '__KEY__')
            <input type="hidden" name="{{ $p }}[product_id]" value="{{ $line['product_id'] }}">
            <input type="hidden" name="{{ $p }}[name]" value="{{ $line['label'] }}">
            <input type="hidden" name="{{ $p }}[sku]" value="{{ $line['sku'] }}">
            <input type="hidden" name="{{ $p }}[cost]" value="{{ $line['cost'] }}">
            <input type="hidden" name="{{ $p }}[price]" value="{{ $line['price'] }}">
            <input type="hidden" name="{{ $p }}[quantity]" value="{{ $line['qty'] }}">
            @if ($line['vid'] !== null)
                <input type="hidden" name="{{ $p }}[variation_value_id]" value="{{ $line['vid'] }}">
                <input type="hidden" name="{{ $p }}[variation_type_name]" value="{{ $line['vtype'] }}">
                <input type="hidden" name="{{ $p }}[variation_value]" value="{{ $line['vvalue'] }}">
            @endif
        @endif</span>
        <span class="oname" data-line-name>{{ $line['label'] }}</span>
        <span class="osub">
            <span class="note" data-line-variation @if ($line['vvalue'] === '') hidden @endif>{{ $line['vtype'] }}: {{ $line['vvalue'] }}</span>
            <span class="note mono" data-line-sku>{{ $line['sku'] !== '' ? $line['sku'] : 'No SKU' }}</span>
        </span>
    </td>
    <td class="num" data-label="Quantity">
        @if ($ro)
            <span class="mono" data-line-qty-text>{{ $line['qty'] }}</span>
        @else
            <input class="input input--row mono num w-qty oline__qty" type="number" min="1" value="{{ $line['qty'] }}" data-idx="{{ $k }}" aria-label="Quantity of {{ $line['label'] }}">
        @endif
    </td>
    <td class="num" data-label="Price">
        @if ($ro)
            <span class="mono" data-line-price-text>{{ $line['symbol'] }}{{ $line['priceShown'] }}</span>
        @else
            <div class="affix affix--row">
                <span class="affix__part" aria-hidden="true" data-line-symbol>{{ $line['symbol'] }}</span>
                <input class="input input--row mono num w-price oline__price" type="number" step="0.01" min="0" value="{{ $line['price'] }}" data-idx="{{ $k }}" aria-label="Price of {{ $line['label'] }} in {{ $line['code'] }}">
            </div>
        @endif
    </td>
    <td class="num" data-label="Current price"><span class="mono" data-line-current>{{ $line['current'] ?? '-' }}</span></td>
    <td class="num" data-label="Total">
        <span class="mono oline__total">{{ $line['totalShown'] }}</span>
        <span class="note mono oline__base" @if ($line['baseShown'] === null) hidden @endif>{{ $line['baseShown'] }}</span>
    </td>
    <td class="ocell-remove" data-label="">
        @unless ($ro)
            <x-ui.button variant="ghost" size="row" icon="x" class="oline__x" data-idx="{{ $k }}" :label="'Remove '.$line['label']" />
        @endunless
    </td>
</tr>
