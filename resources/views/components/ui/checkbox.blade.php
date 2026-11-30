{{-- A checkbox, for picking several things (bulk select, pick lists, permission grids). A single
     on/off state is a switch. bare draws the box alone, its label then read out only. --}}
@props(['name' => null, 'value' => '1', 'checked' => false, 'label', 'bare' => false])
@if ($bare)
<input {{ $attributes->class('check')->merge(['type' => 'checkbox', 'name' => $name, 'value' => $value, 'aria-label' => $label]) }} @checked($checked)>
@else
<label class="checkline">
    <input {{ $attributes->class('check')->merge(['type' => 'checkbox', 'name' => $name, 'value' => $value]) }} @checked($checked)>
    <span>{{ $label }}</span>
</label>
@endif
