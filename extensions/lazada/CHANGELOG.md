# Lazada changelog

## 1.1.1 (2026-12-19)

### Updates

- Orders follow Fulfillment access, not the channel permission.

### Bug fixes

- Print waybill shows on shipped and delivered orders.
- A plain page when Lazada has no waybill.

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
- Parcel sizes keep two decimal places.
- Tokens are never shown or logged.

## 1.0.0 (2026-11-22)

### Updates

- First stable release. Nothing changed since 0.31.2.

## 0.31.2 (2026-11-10)

### Updates

- Lazada's unused copy of each variation's stock is removed from its table.
- Some minor improvements.

## 0.31.1 (2026-11-02)

### New features

- Edit listing can fill its fields from a listing template, and nothing is saved until Save listing.

### Updates

- Sync stock and Sync price are back on each listing's menu and on the selection bar.
- A product group no longer holds a listing template; a template is applied from the Products page selection bar.
- The Products page opens on Live, with the tabs in the order All, Live, Not live.
- Its CSS and JavaScript now ship inside the extension and load only while it is enabled.

## 0.31.0 (2026-10-23)

### New features

- Listing templates, and Apply template on the Products page with a preview.
- A variation can have its own price on this store, beside the Master Catalog price.
- Product groups have their own page, with their products and a listing template.
- Brands refresh from the store on the template and the Edit listing page.
- Phone app: order lines show the photo of the variation that was ordered.

### Updates

- A send reads only the listing; product groups are filters with no settings of their own.
- The order list shows the store's own status. A status the status map does not know no longer turns a sales order into Pending, and the map marks unmapped statuses.
- Some minor improvements.

### Bug fixes

- The buyer's note was always left empty on the sales order.
- The price push now sends variation prices; before, only a full send did.
- Unlink on a product group page now lets go of the Lazada item; before, stock kept going to Lazada.
- Link on a row refuses a Lazada item that another product already holds.

## 0.30.0 (2026-10-07)

- First numbered release, opening the closed beta.
