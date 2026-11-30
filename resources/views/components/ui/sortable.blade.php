{{-- A list the admin reorders by dragging an item's grip, or with the arrow keys on it. Each
     new order is posted to url as ids[] (field names another), and a refused post puts the
     saved order back. Without url the order is only shown, and ui:sorted says what it is. The
     items are <x-ui.sortable-item>. label names the list for screen readers. --}}
@props(['label', 'url' => null, 'field' => 'ids[]', 'token' => null])
@php $helpId = 'sort-'.\Illuminate\Support\Str::random(6); @endphp
<div {{ $attributes->class('sortable')->merge([
    'data-sortable' => '',
    'data-sortable-url' => $url,
    'data-sortable-field' => $url !== null ? $field : null,
    'data-sortable-token' => $url !== null ? ($token ?? csrf_token()) : null,
]) }}>
    <ol class="sortable__list" data-sortable-list aria-label="{{ $label }}" aria-describedby="{{ $helpId }}">{{ $slot }}</ol>
    <p class="sr-only" id="{{ $helpId }}">Drag an item by its handle, or focus the handle and use the arrow keys to move it.</p>
    <p class="sr-only" role="status" data-sortable-status></p>
</div>
