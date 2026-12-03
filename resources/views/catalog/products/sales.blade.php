{{-- A product's sales history in the kit's list shape: the totals of the lines shown as figure
     tiles, then each order line with its cost, profit, margin and markup, and the pager. --}}
@php
    $back = (string) request('back', '');
    $backUrl = $back !== '' && str_starts_with($back, url('/').'/') ? $back : route('products.index');
    $tone = fn ($pct) => $pct >= 20 ? null : ($pct >= 10 ? 'ps-warn' : 'ps-neg');
    $stamp = $product->sku
        ? new \Illuminate\Support\HtmlString('<span>SKU <span class="mono">'.e($product->sku).'</span></span>')
        : null;
@endphp
<x-blotter.page :title="'Sales history: '.$product->name" :header="true" :stamp="$stamp"
    :trail="[['Products', $backUrl]]" :legacy-confirm="false" :band="false">
    <x-slot:actions>
        <x-ui.button icon="pencil" :href="route('products.edit', $product->product_id)">Edit product</x-ui.button>
    </x-slot:actions>

    @if ($sales->isEmpty())
        <section class="sheet" aria-label="Sales history">
            <x-ui.empty icon="chart" title="No sales yet" line="Once this product sells, every order line shows up here with its cost and margin." />
        </section>
    @else
        @php
            $totalQty = 0; $totalSales = 0; $totalCost = 0; $totalProfit = 0;
            foreach ($sales as $s) {
                $totalQty += (int) $s->quantity;
                $totalSales += (float) $s->total;
                $totalCost += $s->line_cost;
                $totalProfit += $s->profit;
            }
            $margin = $totalSales > 0 ? round(($totalProfit / $totalSales) * 100, 1) : 0;
        @endphp
        <section class="figs-row ps-figs" aria-label="Totals">
            <div class="fig fig--1">
                <span class="fig__top"><span class="fig__label">Units sold</span><span class="fig__icon"><x-ui.icon name="box" /></span></span>
                <span class="fig__value mono">{{ number_format($totalQty) }}</span>
            </div>
            <div class="fig fig--2">
                <span class="fig__top"><span class="fig__label">Revenue</span><span class="fig__icon"><x-ui.icon name="trend" /></span></span>
                <span class="fig__value mono"><x-money :php="(float) $totalSales" /></span>
            </div>
            <div class="fig fig--3">
                <span class="fig__top"><span class="fig__label">Cost</span><span class="fig__icon"><x-ui.icon name="receipt" /></span></span>
                <span class="fig__value mono"><x-money :php="(float) $totalCost" /></span>
            </div>
            <div class="fig fig--4">
                <span class="fig__top"><span class="fig__label">Profit</span><span class="fig__icon"><x-ui.icon name="wallet" /></span></span>
                <span class="fig__value mono"><x-money :php="(float) $totalProfit" /></span>
            </div>
            <div class="fig fig--5">
                <span class="fig__top"><span class="fig__label">Margin</span><span class="fig__icon"><x-ui.icon name="chart" /></span></span>
                <span class="fig__value mono">{{ $margin }}%</span>
            </div>
        </section>

        <x-ui.table caption="Sales history" phone="cards" class="table-ps">
            <x-slot:head>
                <tr>
                    <th>Order</th>
                    <th>Created</th>
                    <th>Channel</th>
                    <th>Product</th>
                    <th class="num">Quantity</th>
                    <th class="num">Sales</th>
                    <th class="num">Cost</th>
                    <th class="num">Profit</th>
                    <th class="num">Margin</th>
                    <th class="num">Markup</th>
                </tr>
            </x-slot:head>
            @foreach ($sales as $s)
                @php
                    $src = trim((string) ($s->channel ?? ''));
                    $chanKey = $src === '' ? '' : strtok($src, ':');
                    $chanOpt = $src === '' ? null : (($sourceLabelsMap ?? [])[$src] ?? null);
                    $chanLabel = $src === '' ? 'Manual' : ($chanOpt['label'] ?? ucfirst($chanKey));
                    $costed = $s->line_cost > 0;
                @endphp
                <tr>
                    <td data-label="Order"><a class="rowlink mono" href="{{ route('orders.show', $s->order_id) }}">{{ $s->order_id }}</a></td>
                    <td data-label="Created"><span class="mono">{{ \Carbon\Carbon::parse($s->date_added)->format('Y-m-d') }}</span></td>
                    <td data-label="Channel"><x-ui.badge>{{ $chanLabel }}</x-ui.badge></td>
                    <td data-label="Product">
                        {{ $s->name }}
                        @if (count($s->variations))
                            <span class="rowsub">@foreach ($s->variations as $variation){{ $loop->first ? '' : ', ' }}{{ $variation->name }}: {{ $variation->value }}@endforeach</span>
                        @endif
                    </td>
                    <td class="num" data-label="Quantity"><span class="mono">{{ $s->quantity }}</span></td>
                    <td class="num" data-label="Sales"><span class="mono"><x-money :php="(float) $s->total" /></span></td>
                    <td class="num" data-label="Cost"><span class="mono">{{ $costed ? number_format($s->line_cost, 2) : '-' }}</span></td>
                    <td class="num" data-label="Profit"><span @class(['mono', 'ps-neg' => $costed && $s->profit < 0])>{{ $costed ? number_format($s->profit, 2) : '-' }}</span></td>
                    <td class="num" data-label="Margin"><span class="mono {{ $costed ? $tone($s->margin) : '' }}">{{ $costed ? $s->margin.'%' : '-' }}</span></td>
                    <td class="num" data-label="Markup"><span class="mono {{ $costed ? $tone($s->markup) : '' }}">{{ $costed ? $s->markup.'%' : '-' }}</span></td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager class="fixed-pager" :paginator="$sales" :default="50" :choices="[]" />
    @endif
</x-blotter.page>
