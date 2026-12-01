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
    $canManage = auth()->user()?->hasPermission('manage_' . $pane['page']) ?? false;
    $ro = ! $canManage;
    $formId = 'settings-form';
    $landing ??= false;
@endphp
<x-settings.shell :active="$activeTab" :landing="$landing">
    @if ($pane['saves'] && $canManage)
        <x-slot:actions><x-ui.save-actions :form="$formId" /></x-slot:actions>
        <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>
    @endif

    @if ($errors->any() || ($pane['saves'] && $ro))
        <x-slot:banners>
            @if ($errors->any())
                <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved.</strong> Check the fields marked below.</x-ui.banner>
            @endif
            @if ($pane['saves'] && $ro)
                <x-ui.banner state="info">Read only. Saving needs Read/Write on this page.</x-ui.banner>
            @endif
        </x-slot:banners>
    @endif

    @if ($pane['saves'])
        <x-ui.form :id="$formId" :action="route('settings.update')" enctype="multipart/form-data" autocomplete="off">
            @if ($activeTab === 'general')
                @include('settings.partials.tab-general', ['setting' => $setting, 'ro' => $ro])
            @elseif ($activeTab === 'website')
                @include('settings.partials.tab-website', ['setting' => $setting, 'ro' => $ro])
            @else
                @include('settings.partials.tab-mail', ['setting' => $setting, 'ro' => $ro])
            @endif

            @include('settings.partials.carry', ['setting' => $setting, 'activeTab' => $activeTab])
        </x-ui.form>
        @if ($activeTab === 'mail' && ! $ro)
            @include('settings.partials.mail-test')
        @endif
    @else
        @include('settings.partials.tab-scheduled-tasks')
    @endif
</x-settings.shell>
