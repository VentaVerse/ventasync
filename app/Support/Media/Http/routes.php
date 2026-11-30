<?php

use App\Support\Media\Http\MediaController;
use App\Support\Media\Http\MediaPagesController;
use App\Support\Media\Import\ImportController;
use Illuminate\Support\Facades\Route;

// The Media library page and the JSON endpoints it and every picker call, under the prefix
// and middleware config/media.php names. Each endpoint authorizes through its Gate ability too.
Route::prefix(config('media.routes.prefix'))
    ->middleware(config('media.routes.middleware'))
    ->name('media.')
    ->group(function (): void {
        Route::get('media', [MediaPagesController::class, 'index'])->name('index');

        Route::prefix('media')->group(function (): void {
            Route::middleware('throttle:media-reads')->group(function (): void {
                Route::get('browse', [MediaController::class, 'browse'])->name('browse');
                Route::get('tree', [MediaController::class, 'tree'])->name('tree');
                Route::get('usage', [MediaController::class, 'usage'])->name('usage');
            });

            Route::middleware('throttle:media-writes')->group(function (): void {
                // A folder arranges the library; it uploads nothing.
                Route::post('folders', [MediaController::class, 'folder'])->name('folders');
                Route::post('upload', [MediaController::class, 'upload'])->name('upload');
                Route::post('rename', [MediaController::class, 'rename'])->name('rename');
                Route::post('move', [MediaController::class, 'move'])->name('move');
                Route::delete('files', [MediaController::class, 'delete'])->name('delete');
                // The server fetches the address, so imports have a tighter limit of their own.
                Route::post('import', ImportController::class)->middleware('throttle:media-imports')->name('import');
            });
        });
    });
