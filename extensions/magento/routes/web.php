<?php

use Extensions\Magento\Controllers\MagentoDescriptionTemplateController;
use Extensions\Magento\Controllers\MagentoWatermarkTemplateController;
use Extensions\Magento\Controllers\MagentoController;
use Extensions\Magento\Controllers\MagentoDashboardController;
use Extensions\Magento\Controllers\MagentoListingController;
use Extensions\Magento\Controllers\MagentoOrderController;
use Extensions\Magento\Controllers\MagentoProductGroupController;
use Extensions\Magento\Controllers\MagentoSettingsController;
use Extensions\Magento\Http\ResolveMagentoStore;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('channels')->group(function () {
    Route::get('/magento/settings', [MagentoSettingsController::class, 'index'])->name('ext.magento.index');
    Route::post('/magento/stores', [MagentoSettingsController::class, 'createStore'])->name('ext.magento.stores.store');
    Route::get('/magento/{store?}', [MagentoDashboardController::class, 'show'])
        ->where('store', '[0-9]+')
        ->defaults('permission_denial', '404')
        ->name('ext.magento.dashboard');
});

Route::middleware(['auth', ResolveMagentoStore::class])->prefix('channels')->group(function () {
    Route::get('/magento/{store}/settings', [MagentoSettingsController::class, 'showSettings'])->whereNumber('store')->name('ext.magento.settings.show');
    Route::post('/magento/{store}/settings', [MagentoSettingsController::class, 'save'])->whereNumber('store')->name('ext.magento.save');
    Route::post('/magento/{store}/settings/test', [MagentoSettingsController::class, 'testConnection'])->whereNumber('store')->name('ext.magento.test');
    Route::post('/magento/{store}/settings/disconnect', [MagentoSettingsController::class, 'disconnect'])->whereNumber('store')->name('ext.magento.disconnect');
    Route::post('/magento/{store}/settings/fetch-categories', [MagentoSettingsController::class, 'fetchCategories'])->whereNumber('store')->name('ext.magento.fetch_categories');
    Route::post('/magento/{store}/settings/status-map', [MagentoSettingsController::class, 'saveOrderStatusMap'])->whereNumber('store')->name('ext.magento.save_status_map');
    Route::post('/magento/{store}/settings/api-log-mode', [MagentoSettingsController::class, 'setApiLogMode'])->whereNumber('store')->name('ext.magento.api_log_mode');
    Route::post('/magento/{store}/settings/sync-log-level', [MagentoSettingsController::class, 'setSyncLogLevel'])->whereNumber('store')->name('ext.magento.sync_log_level');
    Route::post('/magento/{store}/settings/clear-api-logs', [MagentoSettingsController::class, 'clearApiLogs'])->whereNumber('store')->name('ext.magento.clear_api_logs');
    Route::post('/magento/{store}/settings/clear-sync-logs', [MagentoSettingsController::class, 'clearSyncLogs'])->whereNumber('store')->name('ext.magento.clear_sync_logs');
    Route::post('/magento/{store}/delete', [MagentoSettingsController::class, 'destroyStore'])->whereNumber('store')->name('ext.magento.stores.destroy');
    Route::post('/magento/{store}/setup/{step}', [MagentoSettingsController::class, 'setupStep'])->whereNumber('store')->whereIn('step', ['categories'])->name('ext.magento.setup_step');

    Route::get('/magento/{store}/orders', [MagentoOrderController::class, 'index'])->whereNumber('store')->name('ext.magento.orders.index');
    Route::post('/magento/{store}/orders/fetch', [MagentoOrderController::class, 'fetch'])->whereNumber('store')->name('ext.magento.orders.fetch');
    Route::post('/magento/{store}/orders/fetch-runs', [MagentoOrderController::class, 'fetchRunBegin'])->name('ext.magento.orders.fetch_run_begin');
    Route::post('/magento/{store}/orders/fetch-runs/{run}/step', [MagentoOrderController::class, 'fetchRunStep'])->whereNumber('run')->name('ext.magento.orders.fetch_run_step');
    Route::post('/magento/{store}/orders/fetch-runs/{run}/stop', [MagentoOrderController::class, 'fetchRunStop'])->whereNumber('run')->name('ext.magento.orders.fetch_run_stop');
    Route::get('/magento/{store}/orders/fetch-runs/{run}', [MagentoOrderController::class, 'fetchRunState'])->whereNumber('run')->name('ext.magento.orders.fetch_run_state');
    Route::post('/magento/{store}/orders/{order}/status', [MagentoOrderController::class, 'setStatus'])->whereNumber('store')->whereNumber('order')->name('ext.magento.orders.status');
    Route::post('/magento/{store}/orders/bulk-status', [MagentoOrderController::class, 'bulkStatus'])->whereNumber('store')->name('ext.magento.orders.bulk_status');
    Route::delete('/magento/{store}/orders/{order}', [MagentoOrderController::class, 'destroy'])->whereNumber('store')->whereNumber('order')->name('ext.magento.orders.destroy');
    Route::post('/magento/{store}/orders/bulk-delete', [MagentoOrderController::class, 'bulkDelete'])->whereNumber('store')->name('ext.magento.orders.bulk_delete');

    Route::get('/magento/{store}/listings', [MagentoListingController::class, 'index'])->whereNumber('store')->name('ext.magento.listings.index');
    Route::post('/magento/{store}/listings/refresh-status', [MagentoListingController::class, 'refreshStatus'])->whereNumber('store')->name('ext.magento.listings.refresh_status');
    Route::post('/magento/{store}/listings/check', [MagentoListingController::class, 'check'])->whereNumber('store')->name('ext.magento.listings.check');
    Route::post('/magento/{store}/listings/{productId}/push-stock', [MagentoListingController::class, 'pushStock'])->whereNumber('store')->whereNumber('productId')->name('ext.magento.listings.push_stock');
    Route::post('/magento/{store}/listings/{productId}/push-price', [MagentoListingController::class, 'pushPrice'])->whereNumber('store')->whereNumber('productId')->name('ext.magento.listings.push_price');
    Route::post('/magento/{store}/listings/bulk/push', [MagentoListingController::class, 'bulkPush'])->whereNumber('store')->name('ext.magento.listings.bulk_push');
    Route::post('/magento/{store}/listings/bulk/push-stock', [MagentoListingController::class, 'bulkPushStock'])->whereNumber('store')->name('ext.magento.listings.bulk_push_stock');
    Route::post('/magento/{store}/listings/bulk/push-prices', [MagentoListingController::class, 'bulkPushPrices'])->whereNumber('store')->name('ext.magento.listings.bulk_push_prices');
    Route::post('/magento/{store}/products/{productId}/unlink', [MagentoListingController::class, 'unlink'])->whereNumber('store')->whereNumber('productId')->name('ext.magento.products.unlink');
    Route::post('/magento/{store}/products/{productId}/delete', [MagentoListingController::class, 'deleteFromStore'])->whereNumber('store')->whereNumber('productId')->name('ext.magento.products.delete');
    Route::post('/magento/{store}/products/bulk/delete', [MagentoListingController::class, 'bulkDeleteFromStore'])->whereNumber('store')->name('ext.magento.products.bulk_delete');
    Route::post('/magento/{store}/products/bulk/remove-from-store', [MagentoListingController::class, 'bulkRemoveFromStore'])->whereNumber('store')->name('ext.magento.products.bulk_remove_from_store');
    Route::post('/magento/{store}/listings/bulk-toggle', [MagentoListingController::class, 'bulkToggle'])->whereNumber('store')->name('ext.magento.listings.bulk_toggle');
    Route::get('/magento/{store}/listings/{productId}', [MagentoListingController::class, 'edit'])->whereNumber('store')->whereNumber('productId')->name('ext.magento.listings.edit');
    Route::post('/magento/{store}/listings/lists/{list}', [MagentoListingController::class, 'refreshList'])->whereNumber('store')->where('list', 'categories')->name('ext.magento.listings.refresh_list')->defaults('permission_tier', 'manage');
    Route::put('/magento/{store}/listings/{productId}', [MagentoListingController::class, 'update'])->whereNumber('store')->whereNumber('productId')->name('ext.magento.listings.update');
    Route::post('/magento/{store}/listings/{productId}/catalog-change', [MagentoListingController::class, 'catalogChangeSave'])->whereNumber('store')->whereNumber('productId')->name('ext.magento.listings.catalog_change_save');
    Route::post('/magento/{store}/listings/{productId}/catalog-change/ignore', [MagentoListingController::class, 'catalogChangeIgnore'])->whereNumber('store')->whereNumber('productId')->name('ext.magento.listings.catalog_change_ignore');
    Route::post('/magento/{store}/listings/{productId}/push', [MagentoListingController::class, 'push'])->whereNumber('store')->whereNumber('productId')->name('ext.magento.listings.push');
    Route::post('/magento/{store}/listings/{productId}/toggle', [MagentoListingController::class, 'toggle'])->whereNumber('store')->whereNumber('productId')->name('ext.magento.listings.toggle');
    Route::get('/magento/{store}/products/import', [MagentoListingController::class, 'importPage'])->whereNumber('store')->name('ext.magento.products.import');
    Route::get('/magento/{store}/products/search-catalog', [MagentoListingController::class, 'searchCatalog'])->whereNumber('store')->name('ext.magento.products.search_catalog');
    Route::post('/magento/{store}/products/import-one', [MagentoListingController::class, 'importOne'])->whereNumber('store')->name('ext.magento.products.import_one');
    Route::post('/magento/{store}/products/import-selected', [MagentoListingController::class, 'importSelected'])->whereNumber('store')->name('ext.magento.products.import_selected');
    Route::post('/magento/{store}/products/link-item', [MagentoListingController::class, 'linkItem'])->whereNumber('store')->name('ext.magento.products.link_item');
    Route::get('/magento/{store}/products/catalog-search', [MagentoListingController::class, 'catalogSearch'])->whereNumber('store')->name('ext.magento.products.catalog_search');
    Route::match(['get', 'post'], '/magento/{store}/products/add-to-store/{productId}', [MagentoListingController::class, 'addToStoreMoved'])->whereNumber('store')->whereNumber('productId')->name('ext.magento.products.add_to_store_moved')->defaults('permission_tier', 'view');
    Route::post('/magento/{store}/products/add-to-store', [MagentoListingController::class, 'addToStore'])->whereNumber('store')->name('ext.magento.products.add_to_store');
    Route::post('/magento/{store}/products/remove-from-store/{productId}', [MagentoListingController::class, 'removeFromStore'])->whereNumber('store')->whereNumber('productId')->name('ext.magento.products.remove_from_store');

    Route::get('/magento/{store}/product-groups', [MagentoProductGroupController::class, 'index'])->whereNumber('store')->name('ext.magento.product-groups.index');

    Route::get('/magento/{store}/listing-templates', [\Extensions\Magento\Controllers\MagentoListingTemplateController::class, 'index'])->whereNumber('store')->name('ext.magento.listing-templates.index');
    Route::get('/magento/{store}/listing-templates/create', [\Extensions\Magento\Controllers\MagentoListingTemplateController::class, 'create'])->whereNumber('store')->name('ext.magento.listing-templates.create')->defaults('permission_tier', 'manage');
    Route::get('/magento/{store}/listing-templates/{template}/edit', [\Extensions\Magento\Controllers\MagentoListingTemplateController::class, 'edit'])->whereNumber('store')->whereNumber('template')->name('ext.magento.listing-templates.edit');
    Route::post('/magento/{store}/listing-templates', [\Extensions\Magento\Controllers\MagentoListingTemplateController::class, 'store'])->whereNumber('store')->name('ext.magento.listing-templates.store')->defaults('permission_tier', 'manage');
    Route::put('/magento/{store}/listing-templates/{template}', [\Extensions\Magento\Controllers\MagentoListingTemplateController::class, 'update'])->whereNumber('store')->whereNumber('template')->name('ext.magento.listing-templates.update')->defaults('permission_tier', 'manage');
    Route::delete('/magento/{store}/listing-templates/{template}', [\Extensions\Magento\Controllers\MagentoListingTemplateController::class, 'destroy'])->whereNumber('store')->whereNumber('template')->name('ext.magento.listing-templates.destroy')->defaults('permission_tier', 'manage');
    Route::post('/magento/{store}/listing-templates/preview', [\Extensions\Magento\Controllers\MagentoListingTemplateController::class, 'preview'])->whereNumber('store')->name('ext.magento.listing-templates.preview')->defaults('permission_tier', 'manage');
    Route::post('/magento/{store}/listing-templates/apply', [\Extensions\Magento\Controllers\MagentoListingTemplateController::class, 'apply'])->whereNumber('store')->name('ext.magento.listing-templates.apply')->defaults('permission_tier', 'manage');
    Route::post('/magento/{store}/listing-templates/lists/{list}', [\Extensions\Magento\Controllers\MagentoListingTemplateController::class, 'refreshList'])->whereNumber('store')->where('list', 'categories')->name('ext.magento.listing-templates.refresh_list')->defaults('permission_tier', 'manage');
    Route::get('/magento/{store}/description-templates', [MagentoDescriptionTemplateController::class, 'index'])->whereNumber('store')->name('ext.magento.description-templates.index');
    Route::post('/magento/{store}/description-templates', [MagentoDescriptionTemplateController::class, 'store'])->whereNumber('store')->name('ext.magento.description-templates.store')->defaults('permission_tier', 'manage');
    Route::put('/magento/{store}/description-templates/{template}', [MagentoDescriptionTemplateController::class, 'update'])->whereNumber('store')->whereNumber('template')->name('ext.magento.description-templates.update')->defaults('permission_tier', 'manage');
    Route::delete('/magento/{store}/description-templates/{template}', [MagentoDescriptionTemplateController::class, 'destroy'])->whereNumber('store')->whereNumber('template')->name('ext.magento.description-templates.destroy')->defaults('permission_tier', 'manage');

    Route::get('/magento/{store}/listings/categories/children', [MagentoListingController::class, 'categoryChildren'])->whereNumber('store')->name('ext.magento.listings.category_children');
    Route::get('/magento/{store}/listings/categories/path', [MagentoListingController::class, 'categoryPath'])->whereNumber('store')->name('ext.magento.listings.category_path');
    Route::get('/magento/{store}/listings/categories/search', [MagentoListingController::class, 'categorySearch'])->whereNumber('store')->name('ext.magento.listings.category_search');
    Route::get('/magento/{store}/categories', [\Extensions\Magento\Controllers\MagentoCategoryController::class, 'index'])->whereNumber('store')->name('ext.magento.categories.index');
    Route::post('/magento/{store}/categories/fetch', [\Extensions\Magento\Controllers\MagentoCategoryController::class, 'fetch'])->whereNumber('store')->name('ext.magento.categories.fetch')->defaults('permission_tier', 'manage');
    Route::get('/magento/{store}/watermarks', [MagentoWatermarkTemplateController::class, 'index'])->whereNumber('store')->name('ext.magento.watermarks.index');
    Route::get('/magento/{store}/watermarks/preview', [MagentoWatermarkTemplateController::class, 'preview'])->whereNumber('store')->name('ext.magento.watermarks.preview');
    Route::get('/magento/{store}/watermarks/create', [MagentoWatermarkTemplateController::class, 'create'])->whereNumber('store')->name('ext.magento.watermarks.create')->defaults('permission_tier', 'manage');
    Route::post('/magento/{store}/watermarks', [MagentoWatermarkTemplateController::class, 'store'])->whereNumber('store')->name('ext.magento.watermarks.store')->defaults('permission_tier', 'manage');
    Route::get('/magento/{store}/watermarks/{template}/edit', [MagentoWatermarkTemplateController::class, 'edit'])->whereNumber('store')->whereNumber('template')->name('ext.magento.watermarks.edit')->defaults('permission_tier', 'manage');
    Route::put('/magento/{store}/watermarks/{template}', [MagentoWatermarkTemplateController::class, 'update'])->whereNumber('store')->whereNumber('template')->name('ext.magento.watermarks.update')->defaults('permission_tier', 'manage');
    Route::delete('/magento/{store}/watermarks/{template}', [MagentoWatermarkTemplateController::class, 'destroy'])->whereNumber('store')->whereNumber('template')->name('ext.magento.watermarks.destroy')->defaults('permission_tier', 'manage');
    Route::get('/magento/{store}/product-groups/create', [MagentoProductGroupController::class, 'create'])->whereNumber('store')->name('ext.magento.product-groups.create');
    Route::post('/magento/{store}/product-groups', [MagentoProductGroupController::class, 'store'])->whereNumber('store')->name('ext.magento.product-groups.store');
    Route::get('/magento/{store}/product-groups/{group}/edit', [MagentoProductGroupController::class, 'edit'])->whereNumber('store')->whereNumber('group')->name('ext.magento.product-groups.edit');
    Route::put('/magento/{store}/product-groups/{group}', [MagentoProductGroupController::class, 'update'])->whereNumber('store')->whereNumber('group')->name('ext.magento.product-groups.update');
    Route::delete('/magento/{store}/product-groups/{group}', [MagentoProductGroupController::class, 'destroy'])->whereNumber('store')->whereNumber('group')->name('ext.magento.product-groups.destroy');
    Route::post('/magento/{store}/product-groups/{group}/products/remove', [MagentoProductGroupController::class, 'removeProducts'])->whereNumber('store')->whereNumber('group')->name('ext.magento.product-groups.remove');
    Route::get('/magento/{store}/product-groups/{group}/products', [MagentoProductGroupController::class, 'products'])->whereNumber('store')->whereNumber('group')->name('ext.magento.product-groups.products');
    Route::get('/magento/{store}/product-groups/{group}/products/search', [MagentoProductGroupController::class, 'productSearch'])->whereNumber('store')->whereNumber('group')->name('ext.magento.product-groups.search');
});

