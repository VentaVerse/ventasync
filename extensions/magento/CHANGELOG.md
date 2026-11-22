# Magento changelog

## Unreleased

### New features

- Magento 2 is a new channel. A store connects through an Integration made in the Magento Admin, so nothing is installed on Magento, and Check connection reads its store view, website and currency.
- Push sends a Master Catalog product to the store by SKU: a product without variations goes up as a simple product, and one with variations as a configurable product with one hidden simple product per variation. Its pictures, category and weight go with it, and a variation switched off for the store is disabled there.
- Push Stock and Push Price keep each linked product's stock and rule-priced price current, and Refresh Listing Status reads back what is enabled, disabled or missing on the store.
- Sync Orders reads new and changed orders every few minutes. Each becomes a sales order stamped with the store's name, with its lines matched to Master Catalog products by SKU.
- An order's status goes back to Magento from the Orders page: Complete ships what is left, with the tracking number you type, and invoices it; Canceled, On hold and the other statuses are set on the store too.
- Import reads the store's products the Master Catalog does not have and creates each with its variations and pictures; Link ties a store product to a Master Catalog product it already is.

## 0.1.0

- First numbered version of the channel.
