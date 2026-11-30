<?php

namespace App\Support\Media;

/** The limits the media library enforces, in one place. */
class MediaRules
{
    /** A full path the library makes, root included. */
    public const PATH_MAX = 255;

    /** The catalog's picture columns. */
    public const STORED_PATH_MAX = 2048;

    public const FOLDER_NAME_MAX = 60;

    /** Levels below the root. */
    public const FOLDER_DEPTH_MAX = 8;

    /** Extension included. */
    public const FILE_NAME_MAX = 120;

    public const MAX_BYTES = 5242880;

    public const MAX_SIDE = 6000;

    public const MAX_FILES = 20;

    public const MAX_MOVE = 200;

    public const PER_PAGE = 60;

    public const TREE_TTL = 600;

    public const COPIES_PER_REQUEST = 12;

    /** The free space a store keeps on the media disk when config gives none: 1 GB. */
    public const MIN_FREE_BYTES = 1073741824;

    /** Seconds of copy making one request may spend before it shows originals instead. */
    public const COPY_SECONDS = 3.0;

    /** The extensions the library lists and a person may pick, in any case. */
    public const LISTED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    /**
     * The picture types an upload or import may be, decided by the content: image type =>
     * [the extension it is stored with, its mime].
     *
     * @var array<int, array{string, string}>
     */
    public const UPLOAD_TYPES = [
        IMAGETYPE_JPEG => ['jpg', 'image/jpeg'],
        IMAGETYPE_PNG => ['png', 'image/png'],
        IMAGETYPE_WEBP => ['webp', 'image/webp'],
    ];

    /**
     * The video types an upload may be, decided by the content: the extension it is stored
     * with => its mime. Kept apart from the picture lists, so a pictures-only place never
     * takes one.
     *
     * @var array<string, string>
     */
    public const VIDEO_TYPES = [
        'mp4' => 'video/mp4',
        'mov' => 'video/quicktime',
        'webm' => 'video/webm',
    ];

    /** The extensions the library lists as videos, in any case. */
    public const VIDEO_EXTENSIONS = ['mp4', 'mov', 'webm'];

    /** The video upload cap when the config gives none. */
    public const VIDEO_MAX_BYTES = 104857600;

    /** The most folders a search answers with. */
    public const SEARCH_FOLDERS_MAX = 50;

    /**
     * The extensions a person may choose to upload: each stored one, and jpeg for jpg.
     *
     * @return list<string>
     */
    public static function uploadExtensions(): array
    {
        $extensions = [];
        foreach (static::UPLOAD_TYPES as [$extension]) {
            $extensions[] = $extension;
            if ($extension === 'jpg') {
                $extensions[] = 'jpeg';
            }
        }

        return $extensions;
    }

    /**
     * The suffix of the small copies once written beside each original, as
     * {stem}_thumb.{ext}. Copies now live in the cache folder, so such a file is never listed,
     * and media:index --prune removes the ones whose original is beside them.
     */
    public const THUMB_SUFFIX = '_thumb';

    /** Whether a file name has the form of a copy written beside its original. */
    public static function isThumbCopy(string $path): bool
    {
        return str_ends_with(mb_strtolower(pathinfo($path, PATHINFO_FILENAME)), static::THUMB_SUFFIX);
    }

