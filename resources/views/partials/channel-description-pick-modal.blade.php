<div class="modal-backdrop" data-dtp-modal data-dtp-url="{{ $storeUrl }}">
    <div class="modal modal--sm">
        <div class="modal-header">
            <h3>New template</h3>
            <button type="button" class="modal-close" data-dtp-cancel aria-label="Close">&times;</button>
        </div>
        <div class="dt-modal__body">
            <div class="fm-fields">
                <x-blotter.field label="Name" for="dtp-name" name="dtp_name" :required="true" wide>
                    <x-blotter.input id="dtp-name" data-dtp-name maxlength="128" />
                </x-blotter.field>
                <x-blotter.field label="Description" for="dtp-body" name="dtp_body" wide>
                    <x-blotter.textarea id="dtp-body" data-dtp-body rows="8" maxlength="20000" class="wysiwyg"></x-blotter.textarea>
                </x-blotter.field>
            </div>
            <p class="fm-error" data-dtp-error></p>
        </div>
        <div class="dt-modal__foot">
            <x-blotter.button type="button" data-dtp-cancel>Cancel</x-blotter.button>
            <x-blotter.button type="button" variant="primary" data-dtp-save>Save</x-blotter.button>
        </div>
    </div>
</div>
