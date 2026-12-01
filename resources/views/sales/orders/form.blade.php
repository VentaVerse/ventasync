{{-- The one order form, for a new order ($order null, from create.blade.php) and for an edit (from
     edit.blade.php). Main: Lines with the product lookup, then Totals. Side: Customer, Shipping,
     Billing (Same as shipping), Payment method, Status, then VentaSync's Currency card. A channel
     order's lines are read only; they still post as they are. The page script keeps the line
     inputs and the total; the rows drawn here are what it draws, so the page opens clean. --}}
@php
    use App\Support\Money;

    $order ??= null;
    $creating = $order === null;
    $formId = 'of-form';
    $list = route('orders.index');
    $id = $creating ? null : (int) $order->order_id;
    $title = $creating ? 'New order' : 'Edit order #'.$id;
    $trail = $creating ? [['Orders', $list]] : [['Orders', $list], ['Order #'.$id, route('orders.show', $id)]];
    $saveLabel = $creating ? 'Create order' : 'Save';
    $locked = ! $creating && trim((string) $order->channel) !== '';
    $failed = $errors->any();

    $defaultCode = Money::defaultCode();
    $default = $currencies->firstWhere('is_default', 1);
    if ($creating) {
        $currentCode = old('currency_code', $default->code ?? $defaultCode);
        $currentRate = old('currency_rate', 1);
    } else {
        $currentCode = old('currency_code', $order->currency_code ?: $defaultCode);
        $currentRate = old('currency_rate', $order->currency_value ?: 1);
    }
    $selected = $currencies->firstWhere('code', $currentCode) ?? $currencies->first();
    $selDefault = (bool) ($selected->is_default ?? true);
    $selSymbol = (string) ($selected->symbol ?? Money::defaultSymbol());
    $selCode = (string) ($selected->code ?? $defaultCode);
    $rate = $selDefault ? 1.0 : (((float) $currentRate) ?: (((float) ($selected->exchange_rate ?? 0)) ?: 1.0));
    $rateShown = $selDefault ? '1' : $currentRate;
    $isForeign = ! $creating && strcasecmp((string) $currentCode, $defaultCode) !== 0;

    if ($creating) {
        $oldRate = (float) old('currency_rate', 1);
        if ($oldRate <= 0) {
            $oldRate = 1;
        }
        $lines = collect(old('products', []))->values()->map(fn ($p) => [
            'product_id' => (int) ($p['product_id'] ?? 0),
            'name' => (string) ($p['name'] ?? ''),
            'sku' => (string) ($p['sku'] ?? ''),
            'basePrice' => (float) ($p['price'] ?? 0) * $oldRate,
            'baseCost' => (float) ($p['cost'] ?? 0) * $oldRate,
            'qty' => (int) ($p['quantity'] ?? 1),
            'variation_value_id' => $p['variation_value_id'] ?? null,
            'variation_type_name' => (string) ($p['variation_type_name'] ?? ''),
            'variation_value' => (string) ($p['variation_value'] ?? ''),
        ])->values();
    } else {
        $lines = $products->map(fn ($p) => [
            'product_id' => (int) $p->product_id,
            'name' => (string) $p->name,
            'sku' => (string) $p->sku,
            'basePrice' => (float) $p->price,
            'baseCost' => (float) $p->cost,
            'qty' => (int) $p->quantity,
            'variation_value_id' => $p->variations->first()->product_variation_value_id ?? null,
            'variation_type_name' => (string) ($p->variations->first()->name ?? ''),
            'variation_value' => (string) ($p->variations->first()->value ?? ''),
        ])->values();
    }

    $cents = fn (float $x): float => floor($x * 100 + 0.5) / 100;
    $fixed = fn (float $x): string => number_format($x, 2, '.', '');
    $shown = fn (float $x): string => number_format($x, 2);
    $sum = 0.0;
    $rows = $lines->map(function ($l, $i) use ($cents, $fixed, $shown, $rate, $selSymbol, $selDefault, $selCode, &$sum) {
        $price = $cents($l['basePrice'] / $rate);
        $cost = $cents($l['baseCost'] / $rate);
        $lineAmount = $cents($price * $l['qty']);
        $sum += $price * $l['qty'];
        $vid = $l['variation_value_id'];
        $hasVid = $vid !== null && $vid !== '' && (string) $vid !== '0' && $vid !== 0;

        return [
            'idx' => $i,
            'label' => $l['variation_value'] !== '' ? $l['name'].' - '.$l['variation_value'] : $l['name'],
            'product_id' => $l['product_id'],
            'sku' => $l['sku'],
            'cost' => $fixed($cost),
            'price' => $fixed($price),
            'priceShown' => $shown($price),
            'qty' => $l['qty'],
            'vid' => $hasVid ? $vid : null,
            'vtype' => $l['variation_type_name'],
            'vvalue' => $l['variation_value'],
            'symbol' => $selSymbol,
            'code' => $selCode,
            'current' => null,
            'totalShown' => $selSymbol.$shown($lineAmount),
            'baseShown' => $selDefault ? null : Money::defaultSymbol().$shown($lineAmount * $rate),
        ];
    });
    $sum = $cents($sum);
    $unitCount = $lines->sum('qty');
    $countText = $lines->isEmpty() ? 'Nothing added yet'
        : $lines->count().($lines->count() === 1 ? ' line, ' : ' lines, ').$unitCount.($unitCount === 1 ? ' unit' : ' units');
    $template = ['idx' => '__KEY__', 'label' => '', 'product_id' => '', 'sku' => '', 'cost' => '', 'price' => '', 'priceShown' => '', 'qty' => 1,
        'vid' => null, 'vtype' => '', 'vvalue' => '', 'symbol' => $selSymbol, 'code' => $selCode, 'current' => null, 'totalShown' => '', 'baseShown' => null];

    $keptTotals = $creating ? collect() : $orderTotals->reject(fn ($ot) => in_array($ot->code, ['sub_total', 'total'], true));
