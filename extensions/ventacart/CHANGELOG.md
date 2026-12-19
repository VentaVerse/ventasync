# VentaCart changelog

## 1.1.1 (2026-12-19)

### Updates

- Orders follow Fulfillment access, not the channel permission.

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

## 1.0.0 (2026-11-22)

### New features

- Catalog > Categories lists the store's categories by path, with Fetch categories to read the tree again, like Shopee and Lazada.

### Updates

- A product can sit in any category level. The category picker confirms a parent category as well as a last-level one, and its search finds parents too. A listing with no category is created on the store with none, so pick one before pushing.

## 0.31.2 (2026-11-10)

### Updates

- The store's unused copies of live price and stock are removed from its table.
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
- Phone app: order lines show the photo of the variation that was ordered.

### Updates

- A send reads only the listing; product groups are filters with no settings of their own.
- A product's brand comes from the Master Catalog; the store's brand list is no longer fetched.
- On a hosted server, store addresses must be public https addresses. Self-hosted installs are unchanged.
- Some minor improvements.

## 0.30.0 (2026-10-07)

- First numbered release, opening the closed beta.
