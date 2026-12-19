# Changelog

## Unreleased

### Updates

- Some minor improvements.

## 2.0.0-beta.6.1 (2026-12-19)

### Updates

- Fulfillment needs both the Fulfillment permission and a store assignment.
- A channel permission no longer opens a store's orders, on the web or the mobile app.
- A person with no assigned store is told to contact the administrator.
- Current packers keep their stores on upgrade.

### Bug fixes

- Print waybill shows on shipped and delivered Lazada orders.
- A channel notice no longer shows to people without that channel.

## 2.0.0-beta.6 (2026-12-19)

### New features

- Fulfillment access per store.
- Channel settings.
- Extensions declare their own permissions.

### Updates

- Read access shows every button; a change without Read/Write is refused with a message.
- Change own password is its own permission.
- Petty Cash Settings is its own permission.
- Packing check moves to Channel settings.
- Order form in one column.
- Media library: drag to move, and the picker opens at the main picture's folder.
- Uploading an extension is for Administrators only.
- Some minor improvements.

### Bug fixes

- Staff who add petty cash expenses could change Petty Cash Settings.

## 2.0.0-beta.5.1 (2026-12-06)

### Bug fixes

- The media library installs on MariaDB.

## 2.0.0-beta.5 (2026-12-06)

### New features

- New integration, Magento.
- Media library.
- Customers and customer groups.
- Edit listings, for many listings at once.
- Products page filters by markup, category and brand.
- Settings for new listings.
- Drag and drop categories.
- VentaSync logo and browser icon.

### Updates

- New look for every admin page.
- Permissions per page: None, Read or Read/Write.
- New order page layout.
- One form for new and edit orders.
- Bar charts everywhere.
- The company name is optional.
- Parent categories can be picked on Pedallion, VentaCart, WooCommerce and Magento.
- Product groups and listing templates removed.
- Shorter bulk push messages.
- Some minor improvements.

### Bug fixes

- Saving a product no longer recreates its Variations.
- Global search respects permissions.
- Users can no longer grant more than their own permissions.
- Saving Settings changes only the pages the user may edit.
- A product is no longer pushed twice at the same time.
- Parcel sizes keep two decimal places.
- Stock history no longer links deleted orders.
- A price change through the API or the AI assistant recalculates a percentage cost.
- Category search on VentaCart and WooCommerce opens the full tree.

## 2.0.0-beta.4.1 (2026-11-10)

### Updates

- Some minor improvements.

## 2.0.0-beta.4 (2026-11-10)

### New features

- Each channel's Settings links to where its keys are issued (Shopee Open Platform, Lazada Open Platform, TikTok Shop Partner Center) and to the VentaSync documentation.

### Updates

- The Products page tabs are rearranged.
- The dashboard shows revenue and orders as bars side by side, like a channel's overview.
- Some minor improvements.

### Bug fixes

- Saving variations in the Master Catalog failed once Shopee's or Lazada's data had been deleted from Settings > Extensions.

## 2.0.0-beta.3 (2026-11-03)

### New features

- Edit listing can fill its fields from a listing template for a single product.

### Updates

- The row menu and selection bar can show Sync stock and Sync price for a channel that offers them.
- A product group is a name and its products, with no listing template of its own.
- A listing template can be deleted at any time, and listings it was applied to keep their values.
- The Products page lists the store's product groups in its left menu again, as a filter.
- A channel's overview shows revenue and orders as bars side by side.
- An extension carries its own CSS and JavaScript in an `assets` folder, loaded only while it is enabled.

### Bug fixes

- Delete listing template on a template's page did not delete it.
- Saving one category wrote its name, description and meta title onto every category.
- Edit listing on Lazada logged a PHP warning on every load.

## 2.0.0-beta.2 (2026-10-28)

### New features

- `php artisan ventasync:reset-link <username>` prints a one-time link, valid for 30 minutes, where that user sets a new username and password without needing email.
- Settings > Extensions shows how much data each extension holds, and an uninstalled extension's data can be deleted there after typing its name.

### Updates

- Uninstalling an extension keeps its data, and installing it again brings it back.
- An extension creates its own tables when it is installed, so a server holds only the tables of the extensions it uses.
- Some minor improvements.

### Bug fixes

- TikTok Shop orders and returns showed a time 8 hours earlier than they were placed.

## 2.0.0-beta.1 (2026-10-23)

2.0.0 is the first public release; 1.x ran privately as the alpha.

### New features

- Listing templates per store: category, brand, couriers, attributes, price rule and watermark, applied to selected products with a preview.
- A variation can have its own price on each store.
- The listing template and the Edit listing page refresh categories, Lazada brands and Shopee couriers from the store. Couriers switched off in Seller Centre are labeled.
- TikTok listing templates have a brand.
- Order PDF and invoice numbers, with VAT or Non-VAT, TIN and tax rates, and a Customer TIN on orders.
- The buyer's checkout note shows in Fulfillment and in the packing check.
- Five wrong passwords lock an account for 15 minutes; an admin can unlock it from Settings, Users.
- Phone app: order lines show the photo of the variation that was ordered.
- Hosted servers follow their plan for extensions, limits and how long logs are kept. Self-hosted installs are not limited.

### Updates

- Product groups are a name, their products and a listing template. A send reads only the listing.
- Listing Templates, Description Templates and Watermarks are lists, and a template in use cannot be deleted.
- VentaCart takes a product's brand from the Master Catalog and no longer fetches the store's brand list.
- Profit counts the shipping the customer paid on own-store orders.
- Changing a password signs that person out everywhere else.
- On a hosted server, store addresses must be public https addresses. Self-hosted installs are unchanged.
- The AI Assistant extension is now the MCP Server.
- Plain table names and one word for each thing (Customer, Sales order, Note, Telephone, Stock, Channel). The REST API and phone app keep the old field names and addresses until 2.0.0.
- Some minor improvements.

### Bug fixes

- Editing an order keeps stock correct when items are added, removed or changed, or the status changes in the same save.
- A listing's markup can no longer go below zero.

## 0.30.0 (2026-10-07)

### New features

- First numbered release, opening the closed beta.
- Master Catalog with variations, pictures, watermarks, product groups and a listing per store.
- Orders with their profit, fulfillment with a packing check, returns, reviews, payouts and fees.
- Stock and price pushes, scheduled syncs and a stock history for every change.
- Users, user groups and permissions; a REST API and a sign-in API for mobile apps.
- Extensions switch on and off under Settings, Extensions, with a Refresh button for the server cache.
