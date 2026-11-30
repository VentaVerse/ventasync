<?php

namespace App\Support\Media\Import;

use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaRules;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class ImportController extends Controller
{
    use AuthorizesRequests;

    public function __construct(protected UrlImporter $importer) {}

    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('media.upload');
        $data = $request->validate(app(MediaRules::class)->import());

        $path = $this->importer->import($data['url'], $data['folder'], $request->user());

        return response()->json(['path' => $path, 'files' => app(MediaLibrary::class)->describe([$path])]);
    }
}
