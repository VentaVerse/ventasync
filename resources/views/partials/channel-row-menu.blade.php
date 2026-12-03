@php
    $m = $menu;
    $storeWord = (string) ($m['store'] ?? 'the store');
    $menuId = 'row-menu-' . \Illuminate\Support\Str::random(8);
    $hasTail = ! empty($m['check']) || ! empty($m['link']) || ! empty($m['unlink']) || ! empty($m['delete']);
@endphp
<x-ui.row-menu :label="$m['label'] ?? 'Actions'" :id="$menuId">
    @if(! empty($m['edit']))
        <x-ui.menu-item icon="pencil" :href="$m['edit']">Edit listing</x-ui.menu-item>
    @endif
    @if(! empty($m['catalog']))
        <x-ui.menu-item icon="box" :href="$m['catalog']">Edit in Master Catalog</x-ui.menu-item>
    @endif

    @if(! empty($m['push']))
        @include('partials.channel-row-action', ['a' => $m['push'], 'label' => $m['push']['label'] ?? 'Push to ' . $storeWord, 'icon' => 'upload'])
    @endif
    @if(! empty($m['update']))
        @include('partials.channel-row-action', ['a' => $m['update'], 'label' => $m['update']['label'] ?? 'Update on ' . $storeWord, 'icon' => 'upload'])
    @endif
    @if(! empty($m['stock']))
        @include('partials.channel-row-action', ['a' => $m['stock'], 'label' => $m['stock']['label'] ?? 'Sync stock', 'icon' => 'layers'])
    @endif
    @if(! empty($m['price']))
        @include('partials.channel-row-action', ['a' => $m['price'], 'label' => $m['price']['label'] ?? 'Sync price', 'icon' => 'coins'])
    @endif
    @if(! empty($m['switch']))
        @include('partials.channel-row-action', ['a' => $m['switch'], 'label' => $m['switch']['label'], 'icon' => 'eye'])
    @endif

    @if($hasTail)
        <hr class="menu__sep">
    @endif
    @if(! empty($m['check']))
        @include('partials.channel-row-action', ['a' => $m['check'], 'label' => $m['check']['label'] ?? 'Check against ' . $storeWord, 'icon' => 'check-circle'])
    @endif
    @if(! empty($m['link']))
        @include('partials.channel-row-action', ['a' => $m['link'], 'label' => $m['link']['label'] ?? 'Link ID', 'icon' => 'link'])
    @endif
    @if(! empty($m['unlink']))
        @include('partials.channel-row-action', ['a' => $m['unlink'] + ['verb' => $m['unlink']['verb'] ?? 'Unlink'], 'label' => 'Unlink ID', 'icon' => 'x', 'danger' => true])
    @endif
    @if(! empty($m['delete']))
        @include('partials.channel-row-action', ['a' => $m['delete'] + ['verb' => $m['delete']['verb'] ?? 'Delete from ' . $storeWord], 'label' => $m['delete']['label'] ?? 'Delete from ' . $storeWord, 'icon' => 'trash', 'danger' => true])
    @endif

    @if(! empty($m['remove']))
        <hr class="menu__sep">
        @include('partials.channel-row-action', ['a' => $m['remove'] + ['verb' => $m['remove']['verb'] ?? ($m['remove']['label'] ?? 'Remove')], 'label' => $m['remove']['label'] ?? 'Remove from this channel', 'icon' => 'trash', 'danger' => true])
    @endif
</x-ui.row-menu>
