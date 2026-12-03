<div class="savebar__in" data-savebar-for="{{ $form }}">
    <p class="savebar__note" role="status">Unsaved changes</p>
    <x-ui.button data-discard>Discard</x-ui.button>
    <x-ui.button type="submit" :form="$form">{{ $save ?? 'Save listing' }}</x-ui.button>
    @if(! empty($push))
        <x-ui.button type="submit" variant="primary" :form="$form" :name="$pushName ?? 'push_after'" value="1">{{ $push }}</x-ui.button>
    @endif
</div>
