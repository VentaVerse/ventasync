{{-- General, Branding, Email and Scheduled tasks: one controller, one save route, a pane each.
     General is also the list's own page ($landing), where it shows beside the list. --}}
@php
    $panes = [
        'general' => ['page' => 'settings/general', 'saves' => true],
        'website' => ['page' => 'settings/branding', 'saves' => true],
        'mail' => ['page' => 'settings/email', 'saves' => true],
        'scheduled_tasks' => ['page' => 'settings/scheduled_task', 'saves' => false],
    ];

    $activeTab = array_key_exists($activeTab, $panes) ? $activeTab : 'general';
    $pane = $panes[$activeTab];
    $formId = 'settings-form';
    $landing ??= false;
@endphp
<x-settings.shell :active="$activeTab" :landing="$landing">
    @if ($pane['saves'])
        <x-slot:actions><x-ui.save-actions :form="$formId" /></x-slot:actions>
    @endif

    @if ($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved.</strong> Check the fields marked below.</x-ui.banner>
        </x-slot:banners>
    @endif

    @if ($pane['saves'])
        <x-ui.form :id="$formId" :action="route('settings.update')" enctype="multipart/form-data" autocomplete="off">
            @if ($activeTab === 'general')
                @include('settings.partials.tab-general', ['setting' => $setting])
            @elseif ($activeTab === 'website')
                @include('settings.partials.tab-website', ['setting' => $setting])
            @else
                @include('settings.partials.tab-mail', ['setting' => $setting])
            @endif

            @include('settings.partials.carry', ['setting' => $setting, 'activeTab' => $activeTab])
        </x-ui.form>
        @if ($activeTab === 'mail')
            @include('settings.partials.mail-test')
        @endif
    @else
        @include('settings.partials.tab-scheduled-tasks')
    @endif
</x-settings.shell>
