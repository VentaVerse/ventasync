# Shopee changelog

## 1.1.1 (2026-12-19)

### Updates

- Orders follow Fulfillment access, not the channel permission.

### Bug fixes

- Print waybill no longer shows on canceled orders.

## 1.1.0 (2026-12-19)

### Updates

- Listings replace product groups and listing templates.
- Edit listings, for many listings at once.
- Settings for new listings.
- Products page filters by markup, category and brand.
- Pictures come from the media library.
- Fulfillment access per store.
- Read access shows every button.
- Some minor improvements.

### Bug fixes

- The same product is never pushed twice at once.

## 1.0.0 (2026-11-22)

### Updates

- First stable release. Nothing changed since 0.31.2.

## 0.31.2 (2026-11-10)

- Some minor improvements.

## 0.31.1 (2026-11-02)

### New features

- Edit listing can fill its fields from a listing template, and nothing is saved until Save listing.

### Updates

- Sync stock and Sync price are back on each listing's menu and on the selection bar.
- A product group no longer holds a listing template; a template is applied from the Products page selection bar.
- The Products page opens on Live, with the tabs in the order All, Live, Not live.
- Its CSS and JavaScript now ship inside the extension and load only while it is enabled.

### Bug fixes

- The connection page shows the Redirect URL Domain Shopee asks for.

## 0.31.0 (2026-10-23)

### New features

- Listing templates, and Apply template on the Products page with a preview.
- A variation can have its own price on this store, beside the Master Catalog price.
- Product groups have their own page, with their products and a listing template.
- Couriers refresh from the store, and couriers switched off in Seller Centre are labeled.
- Phone app: order lines show the photo of the variation that was ordered.

### Updates

- A send reads only the listing; product groups are filters with no settings of their own.
- The order list shows the store's own status. A status the status map does not know no longer turns a sales order into Pending, and the map marks unmapped statuses.
- Some minor improvements.

### Bug fixes

- The buyer's note was always left empty on the sales order.

## 0.30.0 (2026-10-07)

- First numbered release, opening the closed beta.
