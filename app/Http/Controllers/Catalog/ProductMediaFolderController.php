<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The folder a product's uploads land in: its brand's, made when missing, or the no-brand
 * folder. The product form asks before it opens the media library.
 */
class ProductMediaFolderController extends Controller
{
    public function __invoke(Request $request, MediaLibrary $library): JsonResponse
    {
        $this->authorize('media.upload');
        $data = $request->validate(['brand_id' => ['nullable', 'integer', 'min:1']]);

        $folder = $library->productFolder(isset($data['brand_id']) ? (int) $data['brand_id'] : null);
        $disk = MediaPath::disk();
        if (! $disk->directoryExists($folder)) {
            if ($library->isFixed($folder)) {
                $disk->makeDirectory($folder);
                $library->forgetListing();
            } else {
                $folder = $library->makeFolder(dirname($folder), basename($folder), $request->user());
            }
        }

        return response()->json(['folder' => $folder]);
    }
}
