@php
    $creating = $orderStatus === null;
    $formId = 'status-form';
    $list = route('order_statuses.index');
    $title = $creating ? 'New order status' : $orderStatus->name;
    $saveLabel = $creating ? 'Create status' : 'Save';
    $line = $creating ? null : 'ID '.$orderStatus->order_status_id.'.';
    $flags = [
        'subtract_stock' => ['Subtract stock', 'Stock comes off the product when an order reaches this status.'],
        'add_revenue' => ['Counts as revenue', 'Orders at this status count in sales totals and reports.'],
    ];
@endphp
<x-settings.shell active="order_statuses" :heading="$title" :line="$line" :trail="[['Order statuses', $list]]">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$title" id="status-more">
                <form method="POST" action="{{ route('order_statuses.destroy', $orderStatus->order_status_id) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$title.'?'"
                        data-confirm-text="A channel that maps a status onto it stops finding a name. This cannot be undone."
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
        :action="$creating ? route('order_statuses.store') : route('order_statuses.update', $orderStatus->order_status_id)">
        <x-ui.settings-sheet title="Status" id="status-name-title">
            <x-ui.input name="name" id="st-os-name" label="Name" :value="$orderStatus?->name" maxlength="32" required placeholder="Ready to ship"
                help="Up to 32 characters. This is what you see on the order." />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="What it does" id="status-flags-title">
            @foreach ($flags as $flag => [$label, $note])
                <label class="switch" for="st-os-{{ $flag }}">
                    <input type="checkbox" role="switch" id="st-os-{{ $flag }}" name="{{ $flag }}" value="1" aria-describedby="st-os-{{ $flag }}-note"
                        @checked(old($flag, $creating ? false : (bool) $orderStatus->{$flag}))>
                    <span class="switch__track" aria-hidden="true"></span>
                    <span class="set-flag"><span>{{ $label }}</span><span class="set-flag__note" id="st-os-{{ $flag }}-note">{{ $note }}</span></span>
                </label>
            @endforeach
        </x-ui.settings-sheet>
    </x-ui.form>
</x-settings.shell>
