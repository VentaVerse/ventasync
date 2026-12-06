# OpenCart changelog

## Unreleased

### New features

- Each store has a Products page and a listing page like the other storefronts, and pushes send the listing's own title, description, pictures and price rule.
- Each store has its own Categories page. Fetch the store's categories, then pick one on a listing or for many listings at once in Edit listings; the push puts the product in that category on the store.

### Updates

- VentaSync no longer pulls products, categories, brands, variations or stock from OpenCart into the Master Catalog. Bring products in through Import; orders still come in as before. The First import tab is gone from Settings.
- A brand change in the Master Catalog now reaches products already on the store.
- Upload the new module (2.0.0) to every OpenCart store. An older module ignores the category a listing sends.
- Product groups and listing templates are gone. A product is on a store when it has a listing; filter the Products page and use Edit listings to change many at once.
- Edit listings changes the markup, category, couriers, watermark and description prefix and suffix of many listings at once, with a preview and an optional send. Settings > New listings sets what a new listing starts with; Add to store never fills in the category.
- Listing pictures, watermarks and description templates pick from the media library, and a picture moved or renamed there stays on every listing that uses it.
- Some minor improvements.

### Bug fixes

- The OpenCart module saves product names and reviews as plain text, checks its IP whitelist against the address that connects, and no longer shows error details in its answers.
- An error from OpenCart that arrives as a list is recorded as its text.

## 0.31.2 (2026-11-10)

- Some minor improvements.

## 0.31.1 (2026-11-02)

### Updates

- Its CSS and JavaScript now ship inside the extension and load only while it is enabled.

## 0.31.0 (2026-10-23)

### Updates

- On a hosted server, store addresses must be public https addresses. Self-hosted installs are unchanged.
- Some minor improvements.

## 0.30.0 (2026-10-07)

- First numbered release, opening the closed beta.
