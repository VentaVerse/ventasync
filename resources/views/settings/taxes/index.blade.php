@php
    $canManage = auth()->user()?->hasPermission('manage_settings/tax') ?? false;
    $formId = 'tax-registration-form';
@endphp
<x-settings.shell active="taxes">
    @if ($canManage)
        <x-slot:actions><x-ui.save-actions :form="$formId" /></x-slot:actions>
        <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>
    @endif
    @if ($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved.</strong> Check the fields marked below.</x-ui.banner>
        </x-slot:banners>
    @endif

    <x-ui.form :id="$formId" :action="route('taxes.registration')" method="PUT">
        <x-ui.settings-sheet title="Registration" line="How this business is registered for tax. Printed on invoices.">
            <x-ui.select name="tax_status" id="iv-tax-status" label="Tax status" :options="['vat' => 'VAT registered', 'non_vat' => 'Non-VAT']" :value="$settings->tax_status" required :disabled="! $canManage" />
            <x-ui.input name="business_style" id="iv-business-style" label="Business style" :value="$settings->business_style" maxlength="255" :readonly="! $canManage" />
            <x-ui.input name="tin" id="iv-tin" label="TIN" :value="$settings->tin" maxlength="11" mono inputmode="numeric" placeholder="123456789" :readonly="! $canManage" />
            <x-ui.input name="branch_code" id="iv-branch" label="Branch code" :value="$settings->branch_code" maxlength="5" mono inputmode="numeric" placeholder="00000" :readonly="! $canManage" />
        </x-ui.settings-sheet>
    </x-ui.form>

    <x-ui.settings-sheet title="Tax rates" line="The default rate gives invoices their VAT breakdown.">
        @if ($canManage)
            <x-slot:tools>
                <x-ui.button size="row" icon="plus" :href="route('taxes.create')">New tax rate</x-ui.button>
            </x-slot:tools>
        @endif
        @if ($rates->isEmpty())
            <div class="set-sheet__pad"><p class="note">No tax rates yet. Invoices show no VAT breakdown until a rate is the default.</p></div>
        @else
            <div class="tscroll">
                <table class="table table--phone-columns">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th class="num">Rate</th>
                            <th>Default</th>
                            <th class="col-menu"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rates as $rate)
                            <tr>
                                <td>
                                    @if ($canManage)
                                        <a href="{{ route('taxes.edit', $rate->id) }}">{{ $rate->name }}</a>
                                    @else
                                        {{ $rate->name }}
                                    @endif
                                </td>
                                <td class="num"><span class="mono">{{ $rate->percent() }}</span></td>
                                <td>@if ($rate->is_default)<x-ui.badge state="good">Default</x-ui.badge>@endif</td>
                                <td class="col-menu">
                                    @if ($canManage)
                                        <x-ui.row-menu :label="'Actions for '.$rate->name">
                                            <x-ui.menu-item icon="pencil" :href="route('taxes.edit', $rate->id)">Edit</x-ui.menu-item>
                                            @unless ($rate->is_default)
                                                <hr class="menu__sep">
                                                <form method="POST" action="{{ route('taxes.destroy', $rate->id) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <x-ui.menu-item type="submit" icon="trash" danger :data-confirm="'Delete the tax rate '.$rate->name.'?'"
                                                        data-confirm-text="This cannot be undone." data-confirm-label="Delete">Delete</x-ui.menu-item>
                                                </form>
                                            @endunless
                                        </x-ui.row-menu>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.settings-sheet>
</x-settings.shell>
