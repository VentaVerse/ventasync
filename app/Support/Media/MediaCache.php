<?php

namespace App\Support\Media;

use App\Support\Media\Contracts\MediaSizes;
use GdImage;
use Illuminate\Support\Str;

/**
 * Square JPEG copies made with GD when a page asks for one: on a white background with the
 * picture centered and never cropped, or, for a small tile that must be filled edge to edge,
 * cropped to the center square (`$cover`). A copy is fresh while it is no older than its
 * original. Channel pushes and existing copies depend on these exact names and bytes.
 */
class MediaCache
{
    /** Tried in order when a size has a byte cap; the first under the cap wins. */
    protected const QUALITIES = [88, 82, 76, 70, 64, 58];

    /** A capped copy shrinks by 15% a step, but never below this side. */
    protected const MIN_CAPPED_SIDE = 300;

    /** Uncapped copies made in this request. The binding is scoped, so it resets per request. */
    protected int $made = 0;

    /** Seconds this request has spent making uncapped copies. */
    protected float $spent = 0.0;

    public function __construct(protected MediaSizes $sizes) {}

    /**
     * The copy's path on the media disk, made now when missing or stale. Null when the
     * source cannot be read safely, is not a picture, is too large to decode, or the
     * request has already made its share of uncapped copies.
     */
    public function path(string $source, string $kind = 'thumb', bool $cover = false): ?string
    {
        if (MediaPath::readable($source) === null) {
            return null;
        }
        if (str_starts_with($source, MediaPath::cacheDir().'/')) {
            return $source;
        }

        $side = $this->sizes->side($kind);
        $maxBytes = $this->sizes->maxBytes($kind);
        $absolute = $this->original($source);
        if ($absolute === null) {
            return null;
        }

        $target = static::target($source, $side, '', $cover);
        if ($this->fresh($target, $source, $maxBytes)) {
            return $target;
        }
        if (MediaPath::isLink($target)) {
            return null;
        }
        // Copies are named by side alone, so an uncapped size or an earlier, higher cap
        // may have left a fresh copy over this cap. Squeeze that copy before decoding
        // the original again.
        if ($maxBytes !== null && $this->fresh($target, $source)) {
            $bytes = $this->underCap(MediaPath::disk()->get($target), $maxBytes);
            if ($bytes !== null && $this->write($target, $bytes)) {
                return $target;
            }
        }
        if ($this->header($absolute) === null) {
            return null;
        }

        // A cold page of pictures must still return in time, so uncapped sizes fall back to
        // the original after a few, or after a few seconds of work, whichever comes first. A
        // capped size never falls back, so it is not counted.
        $budget = (float) config('media.limits.copy_seconds_per_request', MediaRules::COPY_SECONDS);
        if ($maxBytes === null) {
            if ($this->made >= MediaRules::COPIES_PER_REQUEST || $this->spent >= $budget) {
                return null;
            }
            $this->made++;
        }

        $started = microtime(true);
        try {
            $bytes = $this->squareJpeg($absolute, $side, $maxBytes, $cover);
        } finally {
            if ($maxBytes === null) {
                $this->spent += microtime(true) - $started;
            }
        }

        return $bytes !== null && $this->write($target, $bytes) ? $target : null;
    }

    /**
     * The copy's URL. Without a copy, an uncapped size shows the original instead; a
     * capped size gives null, so its caller reports the picture rather than sending
     * a file over the cap.
     */
    public function url(?string $source, string $kind = 'thumb', bool $cover = false): ?string
    {
        if (MediaPath::readable($source) === null) {
            return null;
        }

        $copy = $this->path($source, $kind, $cover);
        if ($copy !== null) {
            return MediaUrl::for($copy);
        }

        return $this->sizes->maxBytes($kind) === null ? MediaUrl::for($source) : null;
    }

    /** The URL of a fresh copy, or null. It never makes one. */
    public function existing(string $source, string $kind = 'thumb', bool $cover = false): ?string
    {
        if (MediaPath::readable($source) === null) {
            return null;
        }
        if (str_starts_with($source, MediaPath::cacheDir().'/')) {
            return MediaUrl::for($source);
        }
        if ($this->original($source) === null) {
            return null;
        }

        $target = static::target($source, $this->sizes->side($kind), '', $cover);

        return $this->fresh($target, $source, $this->sizes->maxBytes($kind)) ? MediaUrl::for($target) : null;
    }

    /** The bytes as they are when under the cap, else re-encoded under it, else null. */
    public function underCap(string $bytes, int $maxBytes): ?string
    {
        if (strlen($bytes) <= $maxBytes) {
            return $bytes;
        }
        if (! $this->decodable(@getimagesizefromstring($bytes))) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);

