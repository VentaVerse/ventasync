<?php

namespace Tests\Feature\Media;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class NoRawStorageUrlTest extends TestCase
{
    public function test_no_hand_built_storage_urls(): void
    {
        $offenses = [];

        foreach ([app_path('Support/Media'), resource_path('views/admin/media')] as $folder) {
            if (! is_dir($folder)) {
                continue;
            }

            foreach (File::allFiles($folder) as $file) {
                if ($file->getExtension() !== 'php' || str_replace('\\', '/', $file->getPathname()) === str_replace('\\', '/', app_path('Support/Media/MediaUrl.php'))) {
                    continue;
                }

                foreach (file($file->getPathname()) as $number => $line) {
                    if (static::buildsStorageUrl($line)) {
                        $offenses[] = str_replace(base_path().'/', '', $file->getPathname()).':'.($number + 1).' builds a storage URL by hand; use MediaUrl::for()';
                    }
                }
            }
        }

        $this->assertSame([], $offenses, implode("\n", $offenses));
    }

    public function test_the_matcher_catches_every_hand_built_form(): void
    {
        $forbidden = [
            "return 'storage/'.\$path;",
            'return "storage/{\$path}";',
            "return '/storage/'.\$path;",
            "return config('app.url').'/storage/'.\$path;",
            'return Storage::url(\$path);',
            "return Storage::disk('public')->url(\$path);",
            'return \$disk->url(\$path);',
            "return asset('storage/'.\$path);",
            'return asset("storage".\$path);',
            "return url('/storage'.\$path);",
        ];

        foreach ($forbidden as $line) {
            $this->assertTrue(static::buildsStorageUrl($line), "not caught: {$line}");
        }

        $this->assertFalse(static::buildsStorageUrl('return MediaUrl::for(\$file->path);'));
        $this->assertTrue(static::buildsStorageUrl('return \$cache->url(\$path);'));
        $this->assertTrue(static::buildsStorageUrl('return \$diskcache->url(\$path);'));
        // The cache's own url() answers with a MediaUrl, so it is not a disk URL.
        $this->assertFalse(static::buildsStorageUrl('\'thumb\' => \$this->cache->url(\$path),'));
    }

    /** The one matcher, shared by the scan and its self-test. */
    protected static function buildsStorageUrl(string $line): bool
    {
        return preg_match('/[\'"]\/?storage[\/\'"]|\/storage\/|(?<!\$this->cache)->url\(|Storage::url\(|asset\(\s*[\'"]\/?storage/', $line) === 1;
    }
}
