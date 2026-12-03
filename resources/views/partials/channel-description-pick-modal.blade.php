<div class="overlay" id="dtp-modal" hidden data-dtp-modal data-dtp-url="{{ $storeUrl }}">
    <div class="modal modal--wide" role="dialog" aria-modal="true" aria-labelledby="dtp-modal-title">
        <div class="modal__head">
            <h2 class="modal__title" id="dtp-modal-title">New template</h2>
            <x-ui.button variant="ghost" icon="x" label="Close" data-dtp-cancel />
        </div>
        <div class="modal__body stack">
            <x-channel.field label="Name" for="dtp-name" name="dtp_name" :required="true">
                <x-channel.input id="dtp-name" data-dtp-name maxlength="128" />
            </x-channel.field>
            <x-channel.field label="Description" for="dtp-body" name="dtp_body">
                <textarea id="dtp-body" class="input textarea wysiwyg" data-dtp-body rows="8" maxlength="20000"></textarea>
            </x-channel.field>
            <p class="field__error chp-dtp-error" data-dtp-error></p>
        </div>
        <div class="modal__foot">
            <x-ui.button data-dtp-cancel>Cancel</x-ui.button>
            <x-ui.button variant="primary" data-dtp-save>Save</x-ui.button>
        </div>
    </div>
</div>
