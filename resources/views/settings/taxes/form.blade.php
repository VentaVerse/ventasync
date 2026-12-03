@php
    $creating = $rate === null;
    $formId = 'tax-rate-form';
    $list = route('taxes.index');
    $title = $creating ? 'New tax rate' : $rate->name;
    $saveLabel = $creating ? 'Add tax rate' : 'Save';
    $rateValue = $creating ? null : rtrim(rtrim(number_format((float) $rate->rate, 4, '.', ''), '0'), '.');
    $isDefault = ! $creating && (bool) $rate->is_default;
@endphp
<x-settings.shell active="taxes" :heading="$title" :trail="[['Taxes', $list]]">
    <x-slot:actions>
        @unless ($creating || $isDefault)
            <x-ui.row-menu :label="'More actions for '.$title" id="tax-rate-more">
                <form method="POST" action="{{ route('taxes.destroy', $rate->id) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete the tax rate '.$title.'?'"
                        data-confirm-text="This cannot be undone."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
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
        :action="$creating ? route('taxes.store') : route('taxes.update', $rate->id)">
        <x-ui.settings-sheet title="Tax rate" id="tax-rate-what-title">
            <x-ui.input name="name" id="iv-rate-name" label="Name" :value="$rate?->name" maxlength="64" required placeholder="VAT" />
            <x-ui.input name="rate" id="iv-rate-rate" label="Rate" :value="$rateValue" mono num inputmode="decimal" required placeholder="12" suffix="%" />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Default" id="tax-rate-default-title" line="The default rate gives invoices their VAT breakdown.">
            @if ($isDefault || $isFirst)
                <div class="set-sheet__pad"><x-ui.badge state="good">Default</x-ui.badge></div>
                @if (! $isDefault)
                    <input type="hidden" name="is_default" value="1">
                @endif
            @else
                <x-ui.switch name="is_default" id="iv-rate-default" label="Make this the default" :checked="false" />
            @endif
            @error('is_default')<div class="set-sheet__pad"><p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p></div>@enderror
        </x-ui.settings-sheet>
    </x-ui.form>
</x-settings.shell>
