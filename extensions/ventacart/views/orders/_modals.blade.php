<div class="bl-kit">
@if($canManageVentaOrders)
<div class="overlay" id="vtBookModal" hidden>
    <div class="modal modal--wide" role="dialog" aria-modal="true" aria-labelledby="vtBookModal-title">
        <div class="modal__head">
            <h2 class="modal__title" id="vtBookModal-title">Book a courier</h2>
            <x-ui.button variant="ghost" icon="x" label="Close" id="btnCloseVtBook" data-close />
        </div>
        <div class="modal__body">
            <p class="note">Order <strong id="vtBookOrderNo"></strong></p>

            <div id="vtBookParcelSummary" class="vt-hidden"></div>

            <div id="vtBookStep1">
                <p class="note">Who will carry this parcel?</p>
                <div id="vtBookCouriersLoading" class="co-modal__loading">
                    <span class="co-spinner" aria-hidden="true"></span>
                    <span>Asking the couriers</span>
                </div>
                <div id="vtBookCouriers" class="co-modal__choices vt-hidden"></div>
            </div>

            <div id="vtBookManual" class="vt-hidden">
                <p class="note vt-book__courier">Recorded by hand, no waybill</p>
                <div class="vt-book__field">
                    <label for="vtManualCourier" class="vt-book__label">Courier</label>
                    <select id="vtManualCourier" class="select">
                        <option value="">Loading the store's couriers</option>
                    </select>
                </div>
                <div class="vt-book__grid vt-book__grid--2">
                    <div class="vt-book__field">
                        <label for="vtManualTracking" class="vt-book__label">Tracking</label>
                        <input type="text" id="vtManualTracking" class="input" maxlength="190" placeholder="Optional">
                    </div>
                    <div class="vt-book__field">
                        <label for="vtManualComment" class="vt-book__label">Note</label>
                        <input type="text" id="vtManualComment" class="input" maxlength="500" placeholder="Optional, kept on the order">
                    </div>
                </div>
                <p id="vtManualError" class="vt-book__error vt-hidden" role="alert"></p>
                <div class="modal__foot">
                    <button type="button" id="btnVtManualBack" class="btn btn--secondary">Back</button>
                    <button type="button" id="btnVtManualConfirm" class="btn btn--primary">Record the shipment</button>
                </div>
            </div>

            <div id="vtBookStep2" class="vt-hidden">
                <p class="note vt-book__courier">Courier <strong id="vtBookCourierName"></strong></p>
                <div id="vtBookAddressWrap" class="vt-book__field vt-hidden">
                    <label for="vtBookAddress" class="vt-book__label">Ships from</label>
                    <select id="vtBookAddress" class="select"></select>
                </div>

                <div class="vt-book__grid vt-book__grid--2">
                    <div id="vtBookServiceWrap" class="vt-book__field vt-hidden">
                        <label for="vtBookService" class="vt-book__label">Schedule</label>
                        <select id="vtBookService" class="select"></select>
                    </div>
                    <div id="vtBookParcelWrap" class="vt-book__field vt-hidden">
                        <label for="vtBookParcel" class="vt-book__label">Parcel</label>
                        <select id="vtBookParcel" class="select"></select>
                    </div>
                </div>

                <div id="vtBookSlotWrap" class="vt-book__field vt-hidden">
                    <label for="vtBookSlot" class="vt-book__label">Pickup</label>
                    <select id="vtBookSlot" class="select">
                        <option value="">Drop off myself</option>
                    </select>
                </div>

                <label class="checkline vt-book__check">
                    <input type="checkbox" id="vtBookInsure" class="check" value="1">
                    <span>Insure this parcel</span>
                </label>

                <div id="vtBookPaymentWrap" class="vt-book__field vt-hidden">
                    <label for="vtBookPayment" class="vt-book__label">You pay shipping</label>
                    <select id="vtBookPayment" class="select"></select>
                </div>

                <dl id="vtBookQuote" class="vt-quote" aria-live="polite">
                    <div class="vt-quote__row"><dt>Shipping</dt><dd id="vtQuoteShipping">Asking</dd></div>
                    <div class="vt-quote__row vt-hidden" id="vtQuoteInsuranceRow"><dt>Insurance</dt><dd id="vtQuoteInsurance"></dd></div>
                    <div class="vt-quote__row vt-quote__row--total"><dt>Total</dt><dd id="vtQuoteTotal"></dd></div>
                </dl>
                <p id="vtBookQuoteNote" class="vt-book__quote-note vt-hidden">
                    <span id="vtBookQuoteNoteText"></span>
                    <button type="button" id="btnVtEstimate" class="btn btn--ghost btn--row">Ask again</button>
                </p>

                <p id="vtBookError" class="vt-book__error vt-hidden" role="alert"></p>
                <div class="modal__foot">
                    <button type="button" id="btnVtBookBack" class="btn btn--secondary">Back</button>
                    <button type="button" id="btnVtBookConfirm" class="btn btn--primary">Book and print the waybill</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

<div class="overlay overlay--drawer" id="vtTrackingModal" hidden>
    <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="vtTrackingModal-title">
        <div class="drawer__head">
            <h2 class="drawer__title" id="vtTrackingModal-title">Tracking</h2>
            <x-ui.button variant="ghost" icon="x" label="Close" id="btnCloseVtTracking" data-close />
        </div>
        <div class="drawer__body">
            <p id="vtTrackingSub" class="rowsub"></p>
            <div id="vtTrackingBody">
                <p class="note">Loading</p>
            </div>
        </div>
        <div class="drawer__foot">
            <button type="button" id="btnCloseVtTracking2" class="btn btn--secondary">Close</button>
        </div>
    </aside>
</div>
</div>

<div class="bl-legacy fq-legacy">
<div id="vtLoadingOverlay" class="modal-backdrop" data-busy-overlay>
    <div class="modal co-modal co-modal--sm">
        <div class="co-progress">
            <span class="co-spinner co-spinner--lg" aria-hidden="true"></span>
            <div>
                <div id="vtLoadingTitle" class="co-progress__title" data-busy-title>Working</div>
                <div class="co-progress__note">Please keep this tab open.</div>
            </div>
        </div>
    </div>
</div>
</div>
