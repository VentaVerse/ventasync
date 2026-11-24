@if(! isset($nlMissing))
@php
    $ro = ! $nlCanManage;
    $hasKey = fn (string $k) => in_array($k, $nlKeys, true);
    $old = fn (string $name, $value) => old($name, $value);
@endphp
<div class="nl-tab">
    @if($nlOffer)
        <form method="POST" action="{{ $nlApplyUrl }}" class="nl-offer" role="status"
              data-confirm="Change {{ number_format($nlOffer['total']) }} {{ $nlOffer['total'] === 1 ? 'listing' : 'listings' }} to the new values?"
              data-confirm-verb="Apply" data-confirm-tone="primary">
            @csrf
            <p class="nl-offer__text">
                <strong>{{ number_format($nlOffer['total']) }} {{ $nlOffer['total'] === 1 ? 'listing still has' : 'listings still have' }} the old value.</strong>
                Nothing changes on {{ $nlOffer['total'] === 1 ? 'it' : 'them' }} unless you apply it.
            </p>
            <ul class="nl-offer__list">
                @foreach($nlOffer['rows'] as $row)
                    <li>
                        <label class="nl-offer__row">
                            <input type="checkbox" class="cc-check" name="keys[]" value="{{ $row['key'] }}" checked @disabled($ro)>
                            <span class="nl-offer__key">{{ $row['label'] }}</span>
                            <span class="nl-offer__change">{{ $row['old'] }} <span aria-hidden="true">&rarr;</span><span class="x-sr">to</span> {{ $row['new'] }}</span>
                            <span class="nl-offer__count">{{ number_format($row['count']) }} {{ $row['count'] === 1 ? 'listing' : 'listings' }}</span>
                        </label>
                    </li>
                @endforeach
            </ul>
            @error('keys')<div class="fm-error">{{ $message }}</div>@enderror
            @if(! $ro)
                <div class="nl-offer__foot">
                    <x-ui.button type="submit" variant="primary" size="sm">Apply to the {{ number_format($nlOffer['total']) }} {{ $nlOffer['total'] === 1 ? 'listing' : 'listings' }}</x-ui.button>
                </div>
            @endif
        </form>
    @endif

    <form method="POST" action="{{ $nlSaveUrl }}" class="nl-form" id="nl-form-{{ $nlChannel }}">
        @csrf
        <div class="cs-stack">
            <section class="fm-section" aria-labelledby="nl-title-{{ $nlChannel }}">
                <div class="fm-section__head">
                    <h2 class="fm-section__title" id="nl-title-{{ $nlChannel }}">New listings start with</h2>
                </div>
                <p class="nl-lead">A product added to this store copies these values once. Category and brand are always set on the listing.</p>

                <fieldset class="nl-group" @disabled($ro)>
                    <legend class="fm-sub__title">Markup</legend>
                    <div class="fm-fields fm-fields--2">
                        <div class="fm-field">
                            <div class="fm-label-row"><label class="fm-label" for="nl-pct-{{ $nlChannel }}">Percent added</label></div>
                            <input type="number" class="x-input fm-input--num" id="nl-pct-{{ $nlChannel }}" name="markup_percent" min="0" max="1000" step="0.01" inputmode="decimal" value="{{ $old('markup_percent', $nlValues['markup_percent']) }}">
                            @error('markup_percent')<div class="fm-error">{{ $message }}</div>@enderror
                        </div>
                        <div class="fm-field">
                            <div class="fm-label-row"><label class="fm-label" for="nl-fix-{{ $nlChannel }}">Fixed amount added ({{ $nlCurrency }})</label></div>
                            <input type="number" class="x-input fm-input--num" id="nl-fix-{{ $nlChannel }}" name="markup_fixed" min="0" max="1000000" step="0.01" inputmode="decimal" value="{{ $old('markup_fixed', $nlValues['markup_fixed']) }}">
                            @error('markup_fixed')<div class="fm-error">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    @error('markup')<div class="fm-error">{{ $message }}</div>@enderror
                </fieldset>

                @if($hasKey('couriers'))
                    <fieldset class="nl-group" @disabled($ro)>
                        <legend class="fm-sub__title">Couriers</legend>
                        @if($nlCouriers === [])
                            <p class="nl-none">No couriers yet. Run the store setup to read them from the channel.</p>
                        @else
                            @php $picked = array_map('intval', (array) $old('couriers', $nlValues['couriers'])); @endphp
                            <div class="gf-checks">
                                @foreach($nlCouriers as $c)
                                    <label class="gf-check">
                                        <input type="checkbox" class="cc-check" name="couriers[]" value="{{ $c['id'] }}" @checked(in_array((int) $c['id'], $picked, true))>
                                        <span class="gf-check__name">{{ $c['name'] }}</span>
                                        <span class="gf-check__id">{{ $c['id'] }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                        @error('couriers')<div class="fm-error">{{ $message }}</div>@enderror
                    </fieldset>
                @endif

                <fieldset class="nl-group" @disabled($ro)>
                    <legend class="fm-sub__title">Pictures and description</legend>
                    <div class="fm-fields fm-fields--2 nl-picks">
                        @foreach([
                            ['watermark', 'Watermark', $nlWatermarks],
                            ['description_prefix', 'Prefix description', $nlTemplates],
                            ['description_suffix', 'Suffix description', $nlTemplates],
                        ] as [$key, $label, $options])
                            @if($hasKey($key))
                                <div class="fm-field">
                                    <div class="fm-label-row"><label class="fm-label" for="nl-{{ $key }}-{{ $nlChannel }}">{{ $label }}</label></div>
                                    <div class="x-select-wrap">
                                        <select class="x-input" id="nl-{{ $key }}-{{ $nlChannel }}" name="{{ $key }}">
                                            <option value="">None</option>
                                            @foreach($options as $option)
                                                <option value="{{ $option['id'] }}" @selected((int) $old($key, $nlValues[$key]) === $option['id'])>{{ $option['name'] }}</option>
                                            @endforeach
                                        </select>
                                        <x-ui.icon name="chevron-down" size="14" class="x-select-wrap__chevron" />
                                    </div>
                                    @error($key)<div class="fm-error">{{ $message }}</div>@enderror
                                </div>
                            @endif
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="nl-group" @disabled($ro)>
                    <legend class="fm-sub__title">Parcel</legend>
                    <div class="fm-fields nl-parcel">
                        @foreach([
                            ['weight', 'Weight (kg)', '0.01', '99999.999', '0.001'],
                            ['package_length', 'Length (cm)', '0.01', '1000000', '0.01'],
                            ['package_width', 'Width (cm)', '0.01', '1000000', '0.01'],
                            ['package_height', 'Height (cm)', '0.01', '1000000', '0.01'],
                        ] as [$name, $label, $min, $max, $step])
                            <div class="fm-field">
                                <div class="fm-label-row"><label class="fm-label" for="nl-{{ $name }}-{{ $nlChannel }}">{{ $label }}</label></div>
                                <input type="number" class="x-input fm-input--num" id="nl-{{ $name }}-{{ $nlChannel }}" name="{{ $name }}" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" inputmode="decimal" value="{{ $old($name, $nlValues[$name]) }}">
                                @error($name)<div class="fm-error">{{ $message }}</div>@enderror
                            </div>
                        @endforeach
                    </div>
                    @error('parcel')<div class="fm-error">{{ $message }}</div>@enderror
                </fieldset>
                @error('category')<div class="fm-error">{{ $message }}</div>@enderror
                @error('brand')<div class="fm-error">{{ $message }}</div>@enderror
            </section>
        </div>
        @if(! $ro)
            <div class="fm-bar">
                <span class="fm-bar__meta">Saving never changes listings that already exist.</span>
                <div class="fm-bar__actions">
                    <x-ui.button type="submit" variant="primary">Save</x-ui.button>
                </div>
            </div>
        @endif
    </form>
</div>
@endif
