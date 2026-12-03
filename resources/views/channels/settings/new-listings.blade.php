@if(! isset($nlMissing))
@php
    $ro = ! $nlCanManage;
    $hasKey = fn (string $k) => in_array($k, $nlKeys, true);
    $old = fn (string $name, $value) => old($name, $value);
    $nlFormId = 'nl-form-' . $nlChannel;
    $nlOptions = fn (array $rows) => collect($rows)->mapWithKeys(fn ($o) => [(string) $o['id'] => $o['name']])->all();
@endphp
<div class="ch-nl">
    @if($nlOffer)
        <form method="POST" action="{{ $nlApplyUrl }}" class="sheet ch-nl__offer" id="nl-offer-{{ $nlChannel }}" novalidate>
            @csrf
            <p class="ch-nl__lead">
                <strong>{{ number_format($nlOffer['total']) }} {{ $nlOffer['total'] === 1 ? 'listing still has' : 'listings still have' }} the old value.</strong>
                Nothing changes on {{ $nlOffer['total'] === 1 ? 'it' : 'them' }} unless you apply it.
            </p>
            <ul class="ch-nl__rows">
                @foreach($nlOffer['rows'] as $row)
                    <li>
                        <label class="checkline ch-nl__row">
                            <input type="checkbox" class="check" name="keys[]" value="{{ $row['key'] }}" checked @disabled($ro)>
                            <span class="ch-nl__key">{{ $row['label'] }}</span>
                            <span class="ch-nl__change">{{ $row['old'] }} <span aria-hidden="true">&rarr;</span><span class="sr-only">to</span> {{ $row['new'] }}</span>
                            <span class="ch-nl__count mono">{{ number_format($row['count']) }} {{ $row['count'] === 1 ? 'listing' : 'listings' }}</span>
                        </label>
                    </li>
                @endforeach
            </ul>
            @error('keys')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
            @if(! $ro)
                <div class="form-acts">
                    <x-ui.button type="submit" variant="secondary"
                        :data-confirm="'Change '.number_format($nlOffer['total']).' '.($nlOffer['total'] === 1 ? 'listing' : 'listings').' to the new values?'"
                        data-confirm-label="Apply">Apply to the {{ number_format($nlOffer['total']) }} {{ $nlOffer['total'] === 1 ? 'listing' : 'listings' }}</x-ui.button>
                </div>
            @endif
        </form>
    @endif

    <form method="POST" action="{{ $nlSaveUrl }}" id="{{ $nlFormId }}" novalidate
          @unless($ro) data-save-mode="page" @endunless @if($errors->any()) data-start-dirty @endif>
        @csrf
        <fieldset class="pform-lock" @disabled($ro)>
            <legend class="sr-only">New listings start with</legend>

            <x-ui.settings-sheet title="Markup" id="nl-markup-{{ $nlChannel }}">
                <x-ui.input name="markup_percent" id="nl-pct-{{ $nlChannel }}" label="Percent added" type="number" min="0" max="1000" step="0.01" inputmode="decimal" mono num
                    :value="$nlValues['markup_percent']" />
                <x-ui.input name="markup_fixed" id="nl-fix-{{ $nlChannel }}" :label="'Fixed amount added ('.$nlCurrency.')'" type="number" min="0" max="1000000" step="0.01" inputmode="decimal" mono num
                    :value="$nlValues['markup_fixed']" />
                @error('markup')<div class="set-sheet__pad"><p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p></div>@enderror
            </x-ui.settings-sheet>

            @if($hasKey('couriers'))
                <x-ui.settings-sheet title="Couriers" id="nl-couriers-{{ $nlChannel }}">
                    <div class="set-sheet__pad">
                        @if($nlCouriers === [])
                            <p class="note">No couriers yet. Run the store setup to read them from the channel.</p>
                        @else
                            @php $picked = array_map('intval', (array) $old('couriers', $nlValues['couriers'])); @endphp
                            <div class="ch-nl__checks">
                                @foreach($nlCouriers as $c)
                                    <label class="checkline">
                                        <input type="checkbox" class="check" name="couriers[]" value="{{ $c['id'] }}" @checked(in_array((int) $c['id'], $picked, true))>
                                        <span>{{ $c['name'] }} <span class="mono ink-3">{{ $c['id'] }}</span></span>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                        @error('couriers')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                    </div>
                </x-ui.settings-sheet>
            @endif

            @if($hasKey('watermark') || $hasKey('description_prefix') || $hasKey('description_suffix'))
                <x-ui.settings-sheet title="Pictures and description" id="nl-pictures-{{ $nlChannel }}">
                    @foreach([
                        ['watermark', 'Watermark', $nlWatermarks],
                        ['description_prefix', 'Description prefix', $nlTemplates],
                        ['description_suffix', 'Description suffix', $nlTemplates],
                    ] as [$key, $label, $options])
                        @if($hasKey($key))
                            <x-ui.select :name="$key" :id="'nl-'.$key.'-'.$nlChannel" :label="$label" placeholder="None"
                                :options="$nlOptions($options)" :value="(string) ($nlValues[$key] ?? '')" />
                        @endif
                    @endforeach
                </x-ui.settings-sheet>
            @endif

            <x-ui.settings-sheet title="Parcel" id="nl-parcel-{{ $nlChannel }}">
                @foreach([
                    ['weight', 'Weight (kg)', '0.01', '99999.999', '0.001'],
                    ['package_length', 'Length (cm)', '0.01', '1000000', '0.01'],
                    ['package_width', 'Width (cm)', '0.01', '1000000', '0.01'],
                    ['package_height', 'Height (cm)', '0.01', '1000000', '0.01'],
                ] as [$name, $label, $min, $max, $step])
                    <x-ui.input :name="$name" :id="'nl-'.$name.'-'.$nlChannel" :label="$label" type="number" :min="$min" :max="$max" :step="$step" inputmode="decimal" mono num
                        :value="$nlValues[$name]" />
                @endforeach
                @error('parcel')<div class="set-sheet__pad"><p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p></div>@enderror
            </x-ui.settings-sheet>

            @if($errors->has('category') || $errors->has('brand'))
                <x-ui.banner state="bad">{{ $errors->first('category') ?: $errors->first('brand') }}</x-ui.banner>
            @endif
        </fieldset>
    </form>
</div>
@endif
