<?php

namespace App\Support\Media\Http;

use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaRules;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The media library's JSON endpoints. Each one authorizes, validates, makes one library call and
 * answers. A write that stores pictures answers with their browse entries as `files`, beside
 * the paths, so a page can show them without browsing again.
 */
class MediaController extends Controller
{
    use AuthorizesRequests;

    public function __construct(protected MediaLibrary $library) {}

    /**
     * A cached route list keeps these routes after the flag is turned off, so the flag is
     * read again on every call and an off flag answers as if the route were not there.
     */
    public function callAction($method, $parameters)
    {
        abort_unless((bool) config('media.routes.enabled'), 404);

        return parent::callAction($method, $parameters);
    }

    public function browse(Request $request): JsonResponse
    {
        $this->authorize('media.view');
        $data = $request->validate(app(MediaRules::class)->browse());

        return response()->json($this->library->browse(
            $data['folder'], (int) ($data['page'] ?? 1), $data['sort'] ?? 'name', $data['q'] ?? null,
        ));
    }

    public function tree(): JsonResponse
    {
        $this->authorize('media.view');

        return response()->json($this->library->tree());
    }

    public function usage(Request $request): JsonResponse
    {
        $this->authorize('media.view');
        $data = $request->validate(app(MediaRules::class)->usage());

        return response()->json($this->library->usage($data['paths'] ?? []));
    }

    public function folder(Request $request): JsonResponse
    {
        $this->authorize('media.edit');
        $data = $request->validate(app(MediaRules::class)->folder());

        return response()->json(['path' => $this->library->makeFolder($data['parent'], $data['name'], $request->user())]);
    }

    public function upload(Request $request): JsonResponse
    {
        $this->authorize('media.upload');
        $data = $request->validate(app(MediaRules::class)->upload());

        $files = $request->file('files') ?? ['file' => $request->file('file')];
        $paths = $this->library->upload($files, $data['folder'], $request->user());

        return response()->json(['paths' => $paths, 'files' => $this->library->describe(array_values($paths))]);
    }

    public function rename(Request $request): JsonResponse
    {
        $this->authorize('media.edit');
        $data = $request->validate(app(MediaRules::class)->rename());

        $moved = $this->library->rename($data['path'], $data['name'], $request->user());

        // `path` is where the renamed picture or folder now is, the same path when nothing changed.
        return response()->json(['moved' => $moved, 'path' => $moved[$data['path']] ?? $data['path']]);
    }

    public function move(Request $request): JsonResponse
    {
        $this->authorize('media.edit');
        $data = $request->validate(app(MediaRules::class)->move());

        return response()->json(['moved' => $this->library->move($data['paths'], $data['to'], $request->user())]);
    }

    public function delete(Request $request): JsonResponse
    {
        $this->authorize('media.delete');
        $data = $request->validate(app(MediaRules::class)->delete());

        $this->library->delete($data['paths'], $request->user());

        return response()->json(['deleted' => $data['paths']]);
    }
}
