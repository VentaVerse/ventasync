@php
    $formId = 'invoices-form';
    $canManage = auth()->user()?->hasPermission('manage_settings/invoice') ?? false;
@endphp
<x-settings.shell active="invoices">
    @if ($canManage)
        <x-slot:actions><x-ui.save-actions :form="$formId" /></x-slot:actions>
        <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>
    @endif
    @if ($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved.</strong> Check the fields marked below.</x-ui.banner>
        </x-slot:banners>
    @endif

    <x-ui.form :id="$formId" :action="route('settings.invoices.update')" method="PUT">
        <x-ui.settings-sheet title="Numbers" line="Each invoice takes the next number in the series.">
            <x-ui.input name="prefix" id="iv-prefix" label="Invoice prefix" :value="$settings->prefix" required maxlength="24" mono placeholder="INV-" :readonly="! $canManage" />
            <div class="set-sheet__row">
                <span>Last number given</span>
                <span class="mono iv-number">{{ $last ? $last->label() : 'None yet. The first will be ' . $next . '.' }}</span>
            </div>
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="PDF" line="What the printed invoice shows.">
            <x-ui.switch name="print_logo" id="iv-print-logo" label="Print the logo on the PDF" :checked="(bool) $settings->print_logo" :disabled="! $canManage" />
        </x-ui.settings-sheet>
    </x-ui.form>
</x-settings.shell>
