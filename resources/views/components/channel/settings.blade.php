{{-- A store's settings in the kit's settings shell, inside the channel's frame: the store's own
     settings sections listed beside the open one, each section a page at its own ?tab= address,
     as the channel menu's Settings entries open them. section: the open section's key; line: one
     line of data under its title. Slots: actions, banners. --}}
@props(['section' => 'connection', 'line' => null, 'title' => null])
@php
    $csIcons = [
        'connection' => 'plug',
        'newlistings' => 'box',
        'orders' => 'receipt',
        'status' => 'layers',
        'explorer' => 'monitor',
        'logs' => 'file',
        'sync' => 'history',
        'automations' => 'activity',
        'guide' => 'info',
    ];
    $csHere = url()->current();
    $csEntry = null;
    foreach ($channelGroups ?? [] as $csGroup) {
        foreach ($csGroup['items'] as $csItem) {
            if ($csItem['children'] === []) {
                continue;
            }
            foreach ($csItem['children'] as $csChild) {
                if (strtok($csChild['url'], '?') === $csHere) {
                    $csEntry = $csItem;
                    break 3;
                }
            }
        }
    }
    $csItems = [];
    $csHeading = null;
    foreach ($csEntry['children'] ?? [] as $csChild) {
        parse_str((string) (parse_url($csChild['url'], PHP_URL_QUERY) ?: ''), $csQuery);
        $csKey = (string) ($csQuery['tab'] ?? '');
        $csOn = $csKey === $section;
        $csItems[] = [
            'key' => 'store-'.$csKey,
            'label' => $csChild['label'],
            'icon' => $csIcons[$csKey] ?? 'settings',
            'url' => $csChild['url'],
            'current' => $csOn,
        ];
        if ($csOn) {
            $csHeading = $csChild['label'];
        }
    }
    $csStore = \App\Support\StoreLabel::of($channelCard->name, $channelStoreLabel ?? null);
    $csListUrl = isset($csEntry['url']) ? $csEntry['url'] : null;
@endphp
<x-channel.page :title="$title ?? ($csHeading ? $csHeading.', '.$csStore : 'Settings, '.$csStore)" :header="false" :styles="['resources/css/pages/settings.css']">
    <x-ui.settings-shell title="Settings" :groups="[['label' => $csStore, 'items' => $csItems]]" :list-url="$csListUrl"
        :landing="! request()->filled('tab')" :heading="$csHeading ?? 'Settings'" :line="$line" class="ch-set">
        @isset($actions)
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endisset
        @if (isset($banners) && trim((string) $banners) !== '')
            <div class="banners set-banners">{{ $banners }}</div>
        @endif
        {{ $slot }}
    </x-ui.settings-shell>
</x-channel.page>
