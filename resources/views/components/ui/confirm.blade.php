{{-- The one confirm modal every page shares. A button or link with data-confirm="<question>"
     opens it instead of acting; data-confirm-label names the confirm button ("Delete 3 products")
     and data-confirm-text adds one line on what happens. --}}
<div class="overlay" id="admin-confirm" hidden>
    <div class="modal" role="alertdialog" aria-modal="true" aria-labelledby="admin-confirm-title" aria-describedby="admin-confirm-text">
        <div class="modal__head">
            <h2 class="modal__title" id="admin-confirm-title" data-confirm-title></h2>
            <x-ui.button variant="ghost" icon="x" label="Close" data-close />
        </div>
        <div class="modal__body"><p id="admin-confirm-text" data-confirm-text hidden></p></div>
        <div class="modal__foot">
            <x-ui.button data-close data-autofocus>Cancel</x-ui.button>
            <x-ui.button variant="danger-confirm" data-confirm-go>Confirm</x-ui.button>
        </div>
    </div>
</div>
