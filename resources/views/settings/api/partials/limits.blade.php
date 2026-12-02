<x-ui.settings-sheet title="Limits" id="api-limits-title" line="Where the token may be used from, and how often.">
    <x-ui.field for="st-api-ips" label="Allowed IP addresses" help="One per line, addresses or ranges such as 203.0.113.0/24. Empty means anywhere." :error="$errors->first('allowed_ips') ?: null" error-id="st-api-ips-error">
        <textarea id="st-api-ips" name="allowed_ips" class="input api-ips" rows="3" spellcheck="false"
            @error('allowed_ips') aria-invalid="true" aria-describedby="st-api-ips-error" @enderror>{{ old('allowed_ips', $allowedIps) }}</textarea>
    </x-ui.field>
    <x-ui.input type="number" name="calls_per_minute" id="st-api-cap" label="Calls per minute" :value="$callsPerMinute" mono num min="1" max="600"
        help="Empty means no cap. A cap protects the server from software that calls in a loop." />
</x-ui.settings-sheet>
