@php
    $formId = 'fulfillment-form';
    $canManage = auth()->user()?->hasPermission('manage_settings/fulfillment') ?? false;
    $on = (bool) old('packing_check', $setting->packing_check);
@endphp
<x-settings.shell active="fulfillment">
    @if ($canManage)
        <x-slot:actions><x-ui.save-actions :form="$formId" /></x-slot:actions>
        <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>
    @endif

    <x-ui.form :id="$formId" :action="route('settings.fulfillment.update')" method="PUT">
        <x-ui.settings-sheet title="Packing check" line="The packer counts each item before the order can be booked.">
            <label class="switch" for="st-packing-check">
                <input type="checkbox" role="switch" id="st-packing-check" name="packing_check" value="1" @checked($on) @disabled(! $canManage)>
                <span class="switch__track" aria-hidden="true"></span>
                <span>Count every item before booking</span>
            </label>
            @error('packing_check')<div class="set-sheet__pad"><p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p></div>@enderror
        </x-ui.settings-sheet>
    </x-ui.form>
</x-settings.shell>
