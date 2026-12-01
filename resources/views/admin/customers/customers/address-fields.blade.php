{{-- The shared address fields, for an app with no address partial of its own: every shared
     column as plain text. A new address starts with the customer's name. --}}
<div class="grid grid--2 cform">
    <x-ui.input name="first_name" label="First name" :value="$address?->first_name ?? $customer->first_name" maxlength="255" autocomplete="off" />
    <x-ui.input name="last_name" label="Last name" :value="$address?->last_name ?? $customer->last_name" maxlength="255" autocomplete="off" />
    <x-ui.input name="company" label="Company" :value="$address?->company" maxlength="255" autocomplete="off" />
    <x-ui.input name="telephone" label="Telephone" type="tel" mono :value="$address?->telephone" maxlength="32" autocomplete="off" />
    <x-ui.input name="address_1" label="Address" :value="$address?->address_1" autocomplete="off" />
    <x-ui.input name="address_2" label="Address 2" :value="$address?->address_2" autocomplete="off" />
    <x-ui.input name="barangay" label="Barangay" :value="$address?->barangay" maxlength="255" autocomplete="off" />
    <x-ui.input name="district" label="District" :value="$address?->district" maxlength="255" autocomplete="off" />
    <x-ui.input name="city" label="City" :value="$address?->city" maxlength="255" autocomplete="off" />
    <x-ui.input name="state" label="Province" :value="$address?->state" maxlength="255" autocomplete="off" />
    <div class="grid grid--3 span-all">
        <x-ui.input name="postcode" label="Postcode" mono :value="$address?->postcode" maxlength="16" autocomplete="off" />
        <x-ui.input name="country" label="Country" :value="$address?->country" maxlength="128" autocomplete="off" />
        <x-ui.input name="country_code" label="Country code" mono :value="$address?->country_code" maxlength="2" autocomplete="off" />
    </div>
</div>
