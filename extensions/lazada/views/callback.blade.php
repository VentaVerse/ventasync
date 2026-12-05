{{-- The route name lazada.callback is registered with Lazada and has no auth middleware; keep both. --}}
@php
    $stateOk = isset($state_ok) && $state_ok;
    $wasSaved = isset($saved) && $saved;
    $tokenResult = is_array($token_result ?? null) ? $token_result : null;

    [$verdict, $verdictTone, $verdictNote] = match (true) {
        $wasSaved => [
            'Connected',
            'good',
            'Lazada authorized this shop and the tokens are saved. There is nothing else to do here.',
        ],
        !$stateOk => [
            'Refused, the request did not match',
            'bad',
            'The state value Lazada sent back is not the one this application issued. Nothing was saved. Start the authorization again from the Lazada settings screen rather than re-using an old link.',
        ],
        $tokenResult !== null => [
            'Lazada answered, but nothing was saved',
            'bad',
            'The token exchange ran and came back with something this application could not store. The exchange is below, with its keys hidden.',
        ],
        default => [
            'Nothing was exchanged',
            'warn',
            'No code came back, or the Lazada settings are incomplete, so no token exchange was attempted.',
        ],
    };
    $settingsUrl = !empty($store) ? route('ext.lazada.index', ['store' => $store->id]) : route('ext.lazada.dashboard');
@endphp
<x-layouts::admin title="Lazada authorization" :header="true" :styles="\App\Support\AdminShell::appStyles()">
    <x-slot:head>
        <meta name="csrf-token" content="{{ csrf_token() }}">
    </x-slot:head>
    <x-slot:actions>
        <x-ui.button variant="primary" :href="$settingsUrl">Go to Lazada settings</x-ui.button>
    </x-slot:actions>
    <x-slot:banners>
        <x-ui.banner :state="$verdictTone"><strong>{{ $verdict }}.</strong> {{ $verdictNote }}</x-ui.banner>
        @if(!empty($message))
            <x-ui.banner state="info">{{ $message }}</x-ui.banner>
        @endif
        @if(!empty($save_error))
            <x-ui.banner state="bad">
                Lazada's answer could not be saved. {{ $save_error }}
                The details are in the application log. If the database is behind the code, run <code>php artisan migrate --force</code> and authorize again.
            </x-ui.banner>
        @endif
    </x-slot:banners>

    <div class="pform pform--record pform--main-first">
        <div class="pform__main">
            <section class="sheet" aria-labelledby="lz-cb-back">
                <div class="sheet__head"><h2 class="sheet__title" id="lz-cb-back">What came back</h2></div>
                <div class="kvs">
                    <div class="kv"><span class="ink-3">Authorization code</span><span class="mono">{{ $code ?? '' ?: 'None sent' }}</span></div>
                    <div class="kv"><span class="ink-3">State</span><span class="mono">{{ $state ?? '' ?: 'None sent' }}</span></div>
                    <div class="kv"><span class="ink-3">State matched what we issued</span><span>{{ $stateOk ? 'Yes' : 'No' }}</span></div>
                    <div class="kv"><span class="ink-3">Tokens saved</span><span>{{ $wasSaved ? 'Yes' : 'No' }}</span></div>
                </div>
            </section>

            <section class="sheet" aria-labelledby="lz-cb-wrong">
                <div class="sheet__head"><h2 class="sheet__title" id="lz-cb-wrong">If something went wrong</h2></div>
                <details class="ch-fold" @if(!$wasSaved) open @endif>
                    <summary>The token exchange</summary>
                    @if($tokenResult !== null)
                        <pre class="ch-pre">{{ json_encode($tokenResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                    @else
                        <p class="note">No exchange was attempted, so there is nothing to show. That happens when no code came back, when the state did not match, or when the Lazada settings are incomplete.</p>
                    @endif
                </details>
                <details class="ch-fold">
                    <summary>Everything Lazada put in the address</summary>
                    <pre class="ch-pre">{{ json_encode($query ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                </details>
            </section>
        </div>

        <aside class="pform__side">
            <section class="sheet card" aria-labelledby="lz-cb-next">
                <div class="sheet__head"><h2 class="sheet__title" id="lz-cb-next">Next</h2></div>
                <p class="note">
                    @if($wasSaved)
                        Lazada's access token lasts about two days and is refreshed automatically. You only need to come back here if the settings screen says the connection has lapsed.
                    @else
                        Start again from the Lazada settings screen. Authorization links are single use, so re-opening this address will not help.
                    @endif
                </p>
            </section>
        </aside>
    </div>
</x-layouts::admin>