    /** Whether a path names a video by its extension, in any case. */
    public static function isVideoPath(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), static::VIDEO_EXTENSIONS, true);
    }

    public static function isVideoMime(?string $mime): bool
    {
        return $mime !== null && in_array($mime, static::VIDEO_TYPES, true);
    }

    /**
     * Whether a library path is a video: by its media_files mime when it has a row, and by
     * its extension when it has none or its row has no mime. The writer, the editor and the library all type a
     * path this way.
     */
    public static function isVideo(?string $mime, string $path): bool
    {
        // A row with no mime is typed as a path with no row is.
        return $mime === null || $mime === '' ? static::isVideoPath($path) : static::isVideoMime($mime);
    }

    /**
     * The largest video an upload may be: the smallest of the config cap and this server's
     * upload_max_filesize and post_max_size.
     */
    public static function videoMaxBytes(): int
    {
        return static::smallestVideoLimit(
            config('media.video.max_bytes', static::VIDEO_MAX_BYTES),
            (string) ini_get('upload_max_filesize'),
            (string) ini_get('post_max_size'),
        );
    }

    /** Whether this server's upload settings, not the config cap, set the video limit. */
    public static function videoServerLimited(): bool
    {
        $configured = config('media.video.max_bytes', static::VIDEO_MAX_BYTES);
        $cap = is_numeric($configured) ? max(0, (int) $configured) : 0;

        return static::videoMaxBytes() < $cap;
    }

    /**
     * The smallest of a config cap and two PHP size settings ("64M", "2G" or bytes). A
     * setting of 0 or one that cannot be read sets no limit; a cap that is not a positive
     * whole number takes no video at all.
     */
    public static function smallestVideoLimit(mixed $configured, string $uploadMax, string $postMax): int
    {
        $limit = is_numeric($configured) ? max(0, (int) $configured) : 0;
        foreach ([$uploadMax, $postMax] as $setting) {
            $bytes = trim($setting) === '' ? 0 : (int) @ini_parse_quantity($setting);
            if ($bytes > 0) {
                $limit = min($limit, $bytes);
            }
        }

        return $limit;
    }

    /** Bytes as megabytes for a message: whole when it is a whole number, else one decimal. */
    public static function megabytes(int $bytes): string
    {
        $value = $bytes / 1048576;

        return fmod($value, 1.0) === 0.0 ? (string) (int) $value : number_format($value, 1);
    }

    /** Field rules for an upload. The library checks the content, the folder and the names itself. */
    public function upload(): array
    {
        $kilobytes = (int) ceil(max(static::MAX_BYTES, static::videoMaxBytes()) / 1024);

        return [
            'file' => ['required_without:files', 'file', 'max:'.$kilobytes],
            'files' => ['array', 'max:'.static::MAX_FILES],
            'files.*' => ['file', 'max:'.$kilobytes],
            'folder' => ['required', 'string', 'max:'.static::PATH_MAX],
        ];
    }

    public function browse(): array
    {
        return [
            'folder' => ['required', 'string', 'max:'.static::PATH_MAX],
            // Bounded so the page offset stays an integer; far more pages than any library holds.
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'sort' => ['sometimes', 'in:name,newest'],
            'q' => ['sometimes', 'nullable', 'string', 'max:'.static::FILE_NAME_MAX],
        ];
    }

    /** The paths to look up. A missing list is an empty one. */
    public function usage(): array
    {
        return [
            'paths' => ['sometimes', 'array', 'max:'.static::MAX_MOVE],
            'paths.*' => ['string', 'distinct', 'max:'.static::PATH_MAX],
        ];
    }

    public function delete(): array
    {
        return [
            'paths' => ['required', 'array', 'min:1', 'max:'.static::MAX_MOVE],
            'paths.*' => ['string', 'distinct', 'max:'.static::PATH_MAX],
        ];
    }

    public function folder(): array
    {
        return [
            'parent' => ['required', 'string'],
            'name' => ['required', 'string', 'max:'.static::FOLDER_NAME_MAX],
        ];
    }

    public function move(): array
    {
        return [
            'paths' => ['required', 'array', 'min:1', 'max:'.static::MAX_MOVE],
            'paths.*' => ['string', 'distinct', 'max:'.static::PATH_MAX],
            'to' => ['required', 'string'],
        ];
    }

    public function rename(): array
    {
        return [
            'path' => ['required', 'string', 'max:'.static::PATH_MAX],
            'name' => ['required', 'string', 'max:'.static::FILE_NAME_MAX],
        ];
    }

    public function import(): array
    {
        return [
            'url' => ['required', 'string', 'max:'.static::STORED_PATH_MAX, 'url:http,https'],
            'folder' => ['required', 'string', 'max:'.static::PATH_MAX],
        ];
    }
}
