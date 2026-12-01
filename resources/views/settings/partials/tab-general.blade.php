@php
    $activityCap = ($cap = \App\Plans\Plan::limit('activity_days')) === null ? 3650 : max(1, $cap);
    $retention = min((int) old('activity_log_retention_days', $setting->activity_log_retention_days ?? 90), $activityCap);
    $timezones = array_combine(timezone_identifiers_list(), timezone_identifiers_list());
@endphp
<x-ui.settings-sheet title="Company" line="Shown in the sidebar, on the sign-in screen and as the sender name on mail.">
    <x-ui.input name="company_name" id="st-company-name" label="Company name" :value="$setting->company_name" required maxlength="255" :readonly="$ro" />
    <x-ui.input name="company_email" id="st-company-email" type="email" label="Email" :value="$setting->company_email" maxlength="255" :readonly="$ro"
        help="Where customers should reply. Not the address mail is sent from." />
    <x-ui.input name="telephone" id="st-telephone" type="tel" label="Telephone" :value="$setting->telephone" maxlength="32" :readonly="$ro" />
</x-ui.settings-sheet>

<x-ui.settings-sheet title="Address" line="Printed on invoices and documents.">
    <x-ui.input name="address_line1" id="st-addr1" label="Address line 1" :value="$setting->address_line1" maxlength="255" :readonly="$ro" />
    <x-ui.input name="address_line2" id="st-addr2" label="Address line 2" :value="$setting->address_line2" maxlength="255" :readonly="$ro" />
    <x-ui.input name="city" id="st-city" label="City" :value="$setting->city" maxlength="128" :readonly="$ro" />
    <x-ui.input name="state" id="st-state" label="State or province" :value="$setting->state" maxlength="128" :readonly="$ro" />
    <x-ui.input name="postal_code" id="st-postal" label="Postal code" :value="$setting->postal_code" maxlength="20" mono :readonly="$ro" />
    <x-ui.input name="country" id="st-country" label="Country" :value="$setting->country" maxlength="128" :readonly="$ro" />
</x-ui.settings-sheet>

<x-ui.settings-sheet title="Time zone" line="Every date and time in VentaSync is shown in it.">
    <x-ui.select name="timezone" id="st-timezone" label="Time zone" :options="$timezones" :value="$setting->timezone ?? 'Asia/Manila'" required :disabled="$ro" />
</x-ui.settings-sheet>

<x-ui.settings-sheet title="Activity history" line="Older entries are deleted each night.">
    <x-ui.input name="activity_log_retention_days" id="st-retention" type="number" label="Keep activity for" :value="$retention" required num mono suffix="days"
        :min="min(7, $activityCap)" :max="$activityCap" :readonly="$ro" />
</x-ui.settings-sheet>
