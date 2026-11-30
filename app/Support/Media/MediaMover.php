<?php

namespace App\Support\Media;

use App\Models\MediaFile;
use App\Support\Media\Events\MediaMoved;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Renames and moves pictures and folders. The disk and the database cannot change in
 * one step, so the whole map is written to a plan file before the first rename and the
 * plan is removed after the commit. A plan left behind by a killed request or a power
 * loss is reversed by media:recover.
 */
class MediaMover
{
    /** On the local disk. */
    public const PLAN_DIR = 'media-moves';

    /**
     * One lock for every rename, move and recovery, held with flock so the kernel drops it
     * when a process dies and a crashed move can be recovered at once.
     */
    public const LOCK_FILE = self::PLAN_DIR.'/.lock';

    /** How many moves one narrowing query of the index covers. */
    protected const INDEX_CHUNK = 100;

    public function __construct(protected MediaReferences $references, protected MediaCache $cache) {}

    /**
     * Renames a picture or a folder where it is and returns from => to, or nothing when
     * the name does not change. A picture keeps its extension.
     *
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    public function rename(string $path, string $name, ?Authenticatable $by = null): array
    {
        $this->assertInstalled();
        $this->library()->assertOutsideTransaction('rename');

        return $this->exclusively(fn (): array => $this->renameHeld($path, $name, $by));
    }

    /**
     * Moves pictures and folders into a folder and returns from => to. A path named twice
     * moves once. Every path is checked before anything moves, and any refusal refuses
     * the whole call.
     *
     * @param  list<string>  $paths
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    public function move(array $paths, string $folder, ?Authenticatable $by = null): array
    {
        $this->assertInstalled();
        $this->library()->assertOutsideTransaction('move');

        return $this->exclusively(fn (): array => $this->moveHeld($paths, $folder, $by));
    }

    /** @return array<string, string> */
    protected function renameHeld(string $path, string $name, ?Authenticatable $by): array
    {

        $library = $this->library();
        $disk = MediaPath::disk();
        $current = basename($path);

        if (MediaPath::movable($path) === null || MediaPath::isRoot($path) || $library->isFixed($path)) {
            throw ValidationException::withMessages(['path' => "{$current} cannot be renamed."]);
        }
        $isFolder = $disk->directoryExists($path);
        if (! $isFolder && ! $disk->fileExists($path)) {
            throw ValidationException::withMessages(['path' => "{$current} no longer exists."]);
        }
        if (! $isFolder && ! $library->isListed($path)) {
            throw ValidationException::withMessages(['path' => "{$current} is not a JPG, PNG or WebP image."]);
        }

        $parent = dirname($path);
        if ($isFolder) {
            $chosen = FolderName::normalize($name);
            $error = FolderName::check($chosen);
            if ($error !== null) {
                throw ValidationException::withMessages(['name' => $error]);
            }
            if ($this->takesFixedName($parent.'/'.$chosen)) {
                throw ValidationException::withMessages(['name' => "{$chosen} is the name of a fixed folder."]);
            }
            $taken = false;
        } else {
            if (trim($name) === '') {
                throw ValidationException::withMessages(['name' => 'Give the picture a name.']);
            }
            // The extension stays the file's own; a typed copy of it is dropped rather than
            // cleaned into the stem, and anything else typed after a dot is part of the stem.
            $extension = pathinfo($path, PATHINFO_EXTENSION);
            $typed = str_ends_with(mb_strtolower($name), '.'.mb_strtolower($extension)) ? $name : $name.'.'.$extension;
            $stem = $library->cleanName($typed);
            $chosen = $stem.'.'.$extension;
            $taken = isset($library->heldStems($parent, [$path])[mb_strtolower($stem)]);
        }

        $lower = mb_strtolower($chosen);
        foreach ([...$disk->directories($parent), ...$disk->files($parent)] as $sibling) {
            $taken = $taken || ($sibling !== $path && mb_strtolower(basename($sibling)) === $lower);
        }
        if ($taken) {
            throw ValidationException::withMessages(['name' => "{$chosen} already exists in that folder."]);
        }

        $to = $parent.'/'.$chosen;
        if ($to === $path) {
            return [];
        }
        if ($this->tooLong($path, $to, $isFolder)) {
            throw ValidationException::withMessages(['name' => "{$chosen} would make a path longer than ".MediaRules::PATH_MAX.' characters.']);
        }
        if (MediaPath::writable($to) === null) {
            throw ValidationException::withMessages(['path' => "{$current} cannot be renamed."]);
        }

        return $this->apply([$path => $to], $by);
    }