Route::middleware(['auth', \Extensions\Magento\Http\ResolveMagentoStore::class])->prefix('channels')->where(['store' => '[0-9]+', 'run' => '[0-9]+'])->group(function () {
    Route::post('/magento/{store}/listings/bulk-edit', [\Extensions\Magento\Controllers\MagentoListingBulkEditController::class, 'preview'])->name('ext.magento.listings.bulk_edit')->defaults('permission_key', 'magento/listing')->defaults('permission_tier', 'manage');
    Route::get('/magento/{store}/listings/added', [\Extensions\Magento\Controllers\MagentoListingBulkEditController::class, 'added'])->name('ext.magento.listings.added')->defaults('permission_key', 'magento/listing')->defaults('permission_tier', 'manage');
    Route::post('/magento/{store}/listings/bulk-edit/apply', [\Extensions\Magento\Controllers\MagentoListingBulkEditController::class, 'apply'])->name('ext.magento.listings.bulk_apply')->defaults('permission_key', 'magento/listing')->defaults('permission_tier', 'manage');
    Route::post('/magento/{store}/listings/bulk-edit/runs/{run}/step', [\Extensions\Magento\Controllers\MagentoListingBulkEditController::class, 'sendStep'])->name('ext.magento.listings.bulk_send_step')->defaults('permission_key', 'magento/listing')->defaults('permission_tier', 'manage');
    Route::post('/magento/{store}/listings/bulk-edit/runs/{run}/stop', [\Extensions\Magento\Controllers\MagentoListingBulkEditController::class, 'sendStop'])->name('ext.magento.listings.bulk_send_stop')->defaults('permission_key', 'magento/listing')->defaults('permission_tier', 'manage');
    Route::post('/magento/{store}/settings/new-listings', [\Extensions\Magento\Controllers\MagentoNewListingsController::class, 'save'])->name('ext.magento.settings.new_listings')->defaults('permission_key', 'magento/settings')->defaults('permission_tier', 'manage');
    Route::post('/magento/{store}/settings/new-listings/apply', [\Extensions\Magento\Controllers\MagentoNewListingsController::class, 'apply'])->name('ext.magento.settings.new_listings_apply')->defaults('permission_key', 'magento/settings')->defaults('permission_tier', 'manage');
});
