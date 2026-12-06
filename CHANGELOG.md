# Changelog

## 2.0.0-beta.5 (2026-12-06)

### New features

- Magento 2 is a new Community channel, connected through an Integration made in the Magento Admin. It pushes products, stock and prices, imports products, and syncs orders with their status going back to the store.
- A media library holds every picture in one place, in folders, for products, listings, watermarks and description templates. Moving or renaming a picture there updates every listing that uses it.
- Customers and Customer groups pages keep each customer's details, TIN, addresses, orders and activity.
- Edit listings changes many listings on a store at once, with a preview before anything is sent.
- A channel's Products page filters by markup, category and brand, and edits the selected listings from the bulk bar. Add to store can select every product shown.
- Settings > New listings sets what a store's new listings start with.
- Categories are arranged by dragging them, or with the arrow keys, into any place and level of the tree.
- VentaSync ships its own logo and browser icon, shown in the sidebar and on the sign-in page until you upload your own. The logo is drawn at the heights set under Logo sizes, and the browser icon can be an ICO file.

### Updates

- Every admin page has a new look, shared with VentaCart: the sidebar, header, lists, forms, records and settings. Save sits in the page header and is always visible.
- Permissions are set per page as None, Read or Read/Write. Existing user groups were moved over without gaining anything they did not have.
- The order page shows the order total, payment and shipping first, then the customer, the addresses and the products, with the status, store and history beside them. The products card is no longer called Lines. Generating an invoice number asks to Generate.
- New and edit orders share one form, with an inline product lookup and the shipping address first. The orders list no longer has bulk delete.
- Every chart is a bar chart. The profit trend shows revenue, cost and profit side by side.
- Settings > Maintenance is now Scheduled tasks and Mail is now Email. The Logs pane shows only the Error log; activity history and store API logs keep their own pages.
- The company name can be left blank. While it is, the sign-in page, invoices, purchase orders and pick and packing lists leave it out.
- The category picker can confirm a parent category on Pedallion, VentaCart, WooCommerce and Magento, whose stores take a product at any level. Shopee, Lazada and TikTok still need the last level.
- Product groups and listing templates are removed from every channel. A product is on a store when it has a listing; use the Products page filters and Edit listings to change many listings at once, and Settings > New listings for what a new listing starts with. Apply template is gone; Edit listings replaces it.
- The bulk Push message says each reason once, with how many products it stopped, instead of naming every product. A single product is named. Each product's own reason stays on its error line.
- Settings > Extensions lists each extension by its name only. The folder name and the description are gone, like the extension lists of OpenCart and Magento.
- Some minor improvements.

### Bug fixes

- Saving a product keeps each Variation and its id, instead of deleting and recreating Variations that did not change.
- Global search returns only the kinds of records the user may view.
- Nobody can grant or assign more than their own user group holds.
- Saving Settings changes only the fields on pages the user may edit.
- A product is never pushed twice at the same time; a second send for a store waits for the first to finish.
- Parcel sizes keep two decimal places on every listing.
- A product's stock history links an order only while that order exists, and shows the number of a deleted one.
- A price changed through the API or the AI assistant now recalculates the cost when the cost includes a percentage of the price, for the product or the one variation whose price changed. Before, the cost kept the old price until the product was saved by hand.
- Picking a VentaCart or WooCommerce category from the search opens the whole tree down to it, as it does on the other channels, instead of only the first column.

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
