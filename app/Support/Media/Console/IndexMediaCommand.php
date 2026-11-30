<?php

namespace App\Support\Media\Console;

use App\Models\MediaFile;
use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaPath;
use App\Support\Media\MediaRules;
use App\Support\Media\VideoProbe;
use Illuminate\Console\Command;
use Throwable;

/**
 * Fills the index for pictures and videos that arrived by other means than the library. A
 * picture is read with getimagesize, a video (by its extension) with VideoProbe; a file
 * whose content is not what its extension says is skipped.
 *
 * With --prune it also removes rows whose file is gone and the copies once written beside
 * each original ({stem}_thumb.{ext}), which nothing reads any more.
 */
class IndexMediaCommand extends Command
{
    protected $signature = 'media:index
        {--prune : Also remove rows whose file is gone, and the _thumb copies beside originals}
        {--force : Prune rows even when most of them would go}';

    protected $description = 'Index every picture and video in the media library that has no row yet';

    private const CHUNK = 200;

    /** Above this many, a prune that would remove most rows needs --force. */
    private const PRUNE_GUARD = 100;

    public function handle(MediaLibrary $library, VideoProbe $probe): int
    {
        if (! $library->installed()) {
            $this->error('The media table is missing: run the migrations first.');

            return self::FAILURE;
        }

        $known = array_flip(MediaFile::withoutGlobalScopes()->pluck('path')->all());
        $disk = MediaPath::disk();
        $count = 0;

        foreach ($library->pictures() as $path) {
            if (isset($known[$path])) {
                continue;
            }

            $row = MediaRules::isVideoPath($path) ? $this->video($probe, $disk->path($path)) : $this->picture($disk->path($path));
            if ($row === null) {
                continue;
            }

            $count += MediaFile::withoutGlobalScopes()->insertOrIgnore([[
                'path' => $path,
                ...$row,
                'created_at' => now(),
                'updated_at' => now(),
            ]]);
        }

        $this->line("Indexed {$count} files.");
        if ($count > 0) {
            $library->forgetListing();
        }

        if (! $this->option('prune')) {
            return self::SUCCESS;
        }

        $status = $this->pruneRows($library);
        $this->pruneThumbCopies($library);

        return $status;
    }

    /**
     * Deletes rows whose file is not on the disk, by primary key. A row whose path cannot be
     * checked stays. When most rows would go, the disk is more likely missing than the library
     * emptied, so that needs --force.
     */
    protected function pruneRows(MediaLibrary $library): int
    {
        $disk = MediaPath::disk();
        $root = MediaPath::root();
        if (! is_dir($disk->path($root)) || count((array) @scandir($disk->path($root))) <= 2) {
            $this->error('The media folder is missing, unreadable or empty, so no row can be shown to be orphaned. No row was removed.');

            return self::FAILURE;
        }

        $gone = [];
        $total = 0;
        $unchecked = 0;
        MediaFile::withoutGlobalScopes()->select(['id', 'path'])->chunkById(self::CHUNK, function ($rows) use ($disk, &$gone, &$total, &$unchecked) {
            foreach ($rows as $row) {
                $total++;
                try {
                    // A path the guard refuses cannot be judged by looking for it, so it stays.
                    if (MediaPath::readable($row->path) === null) {
                        $unchecked++;
                    } elseif (! $disk->fileExists($row->path)) {
                        $gone[] = $row->id;
                    }
                } catch (Throwable) {
                    $unchecked++;
                }
            }
        });

        if (count($gone) > self::PRUNE_GUARD && count($gone) * 2 > $total && ! $this->option('force')) {
            $this->error(count($gone)." of {$total} rows look orphaned, which is more than half. No row was removed; run again with --force if that is right.");

            return self::FAILURE;
        }

        foreach (array_chunk($gone, self::CHUNK) as $ids) {
            MediaFile::withoutGlobalScopes()->whereKey($ids)->delete();
        }
        if ($gone !== []) {
            $library->forgetListing();
        }

        $this->line('Removed '.count($gone)." rows whose file is gone, kept {$unchecked} that could not be checked.");

        return self::SUCCESS;
    }

    /**
     * Removes each {stem}_thumb.{ext} under the root whose original {stem}.{ext} is beside it.
     * A link is never followed or removed.
     */
    protected function pruneThumbCopies(MediaLibrary $library): void
    {
        $disk = MediaPath::disk();
        $removed = 0;
        $walk = function (string $absolute) use (&$walk, &$removed): void {
            foreach (@scandir($absolute) ?: [] as $name) {
                $full = $absolute.'/'.$name;
                if ($name === '.' || $name === '..' || is_link($full)) {
                    continue;
                }
                if (is_dir($full)) {
                    $walk($full);

                    continue;
                }

                $stem = pathinfo($name, PATHINFO_FILENAME);
                $extension = pathinfo($name, PATHINFO_EXTENSION);
                if (! MediaRules::isThumbCopy($name) || ! in_array(strtolower($extension), MediaRules::LISTED_EXTENSIONS, true)) {
                    continue;
                }
                $original = $absolute.'/'.mb_substr($stem, 0, -mb_strlen(MediaRules::THUMB_SUFFIX)).'.'.$extension;
                if (is_file($original) && ! is_link($original) && @unlink($full)) {
                    $removed++;
                }
            }
        };

        $root = $disk->path(MediaPath::root());
        if (is_dir($root) && ! is_link($root)) {
            $walk($root);
        }
        if ($removed > 0) {
            $library->forgetListing();
        }

        $this->line("Removed {$removed} _thumb copies.");
    }

    /** @return array{width: int, height: int, bytes: int, mime: ?string, duration_ms: null}|null */
    protected function picture(string $absolute): ?array
    {
        $info = @getimagesize($absolute);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            return null;
        }

        return ['width' => $info[0], 'height' => $info[1], 'bytes' => (int) filesize($absolute), 'mime' => $info['mime'] ?? null, 'duration_ms' => null];
    }

    /** @return array{width: null, height: null, bytes: int, mime: string, duration_ms: ?int}|null */
    protected function video(VideoProbe $probe, string $absolute): ?array
    {
        $video = $probe->probe($absolute);

        return $video === null ? null : [
            'width' => null, 'height' => null, 'bytes' => $video['bytes'], 'mime' => $video['mime'], 'duration_ms' => $video['duration_ms'],
        ];
    }
}
