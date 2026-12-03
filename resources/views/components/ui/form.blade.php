{{-- A form that declares its save mode, so the page knows where its Save sits and whether
     leaving warns first:
     - page (the default): one save scope; Save sits in the page header, and the save bar
       (<x-ui.savebar>) rises while it is dirty. Guarded.
     - beside: one of several forms on a page; Discard (only while dirty) and Save sit at the
       form's end, always visible. No bar. Guarded.
     - dirty: a short form in a list or panel; Discard and Save appear only while dirty. Guarded.
     - supplied: the form renders no button; the page's own Save is bound to it with form="".
       The bar rises while dirty. Guarded.
     - unguarded: for a form whose fields are not worth keeping, such as a password change in a
       modal; Save in the header, never a bar, no leave warning.
     cancel: on create, a Cancel link that leaves without the warning, in place of Discard.
     saveVariant: the form's own Save, primary by default; secondary where the page header
     already holds the page's one primary.
     return: the list the admin came from (a same-site path the page has checked), carried in a
     hidden _return field, so Save and exit can go back to it.
     Dirty means a named field differs from the picture taken once the page has drawn (after its
     scripts' load work and Alpine's start). A field marked data-savebar-ignore, or inside an
     element so marked (a search box), never counts. A page that draws fields later dispatches
     ui:form-ready: on the form to take the whole picture again, or on an element inside a
     data-savebar-part="key" to take only that part again. A button joined with form="id" and
     marked data-when-dirty shows only while that form is dirty. --}}
@props([
    'id',
    'mode' => 'page',
    'action' => '',
    'method' => 'POST',
    'saveLabel' => 'Save',
    'cancel' => null,
    'saveVariant' => 'primary',
    'return' => null,
])
@php
    if (! in_array($mode, ['page', 'beside', 'dirty', 'supplied', 'unguarded'], true)) {
        throw new InvalidArgumentException("The form {$id} declares the save mode {$mode}; it must be page, beside, dirty, supplied or unguarded.");
    }
    $verb = strtoupper($method);
    $spoofed = ! in_array($verb, ['GET', 'POST'], true);
    $return = is_string($return) && $return !== '' && $verb !== 'GET' ? $return : null;
    $cameBack = old('_form') === $id && ($errors ?? null)?->any();
@endphp
<form {{ $attributes->merge([
    'id' => $id,
    'action' => $action,
    'method' => $verb === 'GET' ? 'GET' : 'POST',
    'data-save-mode' => $mode,
    'data-start-dirty' => $cameBack ? '' : null,
    'novalidate' => true,
]) }}>
    @if ($verb !== 'GET')
        @csrf
        <input type="hidden" name="_form" value="{{ $id }}">
    @endif
    @if ($return !== null)
        <input type="hidden" name="_return" value="{{ $return }}">
    @endif
    @if ($spoofed)@method($verb)@endif
    {{ $slot }}
    @if ($mode === 'beside' || $mode === 'dirty')
        <div class="form-acts" @if ($mode === 'dirty') data-when-dirty @endif>
            @if ($cancel !== null)
                <x-ui.button :href="$cancel" data-cancel>Cancel</x-ui.button>
            @else
                <x-ui.button data-discard :data-when-dirty="$mode === 'beside' ? '' : null">Discard</x-ui.button>
            @endif
            <x-ui.button type="submit" :variant="$saveVariant">{{ $saveLabel }}</x-ui.button>
        </div>
    @endif
</form>
