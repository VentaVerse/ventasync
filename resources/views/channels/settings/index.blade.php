@php
    $peopleCount = count($people);
    $line = number_format($peopleCount) . ' ' . \Illuminate\Support\Str::plural('person', $peopleCount) . ', '
        . number_format($storeCount) . ' ' . \Illuminate\Support\Str::plural('store', $storeCount) . '.';
    $names = array_column($people, 'name', 'id');
    $lanes = ['orders' => 'View orders', 'pack' => 'View and pack'];
    $gaps = 0;
    foreach ($channels as $channel) {
        foreach ($channel['stores'] as $store) {
            $gaps += ($store['pack'] === [] && ! $store['mine']) ? 1 : 0;
        }
    }
@endphp
<x-blotter.page title="Channel settings" :header="true" :line="$line">
    <x-slot:actions>
        <x-ui.save-actions form="cs-form" />
    </x-slot:actions>

    @if ($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad"><strong>Nothing was saved.</strong> {{ $errors->first() }}</x-ui.banner>
        </x-slot:banners>
    @endif

    <x-ui.form id="cs-form" :action="route('channels.settings.update')" class="cs-stack" data-fulfillment-access>
        <x-ui.settings-sheet title="Packing check" id="cs-packing-title">
            <input type="hidden" name="packing_check" value="0">
            <label class="switch" for="cs-packing-check">
                <input type="checkbox" role="switch" id="cs-packing-check" name="packing_check" value="1" @checked((bool) old('packing_check', $packingCheck))>
                <span class="switch__track" aria-hidden="true"></span>
                <span>Count every item before booking</span>
            </label>
        </x-ui.settings-sheet>

        <div class="cs-part">
            <div class="cs-part__head">
                <h2 class="cs-part__title">Fulfillment access</h2>
                @if ($storeCount > 0)
                    <div class="seg cs-filter" role="radiogroup" aria-label="Show">
                        <button type="button" class="seg__opt" role="radio" aria-checked="true" tabindex="0" data-cs-filter="all">All stores <span class="seg__count">{{ number_format($storeCount) }}</span></button>
                        <button type="button" class="seg__opt" role="radio" aria-checked="false" tabindex="-1" data-cs-filter="gap">Nobody packs <span @class(['seg__count', 'seg__count--warn', 'is-zero' => $gaps === 0]) data-cs-gap-count>{{ number_format($gaps) }}</span></button>
                    </div>
                @endif
            </div>

            @if ($channels === [])
                <section class="sheet" aria-label="Stores">
                    <x-ui.empty icon="plug" title="No stores yet" />
                </section>
            @endif

            @foreach ($channels as $channel)
                @php $count = count($channel['stores']); @endphp
                <section class="set-sheet cs-channel" aria-labelledby="cs-ch-{{ $channel['id'] }}" data-cs-channel="{{ $channel['label'] }}">
                    <div class="set-sheet__head">
                        <div class="set-sheet__about">
                            <h2 class="set-sheet__title" id="cs-ch-{{ $channel['id'] }}">{{ $channel['label'] }} <span class="cs-tally mono">{{ number_format($count) }} {{ \Illuminate\Support\Str::plural('store', $count) }}</span></h2>
                        </div>
                    </div>
                    <div class="set-sheet__body cs-stores">
                        <div class="cs-store cs-store--head" aria-hidden="true"><span>Store</span><span>View orders</span><span>View and pack</span></div>
                        @foreach ($channel['stores'] as $store)
                            @php
                                $where = $channel['label'] . ': ' . $store['name'];
                                $gap = $store['pack'] === [] && ! $store['mine'];
                            @endphp
                            <div @class(['cs-store', 'is-gap' => $gap]) data-cs-store="{{ $store['key'] }}" @if ($store['mine']) data-cs-mine @endif>
                                <div class="cs-store__name">
                                    <span class="cs-store__title">{{ $store['name'] }}</span>
                                    <x-ui.badge state="warn" class="cs-gap" data-cs-gap :hidden="! $gap">Nobody packs</x-ui.badge>
                                </div>
                                @foreach ($lanes as $lane => $laneLabel)
                                    <div class="cs-lane" data-cs-lane="{{ $lane }}">
                                        <input type="hidden" name="access[{{ $store['key'] }}][{{ $lane }}]" value="{{ implode(',', $store[$lane]) }}" data-cs-ids>
                                        <span class="cs-lane__label">{{ $laneLabel }}</span>
                                        <div class="cs-lane__chips">
                                            @foreach ($store[$lane] as $id)
                                                <x-ui.chip :label="$names[$id]" :remove="'Remove ' . $names[$id] . ' from ' . $laneLabel . ', ' . $where" :strong="$lane === 'pack'" data-person="{{ $id }}" />
                                            @endforeach
                                            <span class="cs-none" data-cs-empty @if ($store[$lane] !== []) hidden @endif>{{ $lane === 'orders' ? 'Nobody' : ($store['mine'] ? 'Administrators and you' : 'Administrators only') }}</span>
                                            <button type="button" class="btn btn--ghost btn--row btn--icon cs-add" aria-label="Add a person to {{ $laneLabel }}, {{ $where }}"
                                                aria-haspopup="true" aria-expanded="false" aria-controls="cs-people-menu" data-menu data-cs-add><x-ui.icon name="plus" /></button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    </x-ui.form>

    <x-ui.search-menu id="cs-people-menu" search="Find a person" empty="Everyone is added" />
    <template id="cs-chip-pack"><x-ui.chip label="" remove="" strong /></template>
    <template id="cs-chip-orders"><x-ui.chip label="" remove="" /></template>
    <script type="application/json" id="cs-people">@json($people)</script>
</x-blotter.page>