@endphp
<x-blotter.page :title="$title" :header="true" :trail="$trail" :legacy-confirm="false" :band="false">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.button icon="eye" :href="route('orders.show', $id)">View order</x-ui.button>
            <x-ui.row-menu :label="'More actions for order #'.$id" id="order-more">
                <form method="POST" action="{{ route('orders.destroy', $id) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete order #'.$id.'?'"
                        data-confirm-text="Its history goes with it, and stock the order took is put back. This cannot be undone."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
    </x-slot:savebar>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <form id="{{ $formId }}" method="POST" action="{{ $creating ? route('orders.store') : route('orders.update', $id) }}"
          data-save-mode="page" data-order-form data-of-root @if ($failed) data-start-dirty @endif @if ($locked) data-locked @endif
          data-search-url="{{ route('orders.search_products') }}"
          data-default-code="{{ $defaultCode }}"
          data-default-symbol="{{ Money::defaultSymbol() }}"
          data-lines="{{ $lines->toJson() }}">
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless
        <div class="pform pform--record pform--main-first pform--order">
            <div class="pform__main">
                <section class="sheet sheet--flush" aria-labelledby="order-form-lines-title" data-panel="lines">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="order-form-lines-title">Lines</h2>
                        <span class="note sheet__tools" id="of-count">{{ $countText }}</span>
                    </div>
                    @if ($locked)
                        <p class="note oform__locked">Lines come from the store, so they are read only here.</p>
                    @endif
                    <p class="note oform__none" id="of-empty" @if ($rows->isNotEmpty()) hidden @endif>No products on this order yet. Search the catalog below to add one.</p>
                    <div class="tscroll">
                        <table class="table otable">
                            <caption class="sr-only">Lines</caption>
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th class="num">Quantity</th>
                                    <th class="num">Price</th>
                                    <th class="num">Current price</th>
                                    <th class="num">Total</th>
                                    <th class="ocell-remove"><span class="sr-only">Remove</span></th>
                                </tr>
                            </thead>
                            <tbody data-lines-body>
                                @foreach ($rows as $row)
                                    @include('sales.orders.form.line-row', ['line' => $row, 'ro' => $locked])
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @unless ($locked)
                        <template data-line-template>@include('sales.orders.form.line-row', ['line' => $template, 'ro' => false])</template>
                        <div class="lookup" data-line-lookup>
                            <label class="label" for="of-search">Add a product</label>
                            <input class="input" type="search" id="of-search" autocomplete="off" placeholder="Name or SKU, two letters or more"
                                   role="combobox" aria-expanded="false" aria-controls="of-results" aria-autocomplete="list">
                            <ul class="lookup__results" id="of-results" role="listbox" aria-label="Products" hidden></ul>
                            <p class="note oform__msg" id="of-pick-msg" role="status" aria-live="polite"></p>
                        </div>
                    @endunless
                </section>

                <section class="sheet" aria-labelledby="order-form-totals-title" data-panel="totals">
                    <div class="sheet__head"><h2 class="sheet__title" id="order-form-totals-title">Totals</h2></div>
                    <dl class="figs figs--list" data-preview>
                        <div data-total="sub_total"><dt>Sub-total</dt><dd class="mono" id="of-subtotal">{{ $selSymbol }}{{ $shown($sum) }}</dd></div>
                        @foreach ($keptTotals as $ot)
                            <div data-total-kept><dt>{{ $ot->title }}</dt><dd class="mono">{{ Money::base((float) $ot->value) }}</dd></div>
                        @endforeach
                        <div data-total="total">
                            <dt>Total</dt>
                            <dd class="mono">
                                <span id="of-total">{{ $selSymbol }}{{ $shown($sum) }}</span>
                                <span class="note mono" id="of-total-base" @if ($selDefault) hidden @endif>{{ $selDefault ? '' : Money::defaultSymbol().$shown($sum * $rate) }}</span>
                            </dd>
                        </div>
                    </dl>
                    @if ($keptTotals->isNotEmpty())
                        <p class="note note--after">The rows above were saved with the order in {{ $defaultCode }}. Saving with lines keeps only the Sub-total and the Total, both from the lines.</p>
                    @endif
                    <input type="hidden" name="total" id="of-total-input" value="{{ $fixed($sum) }}">
                </section>
            </div>

            <aside class="pform__side" aria-label="Order details">
                @include('sales.orders.form.parties')
                @include('sales.orders.form.status')
                @include('sales.orders.partials._currency', [
                    'currencies' => $currencies,
                    'currentCode' => $selCode,
                    'currentRate' => $rateShown,
                    'currentId' => $selected->id ?? 0,
                ])
            </aside>
        </div>
    </form>
</x-blotter.page>
