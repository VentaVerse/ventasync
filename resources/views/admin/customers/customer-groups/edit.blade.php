{{-- The customer group page, for adding a group ($group null) or for one group. One page form
     posting to the group doors; Save sits in the header and in the save bar. The line under the
     title says what uses the group. Make default and Delete sit in the header's overflow menu,
     left out for the default group. Without customer-groups.edit the group is shown read only,
     with no save, default or delete control. --}}
@use('App\Support\Customers\Customers')
@use('App\Support\Customers\CustomerGroups')
@use('App\Support\Customers\CustomerGroupUsage')
@php
    $creating = $group === null;
    $formId = 'group-form';
    $list = Customers::url('customer-groups.index');
    $title = $creating ? 'New customer group' : $group->name;
    $saveLabel = $creating ? 'Create customer group' : 'Save';
    $refusal = $errors->first('group') ?: ($errors->first('is_default') ?: null);
    $failed = $refusal === null && $errors->any();
    $line = $creating ? null : ($used === [] ? 'Not used yet.' : 'Used by '.CustomerGroupUsage::serial($used).'.');
    $descriptionError = $errors->first('description') ?: null;
@endphp
<x-dynamic-component :component="config('customers.layout')" :title="$title" :line="$line" :header="true"
    :trail="[['Customer groups', $list]]" :styles="['resources/css/pages/customers.css']">
    @if ($mayEdit)
        <x-slot:actions>
            @if (! $creating && ! $group->is_default)
                <x-ui.row-menu :label="'More actions for '.$group->name" id="group-more">
                    <form method="POST" action="{{ Customers::url('customer-groups.default', $group->getKey()) }}">
                        @csrf
                        <x-ui.menu-item icon="check-circle" type="submit">Make default</x-ui.menu-item>
                    </form>
                    <hr class="menu__sep">
                    <form method="POST" action="{{ Customers::url('customer-groups.destroy', $group->getKey()) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.menu-item icon="trash" type="submit" danger
                            :data-confirm="'Delete '.$group->name.'?'"
                            data-confirm-text="A group that anything still uses cannot be deleted."
                            data-confirm-label="Delete">Delete</x-ui.menu-item>
                    </form>
                </x-ui.row-menu>
            @endif
            <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
        </x-slot:actions>
        <x-slot:savebar>
            <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
        </x-slot:savebar>
    @endif
    @if ($refusal !== null || $failed)
        <x-slot:banners>
            @if ($refusal !== null)
                <x-ui.banner state="bad" data-refusal><strong>{{ $refusal }}</strong></x-ui.banner>
            @else
                <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
            @endif
        </x-slot:banners>
    @endif

    @if ($mayEdit)
        <x-ui.form :id="$formId" mode="page" autocomplete="off" :method="$creating ? 'POST' : 'PATCH'"
            :action="$creating ? Customers::url('customer-groups.store') : Customers::url('customer-groups.update', $group->getKey())">
            <div class="pform pform--record">
                <div class="pform__main">
                    <section class="sheet" aria-labelledby="group-details-title">
                        <div class="sheet__head"><h2 class="sheet__title" id="group-details-title">Details</h2></div>
                        <div class="grid">
                            <x-ui.input name="name" label="Name" :value="$group?->name" :maxlength="CustomerGroups::NAME_MAX" autocomplete="off" required />
                            <x-ui.field for="group-description" label="Description" :error="$descriptionError" error-id="group-description-error">
                                <textarea class="input textarea textarea--short" id="group-description" name="description" rows="3" maxlength="{{ CustomerGroups::DESCRIPTION_MAX }}"
                                    @if ($descriptionError) aria-invalid="true" aria-describedby="group-description-error" @endif>{{ old('description', $group?->description) }}</textarea>
                            </x-ui.field>
                        </div>
                    </section>
                </div>
                <aside class="pform__side" aria-label="Default">
                    <section class="sheet card" aria-labelledby="group-default-title">
                        <div class="sheet__head"><h2 class="sheet__title" id="group-default-title">Default</h2></div>
                        @if ($group?->is_default)
                            <x-ui.badge state="info" data-default>Default</x-ui.badge>
                            <p class="note note--after">A customer with no group buys as this group. Make another group the default to change this.</p>
                        @else
                            <x-ui.switch name="is_default" label="Default group" :checked="false" />
                            <p class="note note--after">A customer with no group buys as the default group. There is always exactly one.</p>
                        @endif
                    </section>
                </aside>
            </div>
        </x-ui.form>
    @else
        <div class="pform pform--record">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="group-details-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="group-details-title">Details</h2></div>
                    <div class="kvs">
                        <div class="kv"><span>Name</span><span>{{ $group->name }}</span></div>
                        <div class="kv"><span>Description</span>@if (filled($group->description))<span>{{ $group->description }}</span>@else<span class="ink-3">None</span>@endif</div>
                    </div>
                </section>
            </div>
            <aside class="pform__side" aria-label="Default">
                <section class="sheet card" aria-labelledby="group-default-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="group-default-title">Default</h2></div>
                    <x-ui.badge :state="$group->is_default ? 'info' : 'neutral'">{{ $group->is_default ? 'Default' : 'Not the default' }}</x-ui.badge>
                </section>
            </aside>
        </div>
    @endif
</x-dynamic-component>
