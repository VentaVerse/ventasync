@php
    $rows = $variationRows ?? [];
    $extras = $variationExtras ?? [];
    $stateKnown = collect($rows)->contains(fn ($r) => $r['onStore'] !== null) || $extras !== [];
@endphp
@if($rows !== [] || $extras !== [])
    <section class="sheet sheet--flush" id="lv-variations" aria-labelledby="lv-variations-title">
        <div class="sheet__head">
            <h2 class="sheet__title" id="lv-variations-title">{{ $title }}</h2>
        </div>
        <input type="hidden" name="variations_listed" value="1">
        <div class="tscroll tscroll--edge" tabindex="0" role="region" aria-label="{{ $title }}">
            <table class="table table--pin-first chp-vars">
                <caption class="sr-only">{{ $title }}</caption>
                <thead>
                    <tr>
                        <th>Variation</th>
                        <th>SKU</th>
                        @if($stateKnown)
                            <th>On {{ $storeName }}</th>
                        @endif
                        <th class="num">Master Catalog price</th>
                        <th class="num">Price on {{ $storeName }}</th>
                        <th>Sell here</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $i => $r)
                        <tr>
                            <td>{{ $r['name'] }}</td>
                            <td><span class="mono">{{ $r['sku'] !== '' ? $r['sku'] : 'none' }}</span></td>
                            @if($stateKnown)
                                <td>
                                    @if($r['onStore'] === true)
                                        <x-ui.badge state="good">Listed</x-ui.badge>
                                    @elseif($r['onStore'] === false)
                                        <x-ui.badge state="neutral">Not listed</x-ui.badge>
                                    @endif
                                </td>
                            @endif
                            <td class="num"><span class="mono">{{ $r['catalogPrice'] !== null ? \App\Support\Money::base($r['catalogPrice']) : '' }}</span></td>
                            <td class="num">
                                @if($r['sku'] !== '')
                                    <input type="hidden" name="variation_prices[{{ $i }}][sku]" value="{{ $r['sku'] }}">
                                    <input class="input input--row mono num lv-price" type="number" step="0.01" min="0"
                                           name="variation_prices[{{ $i }}][price]"
                                           value="{{ old('variation_prices.' . $i . '.price', $r['price'] !== null ? number_format($r['price'], 2, '.', '') : '') }}"
                                           placeholder="{{ $r['catalogPrice'] !== null ? number_format($r['catalogPrice'], 2, '.', '') : '' }}"
                                           aria-label="Price of {{ $r['name'] }} on {{ $storeName }}"
                                           @disabled(! ($canManage ?? false))>
                                @endif
                            </td>
                            <td>
                                @if($r['sku'] !== '')
                                    <label class="switch" for="lv-sell-{{ $i }}">
                                        <input type="checkbox" role="switch" id="lv-sell-{{ $i }}"
                                               name="variations_on[]" value="{{ $r['sku'] }}"
                                               @checked($r['on']) @disabled(! ($canManage ?? false))>
                                        <span class="switch__track" aria-hidden="true"></span>
                                        <span class="sr-only">Sell {{ $r['name'] }} on {{ $storeName }}</span>
                                    </label>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    @foreach($extras as $sku)
                        <tr>
                            <td>Not in your Master Catalog</td>
                            <td><span class="mono">{{ $sku }}</span></td>
                            <td><x-ui.badge state="warn">Listed</x-ui.badge></td>
                            <td></td>
                            <td></td>
                            <td></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
