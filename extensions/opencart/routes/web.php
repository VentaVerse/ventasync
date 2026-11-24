<?php

use Extensions\OpenCart\Controllers\OpenCartSettingsController;
use Extensions\OpenCart\Controllers\OpenCartProductGroupController;
use Extensions\OpenCart\Controllers\ReviewController;
use Extensions\OpenCart\Controllers\OpenCartDescriptionTemplateController;
use Extensions\OpenCart\Controllers\OpenCartListingController;
use Extensions\OpenCart\Controllers\OpenCartWatermarkTemplateController;
use Extensions\OpenCart\Http\ResolveOpenCartStore;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('channels')->group(function () {
    Route::get('/opencart/{store}/settings', [OpenCartSettingsController::class, 'showSettings'])->name('ext.opencart.settings.show');
    Route::get('/opencart/settings', [OpenCartSettingsController::class, 'index'])->name('ext.opencart.index');

    Route::get('/opencart/{store}/product-groups', [OpenCartProductGroupController::class, 'index'])->name('ext.opencart.product-groups.index');
    Route::get('/opencart/{store}/product-groups/{group}/edit', [OpenCartProductGroupController::class, 'edit'])->name('ext.opencart.product-groups.edit');
    Route::get('/opencart/{store}/product-groups/{group}/products', [OpenCartProductGroupController::class, 'products'])->name('ext.opencart.product-groups.products');
});

Route::middleware(['auth'])->prefix('channels')->group(function () {
    Route::post('/opencart/stores', [OpenCartSettingsController::class, 'createStore'])->name('ext.opencart.stores.store');

    Route::post('/opencart/save', [OpenCartSettingsController::class, 'save'])->name('ext.opencart.save');
    Route::delete('/opencart/{id}', [OpenCartSettingsController::class, 'destroy'])->name('ext.opencart.destroy');
    Route::post('/opencart/{store}/delete', [OpenCartSettingsController::class, 'destroyStore'])->whereNumber('store')->name('ext.opencart.stores.destroy');
    Route::post('/opencart/test', [OpenCartSettingsController::class, 'testConnection'])->name('ext.opencart.test');
    Route::post('/opencart/sync', [OpenCartSettingsController::class, 'syncNow'])->name('ext.opencart.sync');
    Route::post('/opencart/sync-date', [OpenCartSettingsController::class, 'saveSyncDate'])->name('ext.opencart.sync_date');
    Route::post('/opencart/push', [OpenCartSettingsController::class, 'pushNow'])->name('ext.opencart.push');
    Route::post('/opencart/push-qty', [OpenCartSettingsController::class, 'pushQtyNow'])->name('ext.opencart.push_qty');
    Route::post('/opencart/verify-password', [OpenCartSettingsController::class, 'verifyPassword'])->name('ext.opencart.verify_password');
    Route::post('/opencart/fetch-oc-statuses', [OpenCartSettingsController::class, 'fetchOcStatuses'])->name('ext.opencart.fetch_oc_statuses');
    Route::post('/opencart/save-status-map', [OpenCartSettingsController::class, 'saveOrderStatusMap'])->name('ext.opencart.save_status_map');
    Route::post('/opencart/save-review-settings', [OpenCartSettingsController::class, 'saveReviewSettings'])->name('ext.opencart.save_review_settings');

    Route::get('/opencart/{store}/product-groups/create', [OpenCartProductGroupController::class, 'create'])->name('ext.opencart.product-groups.create')
        // A form page is a manage surface even though it is a GET.
        ->defaults('permission_tier', 'manage');
    Route::post('/opencart/{store}/product-groups', [OpenCartProductGroupController::class, 'store'])->name('ext.opencart.product-groups.store');
    Route::put('/opencart/{store}/product-groups/{group}', [OpenCartProductGroupController::class, 'update'])->name('ext.opencart.product-groups.update');
    Route::delete('/opencart/{store}/product-groups/{group}', [OpenCartProductGroupController::class, 'destroy'])->name('ext.opencart.product-groups.destroy');
    Route::delete('/opencart/{store}/product-groups/{group}/products/{product}', [OpenCartProductGroupController::class, 'removeProduct'])->name('ext.opencart.product-groups.removeProduct');
});

Route::middleware(['auth'])->prefix('channels')->group(function () {
    Route::get('/opencart/{store}/orders', [\Extensions\OpenCart\Controllers\OpenCartOrderController::class, 'index'])->name('ext.opencart.orders.index');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/catalog/reviews', [ReviewController::class, 'index'])->name('ext.opencart.reviews.index');
    Route::get('/catalog/reviews/{id}', [ReviewController::class, 'show'])->name('ext.opencart.reviews.show')->whereNumber('id');
});

