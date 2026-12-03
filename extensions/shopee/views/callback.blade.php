<x-channel.page title="Shopee sent these back" :trail="[['Shopee settings', route('ext.shopee.index')]]"
    line="Nothing has been saved. The settings screen is where these are exchanged.">
    <x-slot:actions>
        <x-ui.button variant="primary" :href="route('ext.shopee.index')">Go to Shopee settings</x-ui.button>
    </x-slot:actions>

    <section class="sheet" aria-labelledby="cb-copy-title">
        <div class="sheet__head">
            <h2 class="sheet__title" id="cb-copy-title">Copy these into the Shopee settings screen</h2>
        </div>
        <p class="note">These two values are what the settings screen exchanges for an access token. They are short lived, so do it now rather than later.</p>
        <div class="grid grid--2 grid--after">
            <x-channel.readout id="cb-code" label="Code" :value="$code" help="Shopee's one-time authorisation code."
                aria-label="Shopee authorisation code, read only" />
            <x-channel.readout id="cb-shop" label="Shop ID" :value="$shop_id" help="Which Shopee shop authorised this."
                aria-label="Shopee shop ID, read only" />
        </div>
    </section>
</x-channel.page>
