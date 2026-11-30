{{-- Inside a paged list's search or filter form: carries the rows per page chosen in the pager,
     so searching or filtering keeps it. Nothing when the list shows its default. param is the
     query name the pager uses; choices are the sizes it offers besides the default. --}}
@props(['default', 'param' => 'per_page', 'choices' => [20, 50, 100]])
@php
    $allowed = array_values(array_unique([...array_map('intval', (array) $choices), (int) $default]));
    $asked = request()->query($param);
    $size = is_string($asked) && ctype_digit($asked) && in_array((int) $asked, $allowed, true) ? (int) $asked : (int) $default;
@endphp
@if ($size !== (int) $default)
    <input type="hidden" name="{{ $param }}" value="{{ $size }}">
@endif