        return $image instanceof GdImage ? $this->encode($image, $maxBytes) : null;
    }

    /** A cropped copy carries a `c` after its size, so it never takes a whole copy's name. */
    public static function target(string $source, int $side, string $mark = '', bool $cover = false): string
    {
        $info = pathinfo($source);
        $dir = ($info['dirname'] ?? '.') === '.' ? '' : $info['dirname'].'/';
        $stamp = $mark === '' ? '' : '-w'.$mark;

        return MediaPath::cacheDir().'/'.$dir.$info['filename'].'-'.$side.'x'.$side.($cover ? 'c' : '').$stamp.'.jpg';
    }

    /** Matches every copy of one file name, marked or not, and no other stem's. */
    public static function copyPattern(string $filename): string
    {
        return '/^'.preg_quote($filename, '/').'-\d+x\d+c?(-w[0-9a-f]+)?\.jpg$/';
    }

    /** Removes the copies of a file, or the whole cache folder of a folder. */
    public function forget(string $path): void
    {
        if (MediaPath::readable($path) === null) {
            return;
        }

        $disk = MediaPath::disk();
        $folder = MediaPath::cacheDir().'/'.$path;

        if (! $disk->fileExists($path) && ($disk->directoryExists($path) || $disk->directoryExists($folder))) {
            if (! MediaPath::isLink($folder)) {
                $disk->deleteDirectory($folder);
            }

            return;
        }

        $info = pathinfo($path);
        $dir = MediaPath::cacheDir().(($info['dirname'] ?? '.') === '.' ? '' : '/'.$info['dirname']);
        if (MediaPath::isLink($dir)) {
            return;
        }

        $pattern = static::copyPattern($info['filename']);
        foreach ($disk->files($dir) as $file) {
            if (preg_match($pattern, basename($file)) === 1) {
                $disk->delete($file);
            }
        }
    }

    protected function squareJpeg(string $absolute, int $side, ?int $maxBytes, bool $cover = false): ?string
    {
        $info = $this->header($absolute);
        // No room to decode it: the page shows the original instead.
        if ($info === null || ! DecodeMemory::reserve((int) $info[0], (int) $info[1], $side * $side * 4)) {
            return null;
        }

        $image = $this->open($absolute);
        if ($image === null) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        for ($s = $side; $s >= min($side, static::MIN_CAPPED_SIDE); $s = (int) floor($s * 0.85)) {
            $canvas = imagecreatetruecolor($s, $s);
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
            if ($cover) {
                // The center square of the picture, filling the copy.
                $crop = min($width, $height);
                imagecopyresampled($canvas, $image, 0, 0, intdiv($width - $crop, 2), intdiv($height - $crop, 2), $s, $s, $crop, $crop);
            } else {
                $scale = $s / max($width, $height);
                $w = max(1, (int) round($width * $scale));
                $h = max(1, (int) round($height * $scale));
                imagecopyresampled($canvas, $image, intdiv($s - $w, 2), intdiv($s - $h, 2), 0, 0, $w, $h, $width, $height);
            }

            $out = $this->encode($canvas, $maxBytes);
            if ($out !== null || $maxBytes === null) {
                return $out;
            }
        }

        return null;
    }

    protected function encode(GdImage $image, ?int $maxBytes): ?string
    {
        imageinterlace($image, true);
        foreach (static::QUALITIES as $quality) {
            ob_start();
            imagejpeg($image, null, $quality);
            $out = (string) ob_get_clean();
            if ($maxBytes === null || strlen($out) <= $maxBytes) {
                return $out !== '' ? $out : null;
            }
        }

        return null;
    }

    /** Decodes by the type the header names, never by the extension. */
    protected function open(string $absolute): ?GdImage
    {
        $info = $this->header($absolute);
        if ($info === null) {
            return null;
        }

        $image = match ((int) $info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($absolute),
            IMAGETYPE_PNG => @imagecreatefrompng($absolute),
            IMAGETYPE_GIF => @imagecreatefromgif($absolute),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolute) : false,
            IMAGETYPE_BMP => function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($absolute) : false,
            default => false,
        };

        return $image instanceof GdImage ? $image : null;
    }

    /**
     * The picture's header, read without decoding, or null when it is not a picture or
     * holds more pixels than this host may decode.
     *
     * @return array<int|string, mixed>|null
     */
    protected function header(string $absolute): ?array
    {
        $info = @getimagesize($absolute);

        return $this->decodable($info) ? $info : null;
    }

    /** @param array<int|string, mixed>|false $info */
    protected function decodable(array|false $info): bool
    {
        if ($info === false || (int) $info[0] < 1 || (int) $info[1] < 1) {
            return false;
        }

        return (int) $info[0] * (int) $info[1] <= (int) config('media.limits.max_decode_pixels');
    }

    /**
     * The original's absolute path, or null when it is missing, reached through a link,
     * or really lives outside the disk.
     */
    protected function original(string $source): ?string
    {
        if (MediaPath::isLink($source)) {
            return null;
        }

        $disk = MediaPath::disk();
        // The disk reads a backslash as a separator, so the file it would serve is this one.
        $absolute = $disk->path(str_replace('\\', '/', $source));
        $root = realpath($disk->path(''));
        $real = realpath($absolute);

        if ($root === false || $real === false || ! is_file($real) || ! str_starts_with($real, $root.'/')) {
            return null;
        }

        return $absolute;
    }

    /** No older than its original, and within the cap when one is given. */
    protected function fresh(string $target, string $source, ?int $maxBytes = null): bool
    {
        $disk = MediaPath::disk();

        return $disk->fileExists($target) && $disk->lastModified($target) >= $disk->lastModified($source)
            && ($maxBytes === null || $disk->size($target) <= $maxBytes);
    }

    /** Written beside the target and renamed into place, so no reader sees half a copy. */
    protected function write(string $target, string $bytes): bool
    {
        $disk = MediaPath::disk();
        $temp = $target.'.tmp-'.Str::random(8);

        try {
            return $disk->put($temp, $bytes) && $disk->move($temp, $target);
        } finally {
            if ($disk->fileExists($temp)) {
                $disk->delete($temp);
            }
        }
    }
}
