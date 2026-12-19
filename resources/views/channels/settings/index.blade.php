@php
    $line = number_format($storeCount) . ' ' . \Illuminate\Support\Str::plural('store', $storeCount) . '.';
@endphp
<x-blotter.page title="Channel settings" :header="true" :line="$line">
    <x-slot:actions>
        <x-ui.save-actions form="fa-form" />
    </x-slot:actions>

    @if ($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad"><strong>Nothing was saved.</strong> {{ $errors->first() }}</x-ui.banner>
        </x-slot:banners>
    @endif

    <section class="sheet" aria-labelledby="fa-person-title">
        <div class="sheet__head">
            <h2 class="sheet__title" id="fa-person-title">Fulfillment access</h2>
        </div>
        @if ($people->isEmpty())
            <x-ui.empty icon="users" title="Nobody to assign" />
        @else
            <form class="fa-pick" method="GET" action="{{ route('channels.settings') }}" data-dirty-ignore>
                <x-ui.select name="user" label="Person" :value="$picked?->id" placeholder="Pick a person"
                    :options="$people->mapWithKeys(fn ($person) => [$person->id => $person->name . ($person->fulfillment_stores > 0 ? ' · ' . $person->fulfillment_stores . ' ' . \Illuminate\Support\Str::plural('store', $person->fulfillment_stores) : '')])->all()" data-autosubmit />
            </form>
        @endif
    </section>

    @if ($picked !== null && $sections === [])
        <section class="sheet" aria-label="Stores">
            <x-ui.empty icon="plug" title="No stores yet" />
        </section>
    @endif

    <x-ui.form id="fa-form" :action="route('channels.settings.update')">
        @if ($picked !== null && $sections !== [])
            <input type="hidden" name="user_id" value="{{ $picked->id }}">
            <x-ui.permission-matrix :sections="$sections" name="access" :levels="$levels"
                title="Stores" id="fa-all" fit />
        @endif

        <x-ui.settings-sheet title="Packing check">
            <input type="hidden" name="packing_check" value="0">
            <label class="switch" for="cs-packing-check">
                <input type="checkbox" role="switch" id="cs-packing-check" name="packing_check" value="1" @checked((bool) old('packing_check', $packingCheck))>
                <span class="switch__track" aria-hidden="true"></span>
                <span>Count every item before booking</span>
            </label>
        </x-ui.settings-sheet>
    </x-ui.form>
</x-blotter.page>
