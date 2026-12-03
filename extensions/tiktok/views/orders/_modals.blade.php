<div class="bl-kit">
    <div class="overlay overlay--drawer" id="ttTrackingModal" hidden>
        <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="ttTrackingModal-title">
            <div class="drawer__head">
                <h2 class="drawer__title" id="ttTrackingModal-title">Tracking</h2>
                <x-ui.button variant="ghost" icon="x" label="Close" id="btnCloseTtTracking" />
            </div>
            <div class="drawer__body">
                <p id="ttTrackingSub" class="rowsub mono"></p>
                <div id="ttTrackingBody">
                    <div class="text-secondary">Loading</div>
                </div>
            </div>
            <div class="drawer__foot">
                <x-ui.button id="btnCloseTtTracking2">Close</x-ui.button>
            </div>
        </aside>
    </div>

    <div class="overlay" id="ttShipModal" hidden>
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="ttShipModal-title">
            <div class="modal__head">
                <h2 class="modal__title" id="ttShipModal-title">Ship order</h2>
                <x-ui.button variant="ghost" icon="x" label="Close" id="btnCloseTtShip" />
            </div>
            <div class="modal__body">
                <p class="note">Order <strong class="mono" id="ttShipOrderNo"></strong></p>
                <div id="ttShipParcel" class="tt-hidden"></div>
                <p class="note">TikTok is told the parcel has left, and that cannot be undone from here.</p>
            </div>
            <div class="modal__foot">
                <x-ui.button id="btnCloseTtShip2">Cancel</x-ui.button>
                <x-ui.button variant="primary" id="btnTtShipConfirm">Ship order</x-ui.button>
            </div>
        </div>
    </div>
</div>
