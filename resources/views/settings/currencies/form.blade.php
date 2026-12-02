@php
    $creating = $currency === null;
    $formId = 'currency-form';
    $list = route('currencies.index');
    $isDefault = ! $creating && (bool) $currency->is_default;
    $rate = $creating ? null : rtrim(rtrim(number_format((float) $currency->exchange_rate, 8, '.', ''), '0'), '.');
    $title = $creating ? 'New currency' : $currency->code;
    $saveLabel = $creating ? 'Create currency' : 'Save';
    $line = $creating ? null : $currency->name.'. 1 '.$currency->code.' = '.$rate.' '.$defaultCode.'.';
    $rateLine = $isDefault
        ? 'This is the default currency, so its own rate is always 1.'
        : 'How much '.$defaultCode.' one unit of this currency is worth, up to 8 decimals. Refresh rates on the list overwrites it with the European Central Bank figure.';
@endphp
<x-settings.shell active="currencies" :heading="$title" :line="$line" :trail="[['Currencies', $list]]">
    <x-slot:actions>
        @unless ($creating || $isDefault)
            <x-ui.row-menu :label="'More actions for '.$title" id="currency-more">
                <form method="POST" action="{{ route('currencies.destroy', $currency->id) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$title.'?'"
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
        :action="$creating ? route('currencies.store') : route('currencies.update', $currency->id)">
        <x-ui.settings-sheet title="Currency" id="currency-what-title">
            <x-ui.input name="code" id="st-cur-code" label="Code" :value="$currency?->code" maxlength="3" mono required placeholder="USD" help="Three letters, such as USD." />
            <x-ui.input name="symbol" id="st-cur-symbol" label="Symbol" :value="$currency?->symbol" maxlength="8" required placeholder="$" help="Printed in front of an amount." />
            <x-ui.input name="name" id="st-cur-name" label="Name" :value="$currency?->name" maxlength="64" required placeholder="US Dollar" />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Rate" id="currency-rate-title" :line="$rateLine">
            <x-ui.input name="exchange_rate" id="st-cur-rate" label="Rate" :value="$creating ? '1.00000000' : $currency->exchange_rate" mono num inputmode="decimal" required :suffix="$defaultCode" />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="How it is used" id="currency-use-title"
            :line="$isDefault ? 'Every stored figure is reported in this currency. Make another currency the default to move it.' : 'Off hides it from currency pickers and rate refreshes. Default moves every figure onto this currency.'">
            <x-ui.switch name="status" id="st-cur-status" label="Active" :checked="$creating ? true : (bool) $currency->status" />
            <x-ui.switch name="is_default" id="st-cur-default" label="Default currency" :checked="$isDefault" />
            @if ($isDefault)
                <div class="set-sheet__pad"><p class="note">The default currency cannot be deleted. Make another one the default first.</p></div>
            @endif
        </x-ui.settings-sheet>
    </x-ui.form>
</x-settings.shell>
