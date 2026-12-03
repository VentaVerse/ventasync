<div class="bl-kit">
    <div class="overlay overlay--drawer" id="lzLogisticsModal" hidden>
        <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="lzLogisticsModal-title">
            <div class="drawer__head">
                <h2 class="drawer__title" id="lzLogisticsModal-title">Tracking</h2>
                <x-ui.button variant="ghost" icon="x" label="Close" id="btnCloseLogistics" data-close />
            </div>
            <div class="drawer__body">
                <p id="lzLogisticsSub" class="rowsub"></p>
                <div id="lzLogisticsBody">
                    <div class="text-secondary">Loading</div>
                </div>
            </div>
            <div class="drawer__foot">
                <x-ui.button id="btnLogisticsClose2" data-close>Close</x-ui.button>
            </div>
        </aside>
    </div>
</div>
