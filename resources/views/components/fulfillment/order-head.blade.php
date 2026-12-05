@props(['cols', 'label' => 'Order', 'number' => null, 'href' => null, 'customer' => false, 'count' => null, 'sales' => null, 'salesHref' => null, 'date' => null, 'dateLabel' => 'Created', 'note' => null])
@php $fqNote = $note ? \App\Support\Fulfillment\BuyerNotes::of($note) : ''; @endphp
<tr class="tgroup__head fq-head">
    <td colspan="{{ $cols }}">
        <div class="tgroup__bar">
            <div class="tgroup__lead">
                {{ $check ?? '' }}
                <span class="tgroup__key">{{ $label }}</span>
                @if(($number ?? '') !== '' && $href)
                    <a class="tgroup__title fq-no" href="{{ $href }}">{{ $number }}</a>
                @elseif(($number ?? '') !== '')
                    <span class="tgroup__title fq-no">{{ $number }}</span>
                @else
                    <span class="tgroup__note">No {{ strtolower($label) }} number</span>
                @endif
                <span class="tgroup__break" aria-hidden="true"></span>
                @if($customer !== false)
                    <span class="tgroup__key">Customer</span>
                    <span class="tgroup__val fq-who">{{ ($customer ?? '') !== '' ? $customer : 'Not recorded' }}</span>
                @endif
                @if($count !== null && $count > 0)<span class="tgroup__note">{{ $count }} {{ $count === 1 ? 'item' : 'items' }}</span>@endif
                {{ $slot }}
                @if($sales && $salesHref)
                    <a class="tgroup__link" href="{{ $salesHref }}">Sales order {{ $sales }}</a>
                @elseif($sales)
                    <span class="tgroup__note">Sales order {{ $sales }}</span>
                @endif
            </div>
            @if($date)
                <div class="tgroup__end"><span class="tgroup__key">{{ $dateLabel }}</span><span class="tgroup__date">{{ $date }}</span></div>
            @endif
        </div>
    </td>
</tr>
@if($fqNote !== '')
    <tr class="fq-noterow"><td colspan="{{ $cols }}"><x-fulfillment.buyer-note :order="$note" /></td></tr>
@endif