Route::middleware(['auth'])->group(function () {
    Route::post('/catalog/reviews/{id}/push', [ReviewController::class, 'pushToOpenCart'])->name('ext.opencart.reviews.push')->whereNumber('id');
    Route::post('/catalog/reviews/{id}/skip', [ReviewController::class, 'skip'])->name('ext.opencart.reviews.skip')->whereNumber('id');
    Route::post('/catalog/reviews/bulk-push', [ReviewController::class, 'bulkPush'])->name('ext.opencart.reviews.bulk_push');
    Route::post('/catalog/reviews/fetch', [ReviewController::class, 'fetch'])->name('ext.opencart.reviews.fetch');
    Route::post('/catalog/reviews/push-all', [ReviewController::class, 'pushAll'])->name('ext.opencart.reviews.push_all');
    Route::post('/catalog/reviews/delete-all', [ReviewController::class, 'deleteAll'])->name('ext.opencart.reviews.delete_all');
});

Route::middleware(['auth'])->prefix('channels')->group(function () {
    Route::get('/opencart/{store}/products/import', [\Extensions\OpenCart\Controllers\OpenCartImportController::class, 'importPage'])->whereNumber('store')->name('ext.opencart.products.import');
    Route::get('/opencart/{store}/products/search-catalog', [\Extensions\OpenCart\Controllers\OpenCartImportController::class, 'searchCatalog'])->whereNumber('store')->name('ext.opencart.products.search_catalog');
    Route::post('/opencart/{store}/products/import-one', [\Extensions\OpenCart\Controllers\OpenCartImportController::class, 'importOne'])->whereNumber('store')->name('ext.opencart.products.import_one');
    Route::post('/opencart/{store}/products/import-selected', [\Extensions\OpenCart\Controllers\OpenCartImportController::class, 'importSelected'])->whereNumber('store')->name('ext.opencart.products.import_selected');
    Route::post('/opencart/{store}/products/link-item', [\Extensions\OpenCart\Controllers\OpenCartImportController::class, 'linkItem'])->whereNumber('store')->name('ext.opencart.products.link_item');
});

Route::middleware(['auth'])->prefix('channels')->group(function () {
    Route::get('/opencart/{store?}', [\Extensions\OpenCart\Controllers\OpenCartDashboardController::class, 'show'])
        ->where('store', '[0-9]+')
        ->defaults('permission_denial', '404')
        ->name('ext.opencart.dashboard');
});

Route::middleware(['auth', ResolveOpenCartStore::class])->prefix('channels')->where(['store' => '[0-9]+', 'run' => '[0-9]+'])->group(function () {
    Route::post('/opencart/{store}/listings/bulk-edit', [\Extensions\OpenCart\Controllers\OpenCartListingBulkEditController::class, 'preview'])->name('ext.opencart.listings.bulk_edit')->defaults('permission_key', 'opencart/listing')->defaults('permission_tier', 'manage');
    Route::get('/opencart/{store}/listings/added', [\Extensions\OpenCart\Controllers\OpenCartListingBulkEditController::class, 'added'])->name('ext.opencart.listings.added')->defaults('permission_key', 'opencart/listing')->defaults('permission_tier', 'manage');
    Route::post('/opencart/{store}/listings/bulk-edit/apply', [\Extensions\OpenCart\Controllers\OpenCartListingBulkEditController::class, 'apply'])->name('ext.opencart.listings.bulk_apply')->defaults('permission_key', 'opencart/listing')->defaults('permission_tier', 'manage');
    Route::post('/opencart/{store}/listings/bulk-edit/runs/{run}/step', [\Extensions\OpenCart\Controllers\OpenCartListingBulkEditController::class, 'sendStep'])->name('ext.opencart.listings.bulk_send_step')->defaults('permission_key', 'opencart/listing')->defaults('permission_tier', 'manage');
    Route::post('/opencart/{store}/listings/bulk-edit/runs/{run}/stop', [\Extensions\OpenCart\Controllers\OpenCartListingBulkEditController::class, 'sendStop'])->name('ext.opencart.listings.bulk_send_stop')->defaults('permission_key', 'opencart/listing')->defaults('permission_tier', 'manage');
    Route::post('/opencart/{store}/settings/new-listings', [\Extensions\OpenCart\Controllers\OpenCartNewListingsController::class, 'save'])->name('ext.opencart.settings.new_listings')->defaults('permission_key', 'opencart/settings')->defaults('permission_tier', 'manage');
    Route::post('/opencart/{store}/settings/new-listings/apply', [\Extensions\OpenCart\Controllers\OpenCartNewListingsController::class, 'apply'])->name('ext.opencart.settings.new_listings_apply')->defaults('permission_key', 'opencart/settings')->defaults('permission_tier', 'manage');
});

