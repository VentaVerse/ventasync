<div class="bl-kit">
    <div class="overlay" id="spShipModal" hidden>
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="spShipModal-title">
            <div class="modal__head">
                <h2 class="modal__title" id="spShipModal-title">Arrange shipment</h2>
                <x-ui.button variant="ghost" icon="x" label="Close" id="btnCloseShip" />
            </div>
            <div class="modal__body">
                <p class="note">Order <strong class="mono" id="spShipOrderSn"></strong></p>

                <div id="spShipParcel" class="sp-hidden"></div>

                <div id="shipStep1">
                    <p>How will this order be shipped?</p>
                    <div class="sp-ship-choices">
                        <button type="button" class="btnShipChoice btn btn--secondary" data-type="dropoff"><x-ui.icon name="pin" />Drop off</button>
                        <button type="button" class="btnShipChoice btn btn--secondary" data-type="pickup"><x-ui.icon name="truck" />Pickup</button>
                    </div>
                </div>

                <div id="shipStep2" class="sp-hidden">
                    <p id="shipStep2Loading" class="note">Loading addresses</p>
                    <div id="shipStep2Content" class="sp-hidden"></div>
                </div>

                <form method="POST" id="formShipOrder" class="sp-hidden" data-orders-base="{{ route('ext.shopee.orders.index') }}">
                    @csrf
                    <input type="hidden" name="shipping_type" id="shipTypeInput" value="">
                    <input type="hidden" name="address_id" id="shipAddressInput" value="">
                    <input type="hidden" name="branch_id" id="shipBranchInput" value="">
                </form>
            </div>
            <div class="modal__foot sp-hidden" id="shipStep2Foot">
                <x-ui.button variant="ghost" id="btnShipBack">Back</x-ui.button>
                <x-ui.button variant="primary" id="btnShipConfirm" disabled>Confirm and ship</x-ui.button>
            </div>
        </div>
    </div>

    <div class="overlay overlay--drawer" id="spTrackingModal" hidden>
        <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="spTrackingModal-title">
            <div class="drawer__head">
                <h2 class="drawer__title" id="spTrackingModal-title">Tracking</h2>
                <x-ui.button variant="ghost" icon="x" label="Close" id="btnCloseTracking" />
            </div>
            <div class="drawer__body" id="spTrackingBody">
                <p class="note">Loading</p>
            </div>
            <div class="drawer__foot">
                <x-ui.button id="btnTrackingClose2">Close</x-ui.button>
            </div>
        </aside>
    </div>
</div>

<div class="bl-legacy fq-legacy">
    <div id="spLoadingOverlay" class="modal-backdrop">
        <div class="modal co-modal co-modal--sm">
            <div class="co-progress">
                <span class="co-spinner co-spinner--lg" aria-hidden="true"></span>
                <div>
                    <div id="spLoadingTitle" class="co-progress__title">Fetching orders</div>
                    <div class="co-progress__note">Please keep this tab open.</div>
                </div>
            </div>
        </div>
    </div>
</div>
