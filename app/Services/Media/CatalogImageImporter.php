<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Http;
use App\Models\MediaFile;
use App\Models\User;
use App\Services\Catalog\ProductCreator;
use App\Support\Media\MediaCache;
use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaPath;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CatalogImageImporter
{
    public const MAX_BYTES = 5 * 1024 * 1024;


    public static function resolveUsing(?callable $resolver): void
    {
        \App\Support\Net\PublicAddress::resolveUsing($resolver);
    }

    public function fromUrl(string $url, string $dir): string
    {
        $url = trim($url);
        if (! preg_match('#^https?://#i', $url) || ! $this->isSafeRemoteUrl($url)) {
            throw new RuntimeException('Invalid URL.');
        }

        $contents = $this->fetch($url);
        if ($contents === false) {
            throw new RuntimeException('Unable to download image from URL.');
        }
        if (strlen($contents) > self::MAX_BYTES) {
            throw new RuntimeException('The image is larger than 5 MB.');
        }

        $pathPart = parse_url($url, PHP_URL_PATH) ?: '';
        $name = basename($pathPart) ?: ('image_' . date('Ymd_His') . '.jpg');
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $info = @getimagesizefromstring($contents);
            $ext = match ((int) ($info[2] ?? 0)) {
                IMAGETYPE_PNG => 'png',
                IMAGETYPE_WEBP => 'webp',
                default => 'jpg',
            };
            $name = pathinfo($name, PATHINFO_FILENAME) . '.' . $ext;
        }

        return $this->place($contents, $name, $ext, $dir);
    }

    public const MAX_BASE64_LENGTH = 6990508;

    public const MAX_PIXELS = 50_000_000;

    public function fromBase64(string $data, string $filename, string $dir): string
    {
        $data = trim($data);
        if (preg_match('#^data:[^,]{0,100},#i', $data, $m)) {
            $data = substr($data, strlen($m[0]));
        }
        $data = (string) preg_replace('/\s+/', '', $data);
        if ($data === '') {
            throw new RuntimeException('It is empty.');
        }
        if (strlen($data) > self::MAX_BASE64_LENGTH) {
            throw new RuntimeException('The image is larger than 5 MB.');
        }

        $bytes = base64_decode($data, true);
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('It is not valid base64 data.');
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new RuntimeException('The image is larger than 5 MB.');
        }

        $info = @getimagesizefromstring($bytes);
        $ext = match ((int) ($info[2] ?? 0)) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };
        if ($info === false || $ext === null) {
            throw new RuntimeException('It is not a JPEG, PNG or WebP image.');
        }
        if ((int) $info[0] * (int) $info[1] > self::MAX_PIXELS) {
            throw new RuntimeException('The image is larger than 50 megapixels.');
        }

        $base = pathinfo(basename(str_replace('\\', '/', $filename)), PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[^A-Za-z0-9_-]/', '_', $base), '_');
        if ($base === '') {
            $base = 'image_' . date('Ymd_His');
        }

        return $this->place($bytes, substr($base, 0, 100) . '.' . $ext, $ext, $dir);
    }

    private function place(string $contents, string $name, string $ext, string $dir): string
    {
        $library = app(MediaLibrary::class);
        $folder = $this->folder($library, $dir);

        try {
            return $library->store($contents, $library->cleanName($name), $folder, $this->person(), 'import');
        } catch (ValidationException $e) {
            throw new RuntimeException((string) (collect($e->errors())->flatten()->first() ?: 'The image could not be stored.'));
        }
    }

    /** The folder under the library root, made when missing. */
    private function folder(MediaLibrary $library, string $dir): string
    {
        $dir = trim($dir, '/');
        $disk = MediaPath::disk();
        if ($disk->directoryExists($dir)) {
            return $dir;
        }
        if ($dir === ProductCreator::NO_BRAND_FOLDER || $library->isFixed($dir)) {
            $disk->makeDirectory($dir);
            $library->forgetListing();

            return $dir;
        }

        try {
            return $library->makeFolder(dirname($dir), basename($dir), $this->person());
        } catch (ValidationException $e) {
            throw new RuntimeException((string) (collect($e->errors())->flatten()->first() ?: 'The folder could not be made.'));
        }
    }

    /** The signed-in person, never an API application: the library records people only. */
    private function person(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    /** Removes pictures this importer stored, as when the write that wanted them is refused. */
    public function discard(array $paths): void
    {
        $paths = array_values(array_filter($paths, 'is_string'));
        if ($paths === []) {
            return;
        }
        MediaPath::disk()->delete($paths);
        MediaFile::query()->whereIn('path', $paths)->delete();
        foreach ($paths as $path) {
            app(MediaCache::class)->forget($path);
        }
        app(MediaLibrary::class)->forgetListing();
    }

    public function isSafeRemoteUrl(string $url): bool
    {
        return \App\Support\Net\PublicAddress::pin($url) !== null;
    }

    public function fetch(string $url): string|false
    {
        $pin = \App\Support\Net\PublicAddress::pin($url);
        if ($pin === null || ! defined('CURLOPT_RESOLVE')) {
            return false;
        }
        $ip = str_contains($pin['ip'], ':') ? '[' . $pin['ip'] . ']' : $pin['ip'];

        try {
            $response = Http::withOptions([
                'allow_redirects' => false,
                'curl' => [CURLOPT_RESOLVE => [$pin['host'] . ':' . $pin['port'] . ':' . $ip]],
            ])->timeout(10)->get($url);
        } catch (\Throwable) {
            return false;
        }

        return $response->successful() ? $response->body() : false;
    }
}
