{{-- A field's frame: the label (with the required mark and the help mark), the control, and the
     error under it. Used by input and select; a page may wrap its own control in it too. The
     optional mark slot sits after the label, for a short state such as where the value came from. --}}
@props(['for', 'label' => null, 'required' => false, 'help' => null, 'error' => null, 'errorId' => null])
<div {{ $attributes->class('field') }}>
    @if ($label !== null || isset($mark))
        <span class="label">
            @if ($label !== null)<label for="{{ $for }}">{{ $label }}</label>@endif
            @if ($required)<span class="req" aria-hidden="true">*</span>@endif
            @if ($help)<button type="button" class="help" data-tip="{{ $help }}" aria-label="About {{ $label }}: {{ $help }}">?</button>@endif
            {{ $mark ?? '' }}
        </span>
    @endif
    {{ $slot }}
    @if ($error)
        <p class="field__error" id="{{ $errorId }}"><x-ui.icon name="alert" />{{ $error }}</p>
    @endif
</div>
