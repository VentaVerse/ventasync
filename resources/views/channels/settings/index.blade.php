@php
    $line = number_format($storeCount) . ' ' . \Illuminate\Support\Str::plural('store', $storeCount) . '.';
@endphp
<x-blotter.page title="Channel settings" :header="true" :line="$line">
    @if ($picked !== null && $sections !== [])
        <x-slot:actions>
            <x-ui.save-actions form="fa-form" />
        </x-slot:actions>
    @endif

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
            <x-ui.empty icon="users" title="Nobody to assign" line="Administrators already see and pack every store, and nobody changes their own access." />
        @else
            <form class="fa-pick" method="GET" action="{{ route('channels.settings') }}" data-dirty-ignore>
                <x-ui.select name="user" label="Person" :value="$picked?->id" placeholder="Pick a person"
                    :options="$people->mapWithKeys(fn ($person) => [$person->id => $person->name . ($person->fulfillment_stores > 0 ? ' · ' . $person->fulfillment_stores . ' ' . \Illuminate\Support\Str::plural('store', $person->fulfillment_stores) : '')])->all()" data-autosubmit />
            </form>
        @endif
    </section>

    @if ($picked !== null)
        @if ($sections === [])
            <section class="sheet" aria-label="Stores">
                <x-ui.empty icon="plug" title="No stores yet" line="A store appears here once it is added under Channels." />
            </section>
        @else
            <x-ui.form id="fa-form" :action="route('channels.settings.update')">
                <input type="hidden" name="user_id" value="{{ $picked->id }}">
                <x-ui.permission-matrix :sections="$sections" name="access" :levels="$levels"
                    title="Stores" id="fa-all" fit />
            </x-ui.form>
        @endif
    @endif
</x-blotter.page>
