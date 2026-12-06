# Magento changelog

## Unreleased

### New features

- Magento 2 is a new channel. A store connects through an Integration made in the Magento Admin, so nothing is installed on Magento, and Check connection reads its store view, website and currency.
- Push sends a Master Catalog product to the store by SKU: a product without variations goes up as a simple product, and one with variations as a configurable product with one hidden simple product per variation. Its pictures, category and weight go with it, and a variation switched off for the store is disabled there.
- Push Stock and Push Price keep each linked product's stock and rule-priced price current, and Refresh Listing Status reads back what is enabled, disabled or missing on the store.
- Sync Orders reads new and changed orders every few minutes. Each becomes a sales order stamped with the store's name, with its lines matched to Master Catalog products by SKU.
- An order's status goes back to Magento from the Orders page: Complete ships what is left, with the tracking number you type, and invoices it; Canceled, On hold and the other statuses are set on the store too.
- Import reads the store's products the Master Catalog does not have and creates each with its variations and pictures; Link ties a store product to a Master Catalog product it already is.

### Updates

- Product groups and listing templates are gone. A product is on a store when it has a listing. To change many listings, filter the Products page, tick them and press Edit listings: set the markup, category, brand, couriers, watermark and description prefix and suffix, see a preview, and send in the same step.
- Settings > New listings sets what a new listing starts with (markup, couriers, watermark, description prefix and suffix, parcel). Add to store fills it in once; the category and brand are never filled in for you.
- The Products page has a filter rail (Not ready, Added in last 7 days, Master Catalog change, Send failed, Not on the store yet, Markup, category and brand) and Select all shown for large selections.
- The listing page no longer has a Fill from template button or a Product group card. A listing's description prefix and suffix and its watermark are set on the listing itself.
- Listing pictures, watermarks and description templates pick from the media library, and a picture moved or renamed there stays on every listing that uses it.
- Some minor improvements.

## 0.1.0

- First numbered version of the channel.
