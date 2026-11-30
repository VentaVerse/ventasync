{{-- A row's one overflow menu, at the row's end: shown on row hover, on keyboard focus within
     the row, and always on a device without hover. Delete lives here, behind a confirm. --}}
@props(['label', 'id' => null])
@php $id ??= 'm-'.\Illuminate\Support\Str::random(8); @endphp
<div class="menu-wrap">
    <button type="button" class="btn btn--ghost btn--row btn--icon rowmenu" aria-label="{{ $label }}" aria-haspopup="true" aria-expanded="false" aria-controls="{{ $id }}" data-menu>
        <x-ui.icon name="more" />
    </button>
    <div class="menu" id="{{ $id }}" hidden>
        {{ $slot }}
    </div>
</div>
