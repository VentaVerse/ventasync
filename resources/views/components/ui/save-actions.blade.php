{{-- The header pair of a page form, its only Save: Save (primary), then Save and exit (secondary)
     when exitLabel is given. The order matters: Enter in a field submits the form's first submit button, which
     must stay Save. Both buttons belong to the form named by form="". --}}
@props(['form', 'saveLabel' => 'Save', 'exitLabel' => null])
<x-ui.button type="submit" variant="primary" :form="$form">{{ $saveLabel }}</x-ui.button>
@if ($exitLabel !== null)
    <x-ui.button type="submit" name="_exit" value="1" :form="$form">{{ $exitLabel }}</x-ui.button>
@endif
