{{-- One picture from the media library, as a record's image field: the path in a hidden input
     under $name, a preview, then Choose (or Change) and Remove. Choose opens the media library
     (the shared media library, when its component is on the page) for one picture;
     $kind is the kind of field, whose last folder the library remembers. hideLabel keeps the label
     for screen readers only, for a card whose title already names the picture. Without $picker
     (the library is not mounted, or not open to this user) the path is a plain text box, as before;
     $help is that box's hint. $note is guidance about the picture itself, shown in both forms.
     $thumb is the preview's address for the current value, given by the page. --}}
@props(['name', 'label', 'value' => null, 'thumb' => null, 'picker' => false, 'kind' => 'default', 'help' => null, 'hideLabel' => false, 'note' => null])
@php
    $value = old($name, $value);
    $value = is_string($value) && $value !== '' ? $value : null;
    $error = $errors->first($name) ?: null;
    $errorId = 'f-'.$name.'-error';
    $thumb = $value !== null && is_string($thumb) && $thumb !== '' ? $thumb : null;
    $noteId = 'f-'.$name.'-note';
@endphp
@if (! $picker)
    <x-ui.input :name="$name" :label="$label" :value="$value" :help="$help" maxlength="2048" autocomplete="off" />
    @if ($note !== null)
        <p class="note note--under imgfield__note" id="{{ $noteId }}">{{ $note }}</p>
    @endif
@else
    <div class="field imgfield" data-image-field>
        <span @class(['label', 'sr-only' => $hideLabel]) id="f-{{ $name }}-label">{{ $label }}</span>
        <div class="imgfield__row" role="group" aria-labelledby="f-{{ $name }}-label" @if ($note !== null) aria-describedby="{{ $noteId }}" @endif>
            <span class="imgfield__pic">
                <img @if ($thumb !== null) src="{{ $thumb }}" @else hidden @endif alt="" data-image-img>
                <span class="imgfield__none" @if ($thumb !== null) hidden @endif data-image-none><x-ui.icon name="image" /></span>
            </span>
            <span class="imgfield__body">
                <span class="imgfield__name mono" data-image-name>{{ $value === null ? '' : basename($value) }}</span>
                <span class="btns">
                    <button type="button" class="btn btn--secondary btn--row" aria-haspopup="dialog" data-media-pick="field" data-media-kind="{{ $kind }}"
                        @if ($error) aria-describedby="{{ $errorId }}" @endif><span data-image-choose-label>{{ $value === null ? 'Choose a photo' : 'Change' }}</span></button>
                    <button type="button" class="btn btn--ghost btn--row rm" @if ($value === null) hidden @endif data-image-remove>Remove</button>
                </span>
            </span>
        </div>
        <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-image-path>
        @if ($note !== null)
            <p class="note note--under imgfield__note" id="{{ $noteId }}">{{ $note }}</p>
        @endif
        @if ($error)
            <p class="field__error" id="{{ $errorId }}"><x-ui.icon name="alert" />{{ $error }}</p>
        @endif
    </div>
@endif
