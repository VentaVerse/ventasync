<?php

namespace App\Support\Media;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * The one guard for picture paths. Four strengths, each a superset of the one before.
 * A path is returned exactly as given, or null when refused: nothing is trimmed,
 * decoded or rewritten, and a backslash is never turned into a slash.
 */
class MediaPath
{
    /** For showing and for the cache. A path outside the root is fine. */
    public static function readable(?string $path): ?string
    {
        return static::isReadable($path) ? $path : null;
    }

    /** For the catalog's picture columns. Adds what keeps a stored value harmless. */
    public static function storable(?string $path): ?string
    {
        return static::isStorable($path) ? $path : null;
    }

    /** For the library's own writes. Adds the root, clean segments and the disk check. */
    public static function writable(?string $path, bool $onDisk = true): ?string
    {
        if (! static::isStorable($path) || str_contains($path, '\\')
            || mb_strlen($path) > MediaRules::PATH_MAX || ! static::insideRoot($path, true)) {
            return null;
        }

        return ! $onDisk || static::stayedInside($path) ? $path : null;
    }

    /**
     * For rename and move sources only, so an old name with a colon can be moved out.
     * A backslash is refused: no library-made path has one, and the disk would read it
     * as a slash while the rename itself reads it as part of the name.
     */
    public static function movable(?string $path): ?string
    {
        if (! static::isReadable($path) || str_contains($path, '\\') || ! static::insideRoot($path, false)) {
            return null;
        }

        return static::stayedInside($path) ? $path : null;
    }

    public static function isRoot(string $path): bool
    {
        return $path === static::root();
    }

    public static function root(): string
    {
        return (string) config('media.root');
    }

    public static function cacheDir(): string
    {
        return (string) config('media.cache_dir');
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config('media.disk'));
    }

    /** True when any existing segment below the disk root is a link. */
    public static function isLink(string $path): bool
    {
        $current = rtrim(static::disk()->path(''), '/');

        foreach (static::onDisk($path) as $segment) {
            if ($segment === '') {
                continue;
            }
            $current .= '/'.$segment;
            if (is_link($current)) {
                return true;
            }
            if (! file_exists($current)) {
                return false;
            }
        }

        return false;
    }

    /** @throws InvalidArgumentException */
    public static function assertConfig(): void
    {
        $root = static::root();
        $error = FolderName::check($root);
        if ($error !== null) {
            throw new InvalidArgumentException("media.root must be one folder name: {$error}");
        }

        $cache = static::cacheDir();
        if (FolderName::check($cache) !== null
            || in_array(mb_strtolower($cache), [mb_strtolower($root), 'tmp'], true)) {
            throw new InvalidArgumentException('media.cache_dir must be one folder beside the root, other than tmp');
        }

        if (config('filesystems.disks.'.config('media.disk').'.driver') !== 'local') {
            throw new InvalidArgumentException('media.disk must use the local driver');
        }
    }

    /**
     * Any \p{C} character is refused, not only control characters, because the disk layer
     * refuses the same set (zero-width, bidi, format and private-use characters among
     * them) and a path holding one could never be read. A backslash is kept and split on
     * like a slash, as the disk does.
     */
    private static function isReadable(?string $path): bool
    {
        if ($path === null || ! mb_check_encoding($path, 'UTF-8')
            || preg_match('/\p{C}/u', $path) === 1 || trim($path) === '') {
            return false;
        }

        return ! array_intersect(['.', '..'], preg_split('#[/\\\\]#', $path));
    }

    private static function isStorable(?string $path): bool
    {
        if (! static::isReadable($path) || mb_strlen($path) > MediaRules::STORED_PATH_MAX
            || in_array($path[0], ['/', '\\'], true) || str_contains($path, ':')) {
            return false;
        }

        foreach (preg_split('#[/\\\\]#', $path) as $segment) {
            if (preg_match('/^[\s\p{Z}]|[\s\p{Z}]$/u', $segment) === 1) {
                return false;
            }
        }

        return true;
    }

    /** The first segment is the root, and no segment is empty (so no trailing slash either). */
    private static function insideRoot(string $path, bool $hiddenRefused): bool
    {
        $segments = explode('/', $path);

        if ($segments[0] !== static::root() || in_array('', $segments, true)) {
            return false;
        }

        return ! $hiddenRefused || ! array_filter($segments, fn (string $segment): bool => $segment[0] === '.');
    }

    /**
     * The segments the filesystem will walk. The disk driver treats a backslash as a
     * separator, so the on-disk checks must too, while the stored value stays as given.
     *
     * @return list<string>
     */
    private static function onDisk(string $path): array
    {
        return explode('/', str_replace('\\', '/', $path));
    }

    /** Whether what exists of the path really lives inside the root, with no link on the way. */
    private static function stayedInside(string $path): bool
    {
        if (static::isLink($path)) {
            return false;
        }

        $root = realpath(static::disk()->path(static::root()));
        if ($root === false) {
            // Safe to accept: isLink() above has already walked every existing segment, and
            // with no root directory nothing below it can exist yet to point elsewhere.
            return true;
        }

        $existing = rtrim(static::disk()->path(''), '/').'/'.implode('/', static::onDisk($path));
        while (! file_exists($existing) && ! is_link($existing)) {
            $parent = dirname($existing);
            if ($parent === $existing) {
                return false;
            }
            $existing = $parent;
        }
        $real = realpath($existing);

        return $real !== false && ($real === $root || str_starts_with($real, $root.'/'));
    }
}
