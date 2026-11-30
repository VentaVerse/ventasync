<?php

namespace App\Support\Media\Http;

use App\Support\Media\MediaPath;
use App\Support\Media\MediaRules;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * What `<x-media-library />` prints for one admin: the endpoints they may use, the CSRF token,
 * the limits and the media abilities they hold. An endpoint is listed only when its route is
 * mounted and the admin holds its ability, so the script never offers a tool the server would
 * refuse. Null for a guest, and while the library's routes are off, since every request would
 * then be refused.
 */
class MediaLibraryConfig
{
    public const VERSION = 1;

    /** The script and stylesheet the component prints, once they are built. */
    public const ASSETS = [
        'resources/css/media-library/media-library.css',
        'resources/js/media-library/index.js',
    ];

    /** Each endpoint the script calls: its route name and the ability it needs. */
    public const ENDPOINTS = [
        'browse' => ['media.browse', 'media.view'],
        'tree' => ['media.tree', 'media.view'],
        'usage' => ['media.usage', 'media.view'],
        'upload' => ['media.upload', 'media.upload'],
        'import' => ['media.import', 'media.upload'],
        'folder' => ['media.folders', 'media.edit'],
        'rename' => ['media.rename', 'media.edit'],
        'move' => ['media.move', 'media.edit'],
        'delete' => ['media.delete', 'media.delete'],
    ];

    /**
     * `urls` is an object even when empty, so the script reads one shape.
     *
     * @return array{version: int, token: string, root: string, urls: object, can: array<string, bool>, limits: array<string, mixed>}|null
     */
    public static function for(?Authenticatable $user): ?array
    {
        if ($user === null || ! config('media.routes.enabled') || ! Route::has('media.browse')) {
            return null;
        }

        $gate = Gate::forUser($user);
        $can = [
            'view' => $gate->allows('media.view'),
            'upload' => $gate->allows('media.upload'),
            'edit' => $gate->allows('media.edit'),
            'delete' => $gate->allows('media.delete'),
        ];

        $urls = [];
        // Without media.view no endpoint helps: the script only says the ability is needed.
        if ($can['view']) {
            foreach (self::ENDPOINTS as $endpoint => [$name, $ability]) {
                if (Route::has($name) && $gate->allows($ability)) {
                    $urls[$endpoint] = route($name);
                }
            }
        }

        return [
            'version' => self::VERSION,
            'token' => csrf_token(),
            'root' => MediaPath::root(),
            'urls' => (object) $urls,
            'can' => $can,
            'limits' => [
                'maxBytes' => MediaRules::MAX_BYTES,
                'maxSide' => MediaRules::MAX_SIDE,
                'maxFiles' => MediaRules::MAX_FILES,
                'maxPaths' => MediaRules::MAX_MOVE,
                'perPage' => MediaRules::PER_PAGE,
                'pathMax' => MediaRules::PATH_MAX,
                'folderNameMax' => MediaRules::FOLDER_NAME_MAX,
                'folderDepthMax' => MediaRules::FOLDER_DEPTH_MAX,
                'fileNameMax' => MediaRules::FILE_NAME_MAX,
                'searchMax' => MediaRules::FILE_NAME_MAX,
                'accept' => MediaRules::LISTED_EXTENSIONS,
                'uploadAccept' => MediaRules::uploadExtensions(),
                // Videos are offered only where a page asks for them (its own accept); every
                // other picker keeps to the pictures above.
                'videoAccept' => MediaRules::VIDEO_EXTENSIONS,
                'videoMaxBytes' => MediaRules::videoMaxBytes(),
                'videoServerLimited' => MediaRules::videoServerLimited(),
            ],
        ];
    }

    /** The signed-in admin the library is printed for, on the guard the routes use. */
    public static function user(): ?Authenticatable
    {
        return auth()->guard(config('media.guard'))->user();
    }

    /**
     * The asset entries to print: each one whose source exists and that the dev server or the
     * build can serve. Until the library's script is built, none, so a page still renders.
     *
     * @return list<string>
     */
    public static function assets(): array
    {
        $hot = is_file(public_path('hot'));
        $manifest = [];
        $file = public_path('build/manifest.json');
        if (! $hot && is_file($file)) {
            $decoded = json_decode((string) file_get_contents($file), true);
            $manifest = is_array($decoded) ? $decoded : [];
        }

        return array_values(array_filter(
            self::ASSETS,
            fn (string $entry): bool => is_file(base_path($entry)) && ($hot || isset($manifest[$entry])),
        ));
    }
}
