{{-- VentaSync's currency card on the order form: the order's currency and its rate to the
     default. Changing either converts every line's price. --}}
<section class="sheet card" aria-labelledby="order-form-currency-title" data-panel="currency">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-currency-title">Currency</h2></div>
    <div class="stack">
        <div class="field">
            <span class="label"><label for="of-currency">Currency</label></span>
            <select class="select" id="of-currency">
                @foreach ($currencies as $cur)
                    <option value="{{ $cur->id }}"
                            data-code="{{ $cur->code }}"
                            data-symbol="{{ $cur->symbol }}"
                            data-rate="{{ $cur->exchange_rate }}"
                            data-is-default="{{ $cur->is_default ? 1 : 0 }}"
                            @selected($currentCode === $cur->code)>{{ $cur->code }}, {{ $cur->name }}</option>
                @endforeach
            </select>
            <input type="hidden" name="currency_code" id="of-currency-code" value="{{ $currentCode }}">
            <input type="hidden" name="currency_id" id="of-currency-id" value="{{ $currentId }}">
            @error('currency_code')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
        </div>
        <x-ui.input name="currency_rate" id="of-rate" label="Exchange rate" type="number" step="0.00000001" min="0.00000001" mono num :value="$currentRate" />
        <p class="note note--under" id="of-rate-hint"></p>
        @if ($isForeign ?? false)
            <p class="note note--under">
                Placed in {{ $order->currency_code }} at {{ rtrim(rtrim(number_format((float) $order->currency_value, 8, '.', ''), '0'), '.') }}.
                A new rate converts every line again and rewrites what is stored, so change it only if the saved rate was wrong.
            </p>
        @endif
    </div>
</section>
