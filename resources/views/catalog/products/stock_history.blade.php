{{-- A product's stock history in the kit's list shape: the product in the trail and the stamp,
     the all-time added and deducted totals in the header line, then every movement, newest first. --}}
@php
    $list = route('products.index');
    $backUrl = \App\Support\BackTo::safe(request()->query('back'), $list);
    $name = $product->name !== '' ? $product->name : 'Untitled product';
    $edit = route('products.edit', $product->product_id);

    $stamp = new \Illuminate\Support\HtmlString(
        '<span class="mono">'.e($product->sku ?: 'No SKU').'</span>'
        .'<span aria-hidden="true">&middot;</span><span>ID <span class="mono">'.e($product->product_id).'</span></span>'
    );
    $line = number_format((int) $product->quantity).' on hand. '
        .number_format((int) $totalAdded).' added and '.number_format(abs((int) $totalDeducted)).' deducted, all time.';

    $typeState = fn (string $t) => match ($t) {
        'deduct' => 'bad',
        'restore' => 'good',
        default => 'neutral',
    };
    $typeLabel = fn (string $t) => match ($t) {
        'deduct' => 'Deducted',
        'restore' => 'Restored',
        'set' => 'Set',
        default => ucfirst($t),
    };
    $sourceLabel = fn (string $s) => match ($s) {
        'manual' => 'Manual',
        'order' => 'Order',
        'lazada_sync' => 'Lazada',
        'shopee_sync' => 'Shopee',
        'opencart_sync' => 'OpenCart',
        'purchase_order' => 'Purchase order',
        default => $s,
    };
@endphp
<x-blotter.page title="Stock history" :header="true" :trail="[['Products', $backUrl], [$name, $edit]]" :stamp="$stamp" :line="$line">
    <x-slot:actions>
        <x-ui.button icon="pencil" :href="$edit">Edit product</x-ui.button>
    </x-slot:actions>

    @if ($history->isEmpty())
        <section class="sheet" aria-label="Stock history">
            <x-ui.empty icon="history" title="No stock movements yet" line="Every change to this product's quantity, from an order, a sync or a manual edit, is recorded here." />
        </section>
    @else
        <x-ui.table caption="Stock history" phone="cards" :rows="false" class="table-stock-history">
            <x-slot:head>
                <tr>
                    <th>When</th>
                    <th>Type</th>
                    <th>Variation</th>
                    <th class="num">Before</th>
                    <th class="num">Change</th>
                    <th class="num">After</th>
                    <th>Order</th>
                    <th>Source</th>
                    <th>Note</th>
                    <th>By</th>
                </tr>
            </x-slot:head>
            @foreach ($history as $h)
                @php $change = (int) $h->quantity_change; @endphp
                <tr>
                    <td data-label="When"><span class="mono">{{ \Carbon\Carbon::parse($h->created_at)->format('Y-m-d H:i') }}</span></td>
                    <td data-label="Type"><x-ui.badge :state="$typeState((string) $h->type)">{{ $typeLabel((string) $h->type) }}</x-ui.badge></td>
                    <td data-label="Variation">
                        @if ($h->product_variation_value_id)
                            {{ $variationValueNames[$h->product_variation_value_id] ?? 'Variation #'.$h->product_variation_value_id }}
                        @else
                            <span class="note">Whole product</span>
                        @endif
                    </td>
                    <td class="num" data-label="Before"><span class="mono">{{ number_format((int) $h->quantity_before) }}</span></td>
                    <td class="num" data-label="Change"><span @class(['mono', 'is-neg' => $change < 0])>{{ $change >= 0 ? '+' : '' }}{{ number_format($change) }}</span></td>
                    <td class="num" data-label="After"><span class="mono">{{ number_format((int) $h->quantity_after) }}</span></td>
                    <td data-label="Order">
                        @if ($h->order_id && $h->order_found)
                            <a class="rowlink mono" href="{{ route('orders.show', $h->order_id) }}">#{{ $h->order_id }}</a>
                        @elseif ($h->order_id)
                            <span class="mono">#{{ $h->order_id }}</span>
                        @else
                            <span class="note">None</span>
                        @endif
                    </td>
                    <td data-label="Source">{{ $sourceLabel((string) $h->source) }}</td>
                    <td class="is-wide stock-note" data-label="Note">{{ $h->note ?? '' }}</td>
                    <td data-label="By">{{ $h->user_name ?? 'System' }}</td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager class="fixed-pager" :paginator="$history" :default="50" />
    @endif
</x-blotter.page>
