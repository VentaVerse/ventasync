{{-- A settings page still drawn with the earlier styles, in the settings shell. The page names
     its list item in the settings-item section. --}}
<x-settings.shell :active="trim($__env->yieldContent('settings-item'))" :kit="false" :title="trim($__env->yieldContent('title', 'Settings'))">
    @yield('content')
</x-settings.shell>