Route::middleware(['auth', ResolveOpenCartStore::class])->prefix('channels')->where(['store' => '[0-9]+', 'productId' => '[0-9]+', 'template' => '[0-9]+'])->group(function () {
    Route::get('/opencart/{store}/listings', [OpenCartListingController::class, 'index'])->name('ext.opencart.listings.index');
    Route::post('/opencart/{store}/listings/bulk/push', [OpenCartListingController::class, 'bulkPush'])->name('ext.opencart.listings.bulk_push');
    Route::post('/opencart/{store}/listings/bulk/push-stock', [OpenCartListingController::class, 'bulkPushStock'])->name('ext.opencart.listings.bulk_push_stock');
    Route::post('/opencart/{store}/listings/bulk/push-prices', [OpenCartListingController::class, 'bulkPushPrices'])->name('ext.opencart.listings.bulk_push_prices');
    Route::get('/opencart/{store}/listings/{productId}', [OpenCartListingController::class, 'edit'])->name('ext.opencart.listings.edit');
    Route::put('/opencart/{store}/listings/{productId}', [OpenCartListingController::class, 'update'])->name('ext.opencart.listings.update');
    Route::post('/opencart/{store}/listings/{productId}/push', [OpenCartListingController::class, 'push'])->name('ext.opencart.listings.push');
    Route::post('/opencart/{store}/listings/{productId}/push-stock', [OpenCartListingController::class, 'pushStock'])->name('ext.opencart.listings.push_stock');
    Route::post('/opencart/{store}/listings/{productId}/push-price', [OpenCartListingController::class, 'pushPrice'])->name('ext.opencart.listings.push_price');
    Route::post('/opencart/{store}/listings/{productId}/catalog-change', [OpenCartListingController::class, 'catalogChangeSave'])->name('ext.opencart.listings.catalog_change_save');
    Route::post('/opencart/{store}/listings/{productId}/catalog-change/ignore', [OpenCartListingController::class, 'catalogChangeIgnore'])->name('ext.opencart.listings.catalog_change_ignore');
    Route::post('/opencart/{store}/products/remove-from-store/{productId}', [OpenCartListingController::class, 'removeFromStore'])->name('ext.opencart.products.remove_from_store');
    Route::post('/opencart/{store}/products/bulk/remove-from-store', [OpenCartListingController::class, 'bulkRemoveFromStore'])->name('ext.opencart.products.bulk_remove_from_store');
    Route::get('/opencart/{store}/products/catalog-search', [OpenCartListingController::class, 'catalogSearch'])->name('ext.opencart.products.catalog_search');
    Route::match(['get', 'post'], '/opencart/{store}/products/add-to-store/{productId}', [OpenCartListingController::class, 'addToStoreMoved'])->name('ext.opencart.products.add_to_store_moved')->defaults('permission_tier', 'view');
    Route::post('/opencart/{store}/products/add-to-store', [OpenCartListingController::class, 'addToStore'])->name('ext.opencart.products.add_to_store');

    Route::get('/opencart/{store}/description-templates', [OpenCartDescriptionTemplateController::class, 'index'])->name('ext.opencart.description-templates.index');
    Route::post('/opencart/{store}/description-templates', [OpenCartDescriptionTemplateController::class, 'store'])->name('ext.opencart.description-templates.store')->defaults('permission_tier', 'manage');
    Route::put('/opencart/{store}/description-templates/{template}', [OpenCartDescriptionTemplateController::class, 'update'])->name('ext.opencart.description-templates.update')->defaults('permission_tier', 'manage');
    Route::delete('/opencart/{store}/description-templates/{template}', [OpenCartDescriptionTemplateController::class, 'destroy'])->name('ext.opencart.description-templates.destroy')->defaults('permission_tier', 'manage');

    Route::get('/opencart/{store}/watermarks', [OpenCartWatermarkTemplateController::class, 'index'])->name('ext.opencart.watermarks.index');
    Route::get('/opencart/{store}/watermarks/preview', [OpenCartWatermarkTemplateController::class, 'preview'])->name('ext.opencart.watermarks.preview');
    Route::get('/opencart/{store}/watermarks/create', [OpenCartWatermarkTemplateController::class, 'create'])->name('ext.opencart.watermarks.create')->defaults('permission_tier', 'manage');
    Route::post('/opencart/{store}/watermarks', [OpenCartWatermarkTemplateController::class, 'store'])->name('ext.opencart.watermarks.store')->defaults('permission_tier', 'manage');
    Route::get('/opencart/{store}/watermarks/{template}/edit', [OpenCartWatermarkTemplateController::class, 'edit'])->name('ext.opencart.watermarks.edit')->defaults('permission_tier', 'manage');
    Route::put('/opencart/{store}/watermarks/{template}', [OpenCartWatermarkTemplateController::class, 'update'])->name('ext.opencart.watermarks.update')->defaults('permission_tier', 'manage');
    Route::delete('/opencart/{store}/watermarks/{template}', [OpenCartWatermarkTemplateController::class, 'destroy'])->name('ext.opencart.watermarks.destroy')->defaults('permission_tier', 'manage');
});
