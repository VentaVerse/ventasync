{{-- A value shown in a field's frame that is never sent: no name, so no form submits it. --}}
@props(['id', 'label', 'value' => null, 'type' => 'text', 'help' => null, 'readonly' => true])
<x-ui.field :for="$id" :label="$label" :help="$help">
    <input {{ $attributes->class('input mono')->merge(['type' => $type, 'id' => $id, 'value' => $value]) }} @readonly($readonly)>
</x-ui.field>