    /**
     * @param  list<string>  $paths
     * @return array<string, string>
     */
    protected function moveHeld(array $paths, string $folder, ?Authenticatable $by): array
    {
        if (count($paths) > MediaRules::MAX_MOVE) {
            throw ValidationException::withMessages(['paths' => 'Move at most '.MediaRules::MAX_MOVE.' pictures or folders at a time.']);
        }

        $library = $this->library();
        $disk = MediaPath::disk();
        $folderExists = $disk->directoryExists($folder);
        if (MediaPath::writable($folder) === null
            || ! ($folderExists || MediaPath::isRoot($folder) || $library->isFixed($folder))) {
            throw ValidationException::withMessages(['to' => MediaLibrary::FOLDER_GONE]);
        }

        $sources = [];
        $errors = [];
        foreach ($paths as $index => $path) {
            if (is_string($path)) {
                $sources[$path] ??= $index;
            } else {
                $errors['paths.'.$index] = ['That picture cannot be moved.'];
            }
        }

        // Names in the target, ignoring case: whole names for everything, stems for pictures,
        // since cached copies are named by stem alone.
        $names = [];
        foreach ($folderExists ? [...$disk->directories($folder), ...$disk->files($folder)] : [] as $entry) {
            $names[mb_strtolower(basename($entry))] = true;
        }
        $stems = $library->heldStems($folder);

        $plan = [];
        foreach ($sources as $path => $index) {
            $path = (string) $path;
            $name = basename($path);
            $to = $folder.'/'.$name;
            $isFolder = $disk->directoryExists($path);
            $stem = mb_strtolower(pathinfo($name, PATHINFO_FILENAME));
            $error = null;

            if (MediaPath::movable($path) === null || MediaPath::isRoot($path) || $library->isFixed($path)) {
                $error = "{$name} cannot be moved.";
            } elseif ($this->insideAnother($path, array_keys($sources))) {
                $error = "{$name} is inside another folder in this move.";
            } elseif (! $isFolder && ! $disk->fileExists($path)) {
                $error = "{$name} no longer exists.";
            } elseif (! $isFolder && ! $library->isListed($path)) {
                $error = "{$name} is not a JPG, PNG or WebP image.";
            } elseif ($isFolder && ($folder === $path || str_starts_with($folder, $path.'/'))) {
                $error = "{$name} cannot be moved into itself.";
            } elseif ($this->takesFixedName($to)) {
                $error = "{$name} is the name of a fixed folder.";
            } elseif (isset($names[mb_strtolower($name)]) || (! $isFolder && isset($stems[$stem]))) {
                $error = "{$name} already exists in that folder.";
            } elseif ($isFolder && $this->tooDeep($path, $to)) {
                $error = 'Folders go at most '.MediaRules::FOLDER_DEPTH_MAX.' levels deep.';
            } elseif ($this->tooLong($path, $to, $isFolder)) {
                $error = "{$name} would make a path longer than ".MediaRules::PATH_MAX.' characters.';
            } elseif (MediaPath::writable($to) === null) {
                $error = "{$name} cannot be moved.";
            }

            if ($error !== null) {
                $errors['paths.'.$index] = [$error];

                continue;
            }

            $plan[$path] = $to;
            $names[mb_strtolower($name)] = true;
            if (! $isFolder) {
                $stems[$stem] = true;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $this->apply($plan, $by);
    }

    /**
     * Carries out a checked plan: plan file, disk renames, then every reference and the
     * index in one transaction. A throw renames the finished moves back; the plan is kept
     * only when a file could not be put back, so the recover command can finish the job.
     *
     * @param  array<string, string>  $plan  from => to
     * @return array<string, string>
     */
    protected function apply(array $plan, ?Authenticatable $by): array
    {
        foreach ($plan as $from => $to) {
            $from = (string) $from;
            if (! is_string($to) || $from === $to || MediaPath::isRoot($from) || MediaPath::isRoot($to)
                || MediaPath::movable($from) === null || MediaPath::writable($to) === null || $this->takesFixedName($to)) {
                throw new InvalidArgumentException('Unsafe media move refused.');
            }
        }
        if ($plan === []) {
            return [];
        }

        // Once the first file moves, stopping half way is worse than finishing.
        ignore_user_abort(true);
        @set_time_limit(0);

        $plans = Storage::disk('local');
        $file = static::PLAN_DIR.'/'.Str::orderedUuid().'.json';
        $json = json_encode(['moves' => $plan], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (! $plans->put($file, $json)) {
            throw new RuntimeException('The move plan could not be written.');
        }

        $done = [];
        try {
            foreach ($plan as $from => $to) {
                $this->renameOnDisk((string) $from, $to);
                $done[(string) $from] = $to;
            }

            DB::transaction(function () use ($plan) {
                $this->references->repointMany($plan);
                $this->repointIndex($plan);
            });
        } catch (Throwable $e) {
            $back = true;
            foreach (array_reverse($done, true) as $from => $to) {
                $back = $this->putBack($to, $from) && $back;
            }
            if ($back) {
                $plans->delete($file);
            }
            $this->touched();

            throw $e;
        }

        $this->settle($plan, $file);

        $userId = $by === null ? null : (int) $by->getAuthIdentifier();
        $userName = $by === null ? null : (is_string($by->name ?? null) ? $by->name : null);
        MediaMoved::dispatch($plan, $userId, $userName);

        return $plan;
    }

    /**
     * Plans left by unfinished moves, oldest first.
     *
     * @return list<string>
     */
    public function plans(): array
    {
        $disk = Storage::disk('local');
        if (! $disk->directoryExists(static::PLAN_DIR)) {
            return [];
        }

        $files = array_values(array_filter($disk->files(static::PLAN_DIR), fn (string $file): bool => str_ends_with($file, '.json')));
        usort($files, fn (string $a, string $b): int => $disk->lastModified($a) <=> $disk->lastModified($b) ?: strcmp($a, $b));

        return $files;
    }

    /**
     * Reverses every leftover plan, oldest first, and returns file => moves reversed or the
     * reason it was not. Returns null without touching anything while a rename or move holds
     * the lock, since its plan is not leftover yet.
     *
     * @return array<string, int|Throwable>|null
     */
    public function recover(): ?array
    {
        $this->assertInstalled();

        $lock = $this->lock(false);
        if ($lock === null) {
            return null;
        }

        try {
            $results = [];
            foreach ($this->plans() as $file) {
                try {
                    $results[$file] = $this->reverse($file);
                } catch (Throwable $e) {
                    $results[$file] = $e;
                }
            }

            return $results;
        } finally {
            $this->unlock($lock);
        }
    }

    /**
     * Reverses one plan and returns how many moves it held. Reversing is right whether or
     * not the commit happened, since a repoint only matches values at the new path. A name
     * the guard no longer lets the library write, such as one with a colon, cannot be put
     * back, so that one move is finished instead.
     *
     * Every entry is checked before any file moves, so a conflict changes nothing. If a
     * rename still fails part way, the entries already home are repointed and the plan is
     * kept, so running again finishes the rest.
     *
     * A reference that already named a new path before the move is turned to the old path
     * too: the plan cannot tell it apart from one the move repointed.
     *
     * @throws RuntimeException when the plan cannot be read or an entry cannot be put back; the plan is kept
     */
    protected function reverse(string $file): int
    {
        $data = json_decode((string) Storage::disk('local')->get($file), true);
        if (! is_array($data) || ! is_array($data['moves'] ?? null)) {
            throw new RuntimeException('The plan could not be read.');
        }

        // Each step is [kind, from, to]. Going back: back, home (already there), or unlink
        // (a crash between link and unlink left both names). Going forward, for a name
        // that cannot be written back: forward, forward-home or unlink-forward.
        $steps = [];
        foreach ($data['moves'] as $from => $to) {
            $from = (string) $from;
            if (! is_string($to) || $from === $to || MediaPath::isRoot($from) || MediaPath::isRoot($to)
                || MediaPath::movable($from) === null || MediaPath::movable($to) === null) {
                throw new InvalidArgumentException('Unsafe media move refused.');
            }

            $steps[] = MediaPath::writable($from) === null
                ? $this->forwardStep($from, $to)
                : $this->backStep($from, $to);
        }

        $done = [];
        $failure = null;
        try {
            foreach (array_reverse($steps, true) as $index => [$kind, $from, $to]) {
                match ($kind) {
                    'back' => $this->putBack($to, $from) ?: throw new RuntimeException("{$to} could not be moved back to {$from}."),
                    'unlink' => @unlink(MediaPath::disk()->path($to)) ?: throw new RuntimeException("{$to} could not be removed."),
                    'forward' => $this->renameOnDisk($from, $to),
                    'unlink-forward' => @unlink(MediaPath::disk()->path($from)) ?: throw new RuntimeException("{$from} could not be removed."),
                    default => null,
                };
                $done[$index] = str_contains($kind, 'forward') ? [$from, $to] : [$to, $from];
            }
        } catch (Throwable $e) {
            $failure = $e;
        }

        // Undone last first on disk, reported in the plan's own order.
        ksort($done);
        $map = array_column($done, 1, 0);

        if ($map !== []) {
            DB::transaction(function () use ($map) {
                $this->references->repointMany($map);
                $this->repointIndex($map);
            });
        }

        if ($failure !== null) {
            foreach ($map as $from => $to) {
                $this->cache->forget((string) $from);
                $this->cache->forget($to);
            }
            $this->touched();

            throw $failure;
        }

        $this->settle($map, $file);
        MediaMoved::dispatch($map, null, null);

        return count($data['moves']);
    }

    /**
     * @return array{string, string, string}
     *
     * @throws RuntimeException when the entry cannot be put back
     */
    protected function backStep(string $from, string $to): array
    {
        $disk = MediaPath::disk();
        $at = $this->exists($to);
        $home = $this->exists($from);

        if ($at && $home && $this->sameEntry($disk->path($to), $disk->path($from))) {
            // One entry under both names: a case-only rename on a filesystem that ignores
            // case, or a file linked to its new name that was never unlinked from the old.
            return mb_strtolower($from) === mb_strtolower($to) ? ['back', $from, $to] : ['unlink', $from, $to];
        }
        if ($at && $home) {
            throw new RuntimeException("Both {$to} and {$from} exist.");
        }
        if ($at && (MediaPath::isLink($to) || MediaPath::isLink($from))) {
            throw new RuntimeException("{$to} could not be moved back to {$from}.");
        }

        return [$at ? 'back' : 'home', $from, $to];
    }

    /**
     * @return array{string, string, string}
     *
     * @throws RuntimeException when the entry cannot be finished
     */
    protected function forwardStep(string $from, string $to): array
    {
        $disk = MediaPath::disk();
        $source = $this->exists($from);
        $target = $this->exists($to);

        if ($source && $target && ! $this->sameEntry($disk->path($from), $disk->path($to))) {
            throw new RuntimeException("Both {$from} and {$to} exist.");
        }
        if ($source && $target) {
            return ['unlink-forward', $from, $to];
        }

        return [$source ? 'forward' : 'forward-home', $from, $to];
    }

    /** Forgets the copies on both sides, removes the plan and clears the cached tree. */
    protected function settle(array $moves, string $file): void
    {
        foreach ($moves as $from => $to) {
            $this->cache->forget((string) $from);
            $this->cache->forget($to);
        }
        Storage::disk('local')->delete($file);
        $this->touched();
    }

    /**
     * Follows the moves in the size index: SQL narrows, PHP decides with an exact match or
     * a folder prefix, and every row is updated by its key.
     *
     * @param  array<string, string>  $moves
     */
    protected function repointIndex(array $moves): void
    {
        $model = MediaFile::class;
        $updates = [];

        foreach (array_chunk($moves, static::INDEX_CHUNK, true) as $chunk) {
            $rows = $model::withoutGlobalScopes()->where(function ($query) use ($chunk) {
                foreach (array_keys($chunk) as $from) {
                    $from = (string) $from;
                    $query->orWhere('path', $from)
                        ->orWhereRaw("path LIKE ? ESCAPE '!'", [str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $from).'/%']);
                }
            })->get(['id', 'path']);

            foreach ($rows as $row) {
                foreach ($chunk as $from => $to) {
                    $from = (string) $from;
                    if ($row->path === $from) {
                        $updates[$row->getKey()] = $to;
                    } elseif (str_starts_with($row->path, $from.'/')) {
                        $updates[$row->getKey()] = $to.substr($row->path, strlen($from));
                    }
                }
            }
        }

        foreach ($updates as $id => $path) {
            $model::withoutGlobalScopes()->whereKey($id)->update(['path' => $path]);
        }
    }

    /** Renames one entry, never onto anything else and never through a link. */
    protected function renameOnDisk(string $from, string $to): void
    {
        $disk = MediaPath::disk();
        $source = $disk->path($from);
        $target = $disk->path($to);

        if (MediaPath::movable($from) === null || MediaPath::writable($to) === null || ! $this->exists($from)) {
            throw new RuntimeException("{$from} could not be moved.");
        }
        // On a filesystem that ignores case, a case-only rename finds itself at the target.
        if ($this->exists($to) && ! $this->sameEntry($source, $target)) {
            throw new RuntimeException("{$to} already exists.");
        }
        if (! is_dir(dirname($target))) {
            $disk->makeDirectory(dirname($to));
        }
        if (! $this->place($source, $target)) {
            throw new RuntimeException("{$from} could not be moved to {$to}.");
        }
    }

    /**
     * The last step of a rename, which never replaces anything. A file is linked to its
     * new name and then unlinked from the old, since link() fails when the name is taken
     * where rename() would overwrite. A folder keeps rename(), which cannot replace a
     * folder that has entries. rename() serves a file only for a case-only rename on a
     * filesystem that ignores case, or where hard links are not supported.
     */
    protected function place(string $source, string $target): bool
    {
        if ((is_dir($source) && ! is_link($source)) || $this->sameEntry($source, $target)) {
            return @rename($source, $target);
        }

        error_clear_last();
        if (@link($source, $target)) {
            if (@unlink($source)) {
                return true;
            }
            @unlink($target);

            return false;
        }

        $reason = (string) (error_get_last()['message'] ?? '');
        if (file_exists($target) || is_link($target) || stripos($reason, 'exists') !== false) {
            return false;
        }

        return @rename($source, $target);
    }

    /** Moves an entry back to where it was, only when it is still at the new path and nothing took the old one. */
    protected function putBack(string $to, string $from): bool
    {
        $disk = MediaPath::disk();
        $taken = $this->exists($from) && ! $this->sameEntry($disk->path($to), $disk->path($from));
        if (! $this->exists($to) || $taken || MediaPath::isLink($to) || MediaPath::isLink($from)) {
            return false;
        }
        if (! is_dir(dirname($disk->path($from)))) {
            $disk->makeDirectory(dirname($from));
        }

        return @rename($disk->path($to), $disk->path($from));
    }

    /** A file, a folder or a link at the path. */
    protected function exists(string $path): bool
    {
        $absolute = MediaPath::disk()->path($path);

        return file_exists($absolute) || is_link($absolute);
    }

    protected function sameEntry(string $a, string $b): bool
    {
        $first = @lstat($a);
        $second = @lstat($b);

        return $first !== false && $second !== false
            && $first['ino'] === $second['ino'] && $first['dev'] === $second['dev'];
    }

    /** Whether a folder at this path would take a fixed folder's name at its level, in any case. */
    protected function takesFixedName(string $path): bool
    {
        return $this->library()->isFixed($path) || $this->library()->isFixedName(dirname($path), basename($path));
    }

    /**
     * Runs the work holding the library lock, waiting for a running move or recovery.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    protected function exclusively(callable $work): mixed
    {
        $lock = $this->lock(true);

        try {
            return $work();
        } finally {
            $this->unlock($lock);
        }
    }

    /**
     * @return resource|null the held lock, or null when it is taken and $wait is false
     *
     * @throws RuntimeException
     */
    protected function lock(bool $wait)
    {
        $disk = Storage::disk('local');
        if (! $disk->directoryExists(static::PLAN_DIR)) {
            $disk->makeDirectory(static::PLAN_DIR);
        }

        $handle = @fopen($disk->path(static::LOCK_FILE), 'c');
        if ($handle === false) {
            throw new RuntimeException('The media move lock could not be opened.');
        }
        if (! flock($handle, $wait ? LOCK_EX : LOCK_EX | LOCK_NB)) {
            fclose($handle);
            if ($wait) {
                throw new RuntimeException('The media move lock could not be taken.');
            }

            return null;
        }

        return $handle;
    }

    /** @param  resource  $handle */
    protected function unlock($handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /** @param  list<int|string>  $others */
    protected function insideAnother(string $path, array $others): bool
    {
        foreach ($others as $other) {
            if (str_starts_with($path, $other.'/')) {
                return true;
            }
        }

        return false;
    }

    /** Whether the moved entry, or anything inside a moved folder, would pass PATH_MAX. */
    protected function tooLong(string $from, string $to, bool $isFolder): bool
    {
        if (mb_strlen($to) > MediaRules::PATH_MAX) {
            return true;
        }
        foreach ($isFolder ? $this->descendants($from) : [] as [$relative]) {
            if (mb_strlen($to.$relative) > MediaRules::PATH_MAX) {
                return true;
            }
        }

        return false;
    }

    /** Whether the moved folder, or a folder inside it, would sit below FOLDER_DEPTH_MAX. */
    protected function tooDeep(string $from, string $to): bool
    {
        $depth = fn (string $path): int => count(explode('/', $path)) - 1;
        if ($depth($to) > MediaRules::FOLDER_DEPTH_MAX) {
            return true;
        }
        foreach ($this->descendants($from) as [$relative, $isFolder]) {
            if ($isFolder && $depth($to.$relative) > MediaRules::FOLDER_DEPTH_MAX) {
                return true;
            }
        }

        return false;
    }

    /**
     * Everything below a folder as ['/relative/path', isFolder]. A link is listed, since it
     * moves with its folder, but never entered.
     *
     * @return list<array{string, bool}>
     */
    protected function descendants(string $folder): array
    {
        $found = [];
        $walk = function (string $absolute, string $relative) use (&$walk, &$found): void {
            foreach (@scandir($absolute) ?: [] as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $full = $absolute.'/'.$name;
                $isFolder = is_dir($full) && ! is_link($full);
                $found[] = [$relative.'/'.$name, $isFolder];
                if ($isFolder) {
                    $walk($full, $relative.'/'.$name);
                }
            }
        };
        $walk(MediaPath::disk()->path($folder), '');

        return $found;
    }

    protected function library(): MediaLibrary
    {
        return app(MediaLibrary::class);
    }

    protected function assertInstalled(): void
    {
        if (! $this->library()->installed()) {
            throw new MediaUnavailable;
        }
    }

    /** The folder tree is cached with the file list, and both change with any move. */
    protected function touched(): void
    {
        $this->library()->forgetListing();
    }
}
