{{-- The save bar's contents, given to the layout's savebar slot for a form in the page or
     supplied mode. It rises while that form is dirty. On edit the second button is Discard,
     which reloads the saved record; on create it is Cancel, which leaves to the list without
     the leave warning. exitLabel adds a second submit, Save and exit, after Save. --}}
@props(['form', 'cancel' => null, 'saveLabel' => 'Save', 'exitLabel' => null])
<div class="savebar__in" data-savebar-for="{{ $form }}">
    <p class="savebar__note" role="status">Unsaved changes</p>
    @if ($cancel !== null)
        <x-ui.button :href="$cancel" data-cancel>Cancel</x-ui.button>
    @else
        <x-ui.button data-discard>Discard</x-ui.button>
    @endif
    <x-ui.button type="submit" variant="primary" :form="$form">{{ $saveLabel }}</x-ui.button>
    @if ($exitLabel !== null)
        <x-ui.button type="submit" name="_exit" value="1" :form="$form">{{ $exitLabel }}</x-ui.button>
    @endif
</div>
