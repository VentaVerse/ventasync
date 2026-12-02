@php
    $creating = $client === null;
    $formId = 'api-client-form';
    $list = route('api_clients.index');
    $title = $creating ? 'New API application' : $client->name;
    $saveLabel = $creating ? 'Create and issue token' : 'Save';
    $expiresValue = old('expires_at', $creating ? null : $expiresAt?->format('Y-m-d'));
    $noExpiry = (bool) old('no_expiry', $creating || ! $expiresAt ? '1' : null);
    $line = $creating ? null : 'Created '.($client->created_at?->format('Y-m-d') ?? 'on an unknown date').'. Last used '.($client->last_used_at?->format('Y-m-d H:i') ?? 'never').'.';
@endphp
<x-settings.shell active="api_clients" :heading="$title" :line="$line" :trail="[['API applications', $list]]">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$title" id="client-more">
                <x-ui.menu-item icon="eye" data-open="st-token-modal" :data-token-view="route('api_clients.token', $client->id)" :data-token-name="$client->name">View token</x-ui.menu-item>
                <form method="POST" action="{{ route('api_clients.rotate', $client->id) }}">
                    @csrf
                    <x-ui.menu-item icon="key" type="submit"
                        :data-confirm="'Rotate the token for '.$title.'?'"
                        data-confirm-text="The current token stops working the moment the new one is issued."
                        data-confirm-label="Rotate">Rotate token</x-ui.menu-item>
                </form>
                <hr class="menu__sep">
                <form method="POST" action="{{ route('api_clients.destroy', $client->id) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Revoke '.$title.'?'"
                        data-confirm-text="Its token stops working at once. This cannot be undone."
                        data-confirm-label="Revoke">Revoke</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
    </x-slot:savebar>
    @if ($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved.</strong> Check the fields marked below.</x-ui.banner>
        </x-slot:banners>
    @endif

    <x-ui.form :id="$formId" :method="$creating ? 'POST' : 'PUT'"
        :action="$creating ? route('api_clients.store') : route('api_clients.update', $client->id)">
        <x-ui.settings-sheet title="Application" id="api-app-title">
            <x-ui.input name="name" id="st-api-name" label="Name" :value="$client?->name" maxlength="255" required placeholder="Pricing assistant"
                help="Name the software, not the person who set it up. It is what the request log shows." />
        </x-ui.settings-sheet>

        @include('settings.api.partials.scopes', [
            'scopes' => $scopes,
            'current' => $creating ? [] : $current,
            'line' => $creating ? 'The token opens exactly what is granted here and nothing else.' : 'Changes apply to the current token when you save. The token stays the same.',
        ])

        <x-ui.settings-sheet title="Expiry" id="api-expiry-title" class="api-expiry">
            <label class="switch" for="st-api-no-expiry">
                <input type="checkbox" role="switch" id="st-api-no-expiry" name="no_expiry" value="1" data-toggle-disables="st-api-expires" @checked($noExpiry)>
                <span class="switch__track" aria-hidden="true"></span>
                <span class="set-flag"><span>No expiry</span><span class="set-flag__note">The token works until it is rotated or the application is revoked.</span></span>
            </label>
            <x-ui.input type="date" name="expires_at" id="st-api-expires" label="Stop working on" :value="$expiresValue" mono
                help="The token stops working at the end of this day." :disabled="$noExpiry" />
        </x-ui.settings-sheet>

        @include('settings.api.partials.limits', [
            'allowedIps' => $creating ? '' : implode("\n", (array) ($client->allowed_ips ?? [])),
            'callsPerMinute' => $creating ? '' : $client->calls_per_minute,
        ])
    </x-ui.form>

    @unless ($creating)
        @include('settings.api.partials.token-modal')
    @endunless
</x-settings.shell>
