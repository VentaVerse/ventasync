<div class="overlay" id="dtp-modal" hidden data-dtp-modal data-dtp-url="{{ $storeUrl }}">
    <div class="modal modal--wide" role="dialog" aria-modal="true" aria-labelledby="dtp-modal-title">
        <div class="modal__head">
            <h2 class="modal__title" id="dtp-modal-title">New template</h2>
            <x-ui.button variant="ghost" icon="x" label="Close" data-dtp-cancel />
        </div>
        <div class="modal__body stack">
            <x-ui.field label="Name" for="dtp-name" :error="$errors->first('dtp_name') ?: null" error-id="dtp-name-error" :required="true">
                <input type="text" class="input" id="dtp-name" data-dtp-name maxlength="128">
            </x-ui.field>
            <x-ui.field label="Description" for="dtp-body" :error="$errors->first('dtp_body') ?: null" error-id="dtp-body-error">
                <textarea id="dtp-body" class="input textarea wysiwyg" data-dtp-body rows="8" maxlength="20000"></textarea>
            </x-ui.field>
            <p class="field__error chp-dtp-error" data-dtp-error></p>
        </div>
        <div class="modal__foot">
            <x-ui.button data-dtp-cancel>Cancel</x-ui.button>
            <x-ui.button variant="primary" data-dtp-save>Save</x-ui.button>
        </div>
    </div>
</div>
