<?php

namespace App\Support\Media;

use App\Models\MediaFile;
use App\Support\Media\Contracts\BrandNames;
use App\Support\Media\Events\MediaDeleted;
use App\Support\Media\Events\MediaUploaded;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * The library's writes: folders, uploads and pictures given as bytes. Every write checks
 * the path with MediaPath, names the file from its content, and never overwrites.
 */
class MediaLibrary
{
    /** The cached listing: the tree, the file list and the folder counts. Versioned with its shape. */
    public const TREE_KEY = 'media.listing';

    /**
     * The listing's generation: every write sets a new one, so a scan that was already running
     * when a write landed can tell its listing is from before the write and does not cache it.
     */
    public const TREE_GENERATION_KEY = 'media.listing.generation';

    /** How long a request waits for another one rebuilding the listing, in seconds. */
    protected const BUILD_WAIT = 10;

    public const FOLDER_GONE = 'That folder no longer exists.';

    protected const NO_BRAND = '_no_brand_';

    /** The longest extension a stored picture gets, so a cleaned name fits with any of them. */
    protected const LONGEST_EXTENSION = 4;

    /** @var array<int, array{string, string}> image type => [extension, mime] */
    protected const TYPES = MediaRules::UPLOAD_TYPES;

    /** @var list<string> */
    protected const LISTED = [...MediaRules::LISTED_EXTENSIONS, ...MediaRules::VIDEO_EXTENSIONS];

    protected const MIMES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    protected ?bool $installed = null;

    /** @var array{tree: list<array<string, mixed>>, files: list<string>, counts: array<string, int>}|null */
    protected ?array $listing = null;

    public function __construct(protected MediaReferences $references, protected MediaCache $cache) {}

    /** Whether the media table exists. Asked once per request, since a deploy runs before its migration. */
    public function installed(): bool
    {
        return $this->installed ??= Schema::hasTable((new MediaFile)->getTable());
    }

    /** A video's length in milliseconds from its media_files row (exact path match), or null. */
    public function durationMs(string $path): ?int
    {
        if ($path === '' || ! $this->installed()) {
            return null;
        }
        foreach (MediaFile::withoutGlobalScopes()->where('path', $path)->get(['path', 'duration_ms']) as $row) {
            if ($row->path === $path && $row->duration_ms !== null) {
                return (int) $row->duration_ms;
            }
        }

        return null;
    }

    /**
     * The mime of each path that has a media_files row, matched exactly in PHP after the SQL
     * narrows it, so case folding or trailing spaces never match another path. Without the
     * media table nothing is in the library.
     *
     * @param  list<mixed>  $paths
     * @return array<string, string>
     */
    public function mimes(array $paths): array
    {
        return array_map(fn (Model $row): string => (string) $row->mime, $this->rows($paths, ['mime']));
    }

    /**
     * The media_files row of each path that has one, with these columns (path is always
     * read), in chunks of 500 and matched exactly in PHP as mimes() does. Without the media
     * table nothing is in the library.
     *
     * @param  list<mixed>  $paths
     * @param  list<string>  $columns
     * @return array<string, Model>
     */
    public function rows(array $paths, array $columns): array
    {
        $paths = array_values(array_unique(array_filter($paths, fn (mixed $path): bool => is_string($path) && $path !== '')));
        if ($paths === [] || ! $this->installed()) {
            return [];
        }

        $rows = [];
        $wanted = array_flip($paths);
        $columns = array_values(array_unique(['path', ...$columns]));
        foreach (array_chunk($paths, 500) as $chunk) {
            foreach (MediaFile::withoutGlobalScopes()->whereIn('path', $chunk)->get($columns) as $row) {
                if (isset($wanted[$row->path])) {
                    $rows[$row->path] = $row;
                }
            }
        }

        return $rows;
    }

    /**
     * Makes a folder and returns its path. A fixed parent without a directory gets one now.
     *
     * @throws ValidationException
     */
    public function makeFolder(string $parent, string $name, ?Authenticatable $by = null): string
    {
        $this->assertInstalled();

        $disk = MediaPath::disk();
        $parentIsFixed = $this->isFixed($parent);
        if (MediaPath::writable($parent) === null
            || ! (MediaPath::isRoot($parent) || $parentIsFixed || $disk->directoryExists($parent))) {
            throw ValidationException::withMessages(['name' => static::FOLDER_GONE]);
        }

        $name = FolderName::normalize($name);
        $error = FolderName::check($name);
        if ($error !== null) {
            throw ValidationException::withMessages(['name' => $error]);
        }

        $lower = mb_strtolower($name);
        if ($this->isFixedName($parent, $name)) {
            throw ValidationException::withMessages(['name' => "{$name} is the name of a fixed folder."]);
        }

        if ($disk->directoryExists($parent)) {
            foreach ([...$disk->directories($parent), ...$disk->files($parent)] as $sibling) {
                if (mb_strtolower(basename($sibling)) === $lower) {
                    throw ValidationException::withMessages(['name' => "A folder named {$name} already exists here."]);
                }
            }
        }

        $path = $parent.'/'.$name;
        if (count(explode('/', $path)) - 1 > MediaRules::FOLDER_DEPTH_MAX) {
            throw ValidationException::withMessages(['name' => 'Folders go at most '.MediaRules::FOLDER_DEPTH_MAX.' levels deep.']);
        }
        if (mb_strlen($path) > MediaRules::PATH_MAX) {
            throw ValidationException::withMessages(['name' => 'That folder would make a path longer than '.MediaRules::PATH_MAX.' characters.']);
        }
        if (MediaPath::writable($path) === null) {
            throw ValidationException::withMessages(['name' => static::FOLDER_GONE]);
        }

        if (! $disk->makeDirectory($path) || ! $disk->directoryExists($path)) {
            throw new RuntimeException("The folder {$path} could not be made.");
        }
        $this->touched();

        return $path;
    }

    /**
     * Renames a picture or a folder in place and returns from => to.
     *
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    public function rename(string $path, string $name, ?Authenticatable $by = null): array
    {
        return app(MediaMover::class)->rename($path, $name, $by);
    }

    /**
     * Moves pictures and folders into a folder and returns from => to.
     *
     * @param  list<string>  $paths
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    public function move(array $paths, string $folder, ?Authenticatable $by = null): array
    {
        return app(MediaMover::class)->move($paths, $folder, $by);
    }

    /**
     * Stores uploaded pictures, and at most one video, in an existing or fixed folder and
     * returns their paths. Every file is checked before any is stored. A refusal is keyed
     * files.N, or by the array's own key when it is a string, so a single-file form can pass
     * ['file' => $file].
     *
     * Each file's size is checked from the disk before any of its bytes is read, against the
     * larger of the picture and video caps. Then its content decides: a video goes through
     * VideoProbe and the video cap, anything else through every picture check. The client's
     * name is used only for the stem; its extension and Content-Type are never read.
     *
     * @param  array<int|string, UploadedFile>  $files
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function upload(array $files, string $folder, ?Authenticatable $by = null): array
    {
        $this->assertInstalled();

        if (count($files) > MediaRules::MAX_FILES) {
            throw ValidationException::withMessages(['files' => 'Upload at most '.MediaRules::MAX_FILES.' pictures at a time.']);
        }
        $this->assertFolder($folder);

        $videoCap = MediaRules::videoMaxBytes();
        $cap = max(MediaRules::MAX_BYTES, $videoCap);
        $checked = [];
        $hasVideo = false;
        foreach ($files as $key => $file) {
            $field = is_int($key) ? "files.{$key}" : $key;
            $name = $file instanceof UploadedFile ? $file->getClientOriginalName() : 'The file';
            $absolute = $file instanceof UploadedFile && $file->isValid() ? $file->getRealPath() : false;
            $size = $absolute === false ? false : @filesize($absolute);
            if ($size !== false && $size > $cap) {
                throw ValidationException::withMessages([$field => "{$name} is larger than ".MediaRules::megabytes($cap).' MB.']);
            }

            $video = $size === false ? null : $this->videoProbe()->probe($absolute);
            if ($video !== null) {
                if ($video['bytes'] > $videoCap) {
                    throw ValidationException::withMessages([$field => "{$name} is larger than ".MediaRules::megabytes($videoCap).' MB.']);
                }
                if ($hasVideo) {
                    throw ValidationException::withMessages([$field => 'Upload one video at a time.']);
                }
                $hasVideo = true;
                $checked[] = [$absolute, $name, $video, $field];

                continue;
            }

            $info = $absolute === false ? false : @getimagesize($absolute);
            if ($info === false && $this->meantAsVideo($file, $name)) {
                throw ValidationException::withMessages([$field => "{$name} is not an MP4, MOV or WebM video."]);
            }
            $checked[] = [$absolute, $name, $this->checkPicture($info, $size === false ? null : $size, $name, $field), $field];
        }

        return $checked === [] ? [] : $this->persist($checked, $folder, $by, 'upload');
    }

    /**
     * Whether a refused file was meant as a video, by its client name or type. This only
     * picks the words of the refusal: the type of what is stored comes from the bytes.
     */
    protected function meantAsVideo(mixed $file, string $name): bool
    {
        $type = $file instanceof UploadedFile ? strtolower((string) $file->getClientMimeType()) : '';

        return MediaRules::isVideoPath($name) || str_starts_with($type, 'video/');
    }

    protected function videoProbe(): VideoProbe
    {
        return app(VideoProbe::class);
    }

    /**
     * Stores one picture given as bytes, from any caller other than a form, under the same
     * checks, names and event as an upload. A refusal of the content is keyed bytes.
     *
     * @throws ValidationException
     */
    public function store(string $bytes, string $name, string $folder, ?Authenticatable $by = null, string $source = 'upload'): string
    {
        $this->assertInstalled();
        $this->assertFolder($folder);

        $type = $this->checkPicture(@getimagesizefromstring($bytes), strlen($bytes), $name, 'bytes');

        return $this->persist([[$bytes, $name, $type, 'bytes']], $folder, $by, $source, true)[0];
    }

    /**
     * Uploads a product's pictures into its product folder. This is the one write that
     * may make the brand's folder on the way. $brand is whatever the app's BrandNames
     * binding reads a name from: a model, a key, or null for none.
     *
     * @param  array<int|string, UploadedFile>  $files
     * @return list<string>
     */
    public function uploadForProduct(array $files, mixed $brand, ?Authenticatable $by = null): array
    {
        $this->assertInstalled();

        $folder = $this->productFolder($brand);
        if (! $this->isFixed($folder) && ! MediaPath::disk()->directoryExists($folder)) {
            $this->makeFolder(dirname($folder), basename($folder), $by);
        }

        return $this->upload($files, $folder, $by);
    }

    /** Where a product's pictures go. Reads only: the folder may not exist yet. */
    public function productFolder(mixed $brand): string
    {
        $root = MediaPath::root();
        $mode = (string) config('media.product_folder');

        if ($mode !== 'brand') {
            return $root.'/'.$mode;
        }

        $name = $brand === null ? '' : trim((string) app(BrandNames::class)->name($brand));
        if ($name === '') {
            return $root.'/'.static::NO_BRAND;
        }

        $slug = Str::slug($name);
        $wanted = array_filter([mb_strtolower($name), $slug], fn (string $value): bool => $value !== '');
        $disk = MediaPath::disk();
        if ($disk->directoryExists($root)) {
            foreach ($disk->directories($root) as $child) {
                if (in_array(mb_strtolower(basename($child)), $wanted, true)) {
                    return $child;
                }
            }
        }

        return $root.'/'.($slug === '' ? static::NO_BRAND : $slug);
    }

    /**
     * The stem a file is stored under, without its extension, which comes from the content.
     * This is the only copy of the rule; rename uses it too.
     */
    public function cleanName(string $originalName): string
    {
        $parts = preg_split('#[/\\\\]#', $originalName);
        $base = (string) end($parts);
        $dot = strrpos($base, '.');
        $stem = $dot === false || $dot === 0 ? $base : substr($base, 0, $dot);

        if (! mb_check_encoding($stem, 'UTF-8')) {
            $stem = mb_convert_encoding($stem, 'UTF-8', 'UTF-8');
        }

        // Only the extension taken from the content keeps a dot: some servers run any
        // file with a '.php.' segment, so 'shell.php.jpg' must not keep its inner dots.
        $stem = (string) preg_replace('/[^\pL\pN _,()&\'-]+/u', '-', $stem);
        $stem = (string) preg_replace('/-{2,}/', '-', $stem);
        $stem = $this->trimStem((string) preg_replace('/^[^\pL\pN]+/u', '', $stem));
        if ($stem === '') {
            $stem = 'image';
        }

        if (config('media.slug_names')) {
            $stem = Str::slug($stem);
            if ($stem === '') {
                $stem = 'image';
            }
        }

        // A stored name never takes the form of a copy beside its original, which is not listed.
        if (MediaRules::isThumbCopy($stem.'.jpg')) {
            $stem = mb_substr($stem, 0, -mb_strlen(MediaRules::THUMB_SUFFIX)).'-thumb';
        }

        $limit = MediaRules::FILE_NAME_MAX - 1 - static::LONGEST_EXTENSION;
        if (mb_strlen($stem) > $limit) {
            $stem = $this->trimStem(mb_substr($stem, 0, $limit));
        }

        return $stem;
    }

    /**
     * One page of a folder, or of a search across the whole root. Reads only: a missing
     * size is read from the file's header and never saved, and the folder is never made.
     * Each folder carries `count`, the pictures inside it at any depth, from the cached listing.
     * A search also gives, on its first page only, at most SEARCH_FOLDERS_MAX folders under the
     * root whose own name matches, and `foldersMore` says whether more matched. `page` is the
     * page given, even past the end, and `lastPage` the last page there is, at least 1.
     *
     * @return array{folders: list<array{path: string, name: string, count: int}>, foldersMore: bool, files: list<array<string, mixed>>, total: int, page: int, lastPage: int}
     *
     * @throws NotFoundHttpException
     */
    public function browse(string $folder, int $page = 1, string $sort = 'name', ?string $search = null): array
    {
        $disk = MediaPath::disk();
        $exists = MediaPath::writable($folder) !== null && $disk->directoryExists($folder);
        $fixed = MediaPath::writable($folder) !== null && ($this->isFixed($folder) || MediaPath::isRoot($folder));
        if (! $exists && ! $fixed) {
            throw new NotFoundHttpException(static::FOLDER_GONE);
        }

        $searching = $search !== null && trim($search) !== '';
        $folders = [];
        $foldersMore = false;
        $page = max(1, $page);
        $counts = $this->listing()['counts'];
        if ($searching) {
            $needle = mb_strtolower(trim($search));
            // The file list is cached, so a hit deleted since by other means is dropped here.
            $paths = array_values(array_filter(
                $this->listing()['files'],
                fn (string $path): bool => str_contains(mb_strtolower(basename($path)), $needle) && is_file($disk->path($path)),
            ));
            if ($page === 1) {
                [$folders, $foldersMore] = $this->foldersNamed($needle);
            }
        } else {
            $paths = $exists ? array_values(array_filter($this->entries($folder, false), fn (string $path): bool => $this->isListed($path))) : [];
            foreach ($exists ? $this->entries($folder, true) : [] as $directory) {
                if (! str_starts_with(basename($directory), '.')) {
                    $folders[] = ['path' => $directory, 'name' => basename($directory)];
                }
            }
            usort($folders, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        }
        foreach ($folders as $index => $found) {
            $folders[$index]['count'] = $counts[$found['path']] ?? 0;
        }

        if ($sort === 'newest') {
            $times = [];
            foreach ($paths as $path) {
                $time = @filemtime($disk->path($path));
                if ($time !== false) {
                    $times[$path] = $time;
                }
            }
            $paths = array_keys($times);
            usort($paths, fn (string $a, string $b): int => $times[$b] <=> $times[$a] ?: strnatcasecmp(basename($a), basename($b)));
        } else {
            usort($paths, fn (string $a, string $b): int => strnatcasecmp(basename($a), basename($b)));
        }

        $total = count($paths);
        $slice = array_slice($paths, ($page - 1) * MediaRules::PER_PAGE, MediaRules::PER_PAGE);

        return [
            'folders' => $folders,
            'foldersMore' => $foldersMore,
            'files' => $this->items($slice),
            'total' => $total,
            'page' => $page,
            'lastPage' => max(1, (int) ceil($total / MediaRules::PER_PAGE)),
        ];
    }

    /**
     * The folders under the root whose own name holds the lowercased needle, in tree order: at
     * most SEARCH_FOLDERS_MAX, and whether more matched. A folder removed since the listing was
     * cached is dropped, as a file hit is.
     *
     * @return array{list<array{path: string, name: string}>, bool}
     */
    protected function foldersNamed(string $needle): array
    {
        $disk = MediaPath::disk();
        $found = [];
        $more = false;
        $walk = function (array $nodes) use (&$walk, &$found, &$more, $needle, $disk): void {
            foreach ($nodes as $node) {
                if ($more) {
                    return;
                }
                if (! MediaPath::isRoot($node['path']) && str_contains(mb_strtolower($node['name']), $needle)
                    && (is_dir($disk->path($node['path'])) || $this->isFixed($node['path']))) {
                    if (count($found) === MediaRules::SEARCH_FOLDERS_MAX) {
                        $more = true;

                        return;
                    }
                    $found[] = ['path' => $node['path'], 'name' => $node['name']];
                }
                $walk($node['children']);
            }
        };
        $walk($this->listing()['tree']);

        return [$found, $more];
    }

    /**
     * The folders under the root as nested ['path', 'name', 'count', 'fixed', 'children'],
     * with fixed folders listed before their directory exists. `count` is the pictures inside
     * at any depth; `fixed` marks the root and the fixed folders, which cannot be renamed,
     * moved or deleted. Shares its cache with the file list.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(): array
    {
        $counts = $this->listing()['counts'];
        $decorate = function (array $nodes) use (&$decorate, $counts): array {
            $out = [];
            foreach ($nodes as $node) {
                $out[] = [
                    'path' => $node['path'],
                    'name' => $node['name'],
                    'count' => $counts[$node['path']] ?? 0,
                    'fixed' => MediaPath::isRoot($node['path']) || $this->isFixed($node['path']),
                    'children' => $decorate($node['children']),
                ];
            }

            return $out;
        };

        return $decorate($this->listing()['tree']);
    }

    /**
     * What is used, by path, for the paths that may be shown: the total and the one kind as
     * the browse answer's usedBy gives them, and `uses`, each kind with its count.
     *
     * @param  list<string>  $paths
     * @return array<string, array{total: int, label: ?string, uses: list<array{label: string, count: int}>}>
     */
    public function usage(array $paths): array
    {
        return $this->references->details($this->readable($paths));
    }

    /**
     * The browse answer's entry for each stored picture, in order. A path that is not a
     * listed picture on the disk is left out.
     *
     * @param  list<string>  $paths
     * @return list<array<string, mixed>>
     */
    public function describe(array $paths): array
    {
        return $this->items(array_values(array_filter(
            $this->readable($paths),
            fn (string $path): bool => $this->isListed($path),
        )));
    }

    /**
     * How many pictures and videos in a folder, at any depth, nothing uses, out of how many.
     * A use is every counting source, an app's own included; a past order line is a record,
     * not a use. Null when the folder is not there, so a page can leave its panel out.
     *
     * @return array{count: int, total: int, path: string}|null
     */
    public function unused(string $folder): ?array
    {
        if (MediaPath::writable($folder) === null || ! MediaPath::disk()->directoryExists($folder)) {
            return null;
        }

        $files = array_values(array_filter(
            $this->listing()['files'],
            fn (string $path): bool => str_starts_with($path, $folder.'/'),
        ));
        $used = 0;
        foreach (array_chunk($files, 500) as $chunk) {
            foreach ($this->references->usage($chunk) as $use) {
                $used += $use['total'] > 0 ? 1 : 0;
            }
        }

        return ['count' => count($files) - $used, 'total' => count($files), 'path' => $folder];
    }

    /**
     * @param  list<string>  $paths
     * @return list<string>
     */
    protected function readable(array $paths): array
    {
        return array_values(array_filter($paths, fn ($path): bool => is_string($path) && MediaPath::readable($path) !== null));
    }

    /**
     * Deletes pictures and empty folders. Every path is checked before anything is deleted.
     * Pictures a counting source uses are held back, the rest are deleted, and then
     * MediaInUse reports the ones held back.
     *
     * @param  list<string>  $paths
     *
     * @throws ValidationException
     * @throws MediaInUse
     */
    public function delete(array $paths, ?Authenticatable $by = null): void
    {
        $this->assertInstalled();
        $this->assertOutsideTransaction('delete');

        $disk = MediaPath::disk();
        $targets = [];
        foreach ($paths as $index => $path) {
            $targets[$path] ??= $index;
        }

        $errors = [];
        $files = [];
        $folders = [];
        foreach ($targets as $path => $index) {
            $path = (string) $path;
            $name = basename($path);
            $error = null;

            if (MediaPath::writable($path, true) === null || MediaPath::isRoot($path) || $this->isFixed($path)) {
                $error = "{$name} cannot be deleted.";
            } elseif (collect(array_keys($targets))->contains(fn ($other): bool => str_starts_with($path, $other.'/'))) {
                $error = "{$name} is inside another folder in this delete.";
            } elseif ($disk->directoryExists($path)) {
                if ($this->hasEntries($path)) {
                    $error = "{$name} is not empty.";
                } else {
                    $folders[] = $path;
                }
            } elseif (! $disk->fileExists($path)) {
                $error = "{$name} no longer exists.";
            } elseif (! $this->isListed($path)) {
                $error = "{$name} is not a JPG, PNG or WebP image.";
            } else {
                $files[] = $path;
            }

            if ($error !== null) {
                $errors['paths.'.$index] = [$error];
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // Use is read before the transaction and not locked: a picture adopted in this window is accepted.
        $usage = $this->references->details($files);
        $held = array_filter($usage, fn (array $use): bool => $use['total'] > 0);
        $free = array_values(array_diff($files, array_keys($held)));

        $deleted = $free;
        $notEmpty = [];

        try {
            if ($free !== []) {
                DB::transaction(function () use ($free) {
                    $model = MediaFile::class;
                    foreach ($model::withoutGlobalScopes()->whereIn('path', $free)->get(['id', 'path']) as $row) {
                        if (in_array($row->path, $free, true)) {
                            $model::withoutGlobalScopes()->whereKey($row->getKey())->delete();
                        }
                    }
                });
            }

            // After the commit, so a failed unlink leaves an orphan file and never a gone file with a restored row.
            foreach ($free as $path) {
                $this->cache->forget($path);
                @$disk->delete($path);
            }
            foreach ($folders as $path) {
                if ($this->removeFolder($path)) {
                    $this->cache->forget($path);
                    $deleted[] = $path;
                } else {
                    $notEmpty[$path] = $targets[$path];
                }
            }
        } finally {
            $this->touched();
        }

        if ($deleted !== []) {
            $userId = $by === null ? null : (int) $by->getAuthIdentifier();
            $userName = $by === null ? null : (is_string($by->name ?? null) ? $by->name : null);
            MediaDeleted::dispatch($deleted, $userId, $userName);
        }

        if ($held !== []) {
            throw new MediaInUse($held, $deleted);
        }
        if ($notEmpty !== []) {
            throw ValidationException::withMessages(array_combine(
                array_map(fn (int $index): string => 'paths.'.$index, array_values($notEmpty)),
                array_map(fn (string $path): array => [basename($path).' is not empty.'], array_keys($notEmpty)),
            ));
        }
    }

    /**
     * Removes a folder with rmdir, which fails on a folder that is not empty, so a file
     * added after the check is never destroyed. Never recursive.
     */
    protected function removeFolder(string $path): bool
    {
        $absolute = MediaPath::disk()->path($path);

        return is_link($absolute) ? false : @rmdir($absolute);
    }

    /** True when the folder holds anything at all: a file, a folder, a hidden entry or a link. */
    protected function hasEntries(string $folder): bool
    {
        $names = scandir(MediaPath::disk()->path($folder));

        return $names === false || count(array_diff($names, ['.', '..'])) > 0;
    }

    /** The number of move plans waiting for the move command. */
    public function pendingMoves(): int
    {
        return count(app(MediaMover::class)->plans());
    }

    /**
     * Every listed picture under the root, read from the disk now.
     *
     * @return list<string>
     */
    public function pictures(): array
    {
        return $this->scan()['files'];
    }

    /**
     * The cached listing, read once per request. When it is missing, one request rebuilds it
     * under a lock while the others wait for that one, so a write never sends every open
     * library to scan the disk at once. A request that waits too long scans for itself.
     *
     * @return array{tree: list<array<string, mixed>>, files: list<string>, counts: array<string, int>}
     */
    protected function listing(): array
    {
        if ($this->listing !== null) {
            return $this->listing;
        }

        $cached = $this->cachedListing();
        if ($cached === null) {
            if (Cache::getStore() instanceof LockProvider) {
                try {
                    $cached = Cache::lock(static::TREE_KEY.':build', 60)
                        ->block(static::BUILD_WAIT, fn (): array => $this->cachedListing() ?? $this->rebuild());
                } catch (LockTimeoutException) {
                    $cached = $this->scan();
                }
            } else {
                $cached = $this->rebuild();
            }
        }

        return $this->listing = $cached;
    }

    /** @return array{tree: list<array<string, mixed>>, files: list<string>, counts: array<string, int>}|null */
    protected function cachedListing(): ?array
    {
        $cached = Cache::get(static::TREE_KEY);

        return is_array($cached) && isset($cached['tree'], $cached['files'], $cached['counts']) ? $cached : null;
    }

    /**
     * Scans and caches the listing, unless a write set a new generation while the scan ran: that
     * listing may be from before the write, so this request uses it and the next one scans again.
     * The generation is read again after the put too, so a write that lands between the check
     * and the put still leaves no stale listing behind.
     *
     * @return array{tree: list<array<string, mixed>>, files: list<string>, counts: array<string, int>}
     */
    protected function rebuild(): array
    {
        $generation = Cache::get(static::TREE_GENERATION_KEY);
        $listing = $this->scan();
        if (Cache::get(static::TREE_GENERATION_KEY) !== $generation) {
            return $listing;
        }

        Cache::put(static::TREE_KEY, $listing, MediaRules::TREE_TTL);
        if (Cache::get(static::TREE_GENERATION_KEY) !== $generation) {
            Cache::forget(static::TREE_KEY);
        }

        return $listing;
    }

    /**
     * Forgets the cached listing, in this request and for the next ones, and sets a new
     * generation so a scan already running does not cache what it read. Every library write calls it.
     */
    public function forgetListing(): void
    {
        $this->listing = null;
        Cache::forever(static::TREE_GENERATION_KEY, bin2hex(random_bytes(8)));
        Cache::forget(static::TREE_KEY);
    }

    /**
     * Reads the disk: the tree with every level in natural order, the listed pictures, and the
     * pictures inside each folder at any depth, the root included.
     *
     * @return array{tree: list<array<string, mixed>>, files: list<string>, counts: array<string, int>}
     */
    protected function scan(): array
    {
        $disk = MediaPath::disk();
        $root = MediaPath::root();
        $files = [];
        $walk = function (string $folder) use (&$walk, &$files): array {
            foreach ($this->entries($folder, false) as $file) {
                if ($this->isListed($file)) {
                    $files[] = $file;
                }
            }

            $children = [];
            foreach ($this->entries($folder, true) as $directory) {
                if (! str_starts_with(basename($directory), '.')) {
                    $children[basename($directory)] = ['path' => $directory, 'name' => basename($directory), 'children' => $walk($directory)];
                }
            }
            uasort($children, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

            return array_values($children);
        };

        $children = [];
        foreach ($disk->directoryExists($root) ? $walk($root) : [] as $child) {
            $children[$child['name']] = $child;
        }
        foreach ($this->fixedNames() as $name) {
            $children[$name] ??= ['path' => $root.'/'.$name, 'name' => $name, 'children' => []];
        }
        uasort($children, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        sort($files);

        $counts = [];
        foreach ($files as $file) {
            $folder = dirname($file);
            while ($folder !== '.' && $folder !== '' && $folder !== '/') {
                $counts[$folder] = ($counts[$folder] ?? 0) + 1;
                $folder = dirname($folder);
            }
        }

        return ['tree' => [['path' => $root, 'name' => $root, 'children' => array_values($children)]], 'files' => $files, 'counts' => $counts];
    }

    /**
     * The files or folders directly inside a folder, as paths. A link is skipped and
     * never followed, so a listing cannot reach outside the root or fail on one. A name
     * the disk cannot address is skipped too: one the path guard refuses, or one with a
     * backslash, which the disk would read as a slash and so as another file.
     *
     * @return list<string>
     */
    protected function entries(string $folder, bool $directories): array
    {
        $absolute = MediaPath::disk()->path($folder);
        $names = is_dir($absolute) ? scandir($absolute) : false;
        $found = [];
        foreach ($names === false ? [] : $names as $name) {
            $full = $absolute.'/'.$name;
            if ($name === '.' || $name === '..' || str_contains($name, '\\')
                || MediaPath::readable($folder.'/'.$name) === null || is_link($full) || is_dir($full) !== $directories) {
                continue;
            }
            $found[] = $folder.'/'.$name;
        }

        return $found;
    }

    /**
     * A picture or video a person may pick: a listed extension in any case, no leading dot,
     * and not a copy written beside its original.
     */
    public function isListed(string $path): bool
    {
        return ! str_starts_with(basename($path), '.')
            && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), static::LISTED, true)
            && ! MediaRules::isThumbCopy($path);
    }

    /**
     * Each item also carries `type` (image or video), `mime`, `durationMs`, a video's
     * length in milliseconds or null, and `indexed`, whether the file has a media_files row.
     * The type is the row's mime when there is a row, and the extension otherwise. A video
     * has no thumb and no size in pixels, and one not indexed cannot be picked.
     *
     * @param  list<string>  $paths
     * @return list<array<string, mixed>>
     */
    protected function items(array $paths): array
    {
        $disk = MediaPath::disk();
        $rows = [];
        if ($paths !== [] && $this->installed()) {
            $found = MediaFile::withoutGlobalScopes()->whereIn('path', $paths)->get(['path', 'width', 'height', 'mime', 'duration_ms']);
            foreach ($found as $row) {
                $rows[$row->path] = $row;
            }
        }
        $usage = $this->references->usage($this->readable($paths));

        $items = [];
        foreach ($paths as $path) {
            // A file gone since it was listed is left out, so the rest of the page still shows.
            $size = @filesize($disk->path($path));
            if ($size === false) {
                continue;
            }
            $row = $rows[$path] ?? null;
            $video = MediaRules::isVideo($row?->mime, $path);
            $mime = $row?->mime;
            $width = $row?->width;
            $height = $row?->height;
            $duration = $row?->duration_ms;
            if ($row === null && $video) {
                $probed = $this->videoProbe()->probe($disk->path($path));
                [$mime, $duration] = $probed === null ? [null, null] : [$probed['mime'], $probed['duration_ms']];
            } elseif ($row === null) {
                $info = @getimagesize($disk->path($path));
                [$width, $height, $mime] = $info === false ? [null, null, null] : [$info[0], $info[1], $info['mime'] ?? null];
            }
            if ($video || $width === null || $height === null || $width > MediaRules::MAX_SIDE || $height > MediaRules::MAX_SIDE) {
                $width = $height = null;
            }

            $items[] = [
                'path' => $path,
                'url' => MediaUrl::for($path),
                // A video has no copy, and the cache would answer with the video itself.
                'thumb' => $video ? null : $this->cache->url($path),
                'name' => basename($path),
                'folder' => dirname($path),
                'width' => $width,
                'height' => $height,
                'size' => $size,
                'usedBy' => $usage[$path] ?? ['total' => 0, 'label' => null],
                'type' => $video ? 'video' : 'image',
                'mime' => $mime,
                'durationMs' => $video ? $duration : null,
                'indexed' => $row !== null,
            ];
        }

        return $items;
    }

    /**
     * Refuses a write the disk cannot take back while the caller holds a transaction open.
     * The library's own transaction would only be a savepoint inside it, so an outer
     * rollback would restore rows and references while the files stay deleted or moved,
     * and a move would leave no plan to recover from. Upload and store are not refused:
     * a rollback after them leaves only a file without a row, which shows as unused.
     *
     * @throws LogicException
     */
    public function assertOutsideTransaction(string $action): void
    {
        $connection = DB::connection();
        $open = $connection->transactionLevel() - $this->wrappingTransactions($connection->getName());

        if ($open > 0) {
            throw new LogicException("The media library cannot {$action} inside an open database transaction: "
                .'the files would stay changed if it rolled back. Call it after the commit.');
        }
    }

    /**
     * Transactions that hold no after-commit work, as the transaction manager reports them.
     * In an app this is none. A test framework that wraps each test in a transaction marks
     * its own that way, the same rule that lets after-commit events fire in tests, so that
     * wrapper is not taken for the caller's.
     */
    protected function wrappingTransactions(string $connection): int
    {
        $manager = app()->bound('db.transactions') ? app('db.transactions') : null;
        if (! $manager instanceof DatabaseTransactionsManager) {
            return 0;
        }

        $pending = $manager->getPendingTransactions()->where('connection', $connection)->count();
        $applicable = $manager->callbackApplicableTransactions()->where('connection', $connection)->count();

        return max(0, $pending - $applicable);
    }

    /** Refuses before anything else when the media table is missing. */
    protected function assertInstalled(): void
    {
        if (! $this->installed()) {
            throw new MediaUnavailable;
        }
    }

    /**
     * Writes a picture under a free name in the folder and returns its path. A stem held
     * by a file on disk or by a row, with any extension and in any case, is taken, since
     * cached copies are named by stem alone. The exclusive open means two requests at
     * once never write the same file.
     *
     * @throws ValidationException
     */
    protected function write(string $bytes, string $stem, string $ext, string $folder): string
    {
        if ($ext === 'webp' && config('media.webp_to_jpeg')) {
            // Without room to decode it, the WebP is stored as it came.
            $jpeg = $this->webpToJpeg($bytes);
            if ($jpeg !== null) {
                [$bytes, $ext] = [$jpeg, 'jpg'];
            }
        }

        [$path, $absolute, $handle] = $this->claim($stem, $ext, $folder, strlen($bytes));

        $written = fwrite($handle, $bytes);
        fclose($handle);
        if ($written !== strlen($bytes)) {
            @unlink($absolute);
            throw new RuntimeException("The picture {$path} could not be written.");
        }

        return $path;
    }

    /**
     * Opens a free name in the folder for writing, with an exclusive open, and returns
     * [path, absolute path, handle]. The caller writes and closes it.
     *
     * @return array{string, string, resource}
     *
     * @throws ValidationException
     */
    protected function claim(string $stem, string $ext, string $folder, int $bytes = 0): array
    {
        $disk = MediaPath::disk();
        $this->assertRoomFor($bytes);
        if (! $disk->directoryExists($folder)) {
            $disk->makeDirectory($folder);
        }

        $taken = $this->takenStems($folder);
        for ($number = 1; ; $number++) {
            $suffix = $number === 1 ? '' : '-'.$number;
            $candidate = $this->trimStem(mb_substr($stem, 0, MediaRules::FILE_NAME_MAX - 1 - strlen($ext) - strlen($suffix))).$suffix;
            if (isset($taken[mb_strtolower($candidate)])) {
                continue;
            }

            $path = $folder.'/'.$candidate.'.'.$ext;
            if (mb_strlen($path) > MediaRules::PATH_MAX) {
                throw ValidationException::withMessages([
                    'folder' => "{$candidate}.{$ext} would make a path longer than ".MediaRules::PATH_MAX.' characters.',
                ]);
            }
            if (MediaPath::writable($path) === null) {
                throw ValidationException::withMessages(['folder' => static::FOLDER_GONE]);
            }

            $absolute = $disk->path($path);
            $handle = @fopen($absolute, 'x');
            if ($handle === false) {
                if (! file_exists($absolute) && ! is_link($absolute)) {
                    throw new RuntimeException("The file {$path} could not be written.");
                }
                $taken[mb_strtolower($candidate)] = true;

                continue;
            }

            return [$path, $absolute, $handle];
        }
    }

    /**
     * Refuses a file that would leave the media disk with less free space than
     * media.limits.min_free_bytes, so uploads never fill the disk the store runs from. A disk
     * whose free space cannot be read is not refused.
     *
     * @throws ValidationException
     */
    protected function assertRoomFor(int $bytes): void
    {
        $floor = (int) config('media.limits.min_free_bytes', MediaRules::MIN_FREE_BYTES);
        $free = $floor > 0 ? @disk_free_space(MediaPath::disk()->path('')) : false;
        if ($free !== false && $free - $bytes < $floor) {
            throw ValidationException::withMessages([
                'files' => 'The server is almost out of space for files, so nothing more can be stored. Ask an admin to free some space, then try again.',
            ]);
        }
    }

    /** Clears the cached folder tree after any write. */
    protected function touched(): void
    {
        $this->forgetListing();
    }

    /** @throws ValidationException */
    protected function assertFolder(string $folder): void
    {
        if (MediaPath::writable($folder) === null
            || ! ($this->isFixed($folder) || MediaPath::disk()->directoryExists($folder))) {
            throw ValidationException::withMessages(['folder' => static::FOLDER_GONE]);
        }
    }

    /**
     * The picture's type, from its bytes alone: the client's name and Content-Type are
     * never read. Size is checked first, so nothing large is read for nothing.
     *
     * @throws ValidationException
     */
    protected function checkPicture(array|false $info, ?int $size, string $name, string $field): int
    {
        if ($size !== null && $size > MediaRules::MAX_BYTES) {
            throw ValidationException::withMessages([$field => "{$name} is larger than 5 MB."]);
        }
        if ($size === null || $info === false || ! isset(static::TYPES[$info[2] ?? null])) {
            throw ValidationException::withMessages([$field => "{$name} is not a JPG, PNG or WebP image."]);
        }
        if ($info[0] > MediaRules::MAX_SIDE || $info[1] > MediaRules::MAX_SIDE) {
            throw ValidationException::withMessages([$field => "{$name} is larger than 6,000 pixels on a side."]);
        }

        return $info[2];
    }

    /**
     * Writes each checked file and its row in one transaction. A throw removes the files
     * written so far, so a refused batch leaves nothing behind. A picture's third value is
     * its image type and a video's is what VideoProbe found; the fourth is the field a
     * refusal of the stored copy is keyed by (a JPEG that cannot be cleaned, a video that
     * changed).
     *
     * @param  list<array{0: string|false, 1: string, 2: int|array{extension: string, mime: string, bytes: int, duration_ms: ?int}, 3?: string}>  $pictures  [file path or bytes, name, type, field]
     * @return list<string>
     */
    protected function persist(array $pictures, string $folder, ?Authenticatable $by, string $source, bool $given = false): array
    {
        $userId = $by === null ? null : (int) $by->getAuthIdentifier();
        $userName = $by === null ? null : (is_string($by->name ?? null) ? $by->name : null);
        $written = [];

        try {
            DB::transaction(function () use ($pictures, $folder, $userId, $userName, $source, $given, &$written) {
                $model = MediaFile::class;

                foreach ($pictures as $entry) {
                    [$from, $name, $type] = $entry;
                    if (is_array($type)) {
                        $this->persistVideo((string) $from, $name, $type, $entry[3] ?? 'files', $folder, $written, $userId, $userName);

                        continue;
                    }

                    $bytes = $given ? $from : file_get_contents($from);
                    if (! is_string($bytes)) {
                        throw new RuntimeException("{$name} could not be read.");
                    }
                    // Every library file is public, so a photo's location and device go first.
                    if ($type === IMAGETYPE_JPEG) {
                        $bytes = JpegMetadata::strip($bytes)
                            ?? throw ValidationException::withMessages([$entry[3] ?? 'files' => "{$name} is not a JPG, PNG or WebP image."]);
                    }
                    $info = getimagesizefromstring($bytes);
                    $path = $this->write($bytes, $this->cleanName($name), static::TYPES[$type][0], $folder);
                    $written[] = $path;

                    $model::withoutGlobalScopes()->create([
                        'path' => $path,
                        'width' => $info[0],
                        'height' => $info[1],
                        'bytes' => MediaPath::disk()->size($path),
                        'mime' => static::MIMES[pathinfo($path, PATHINFO_EXTENSION)],
                        'created_by' => $userId,
                        'created_by_name' => $userName,
                    ]);
                }

                MediaUploaded::dispatch($written, $userId, $userName, $source);
            });
        } catch (Throwable $e) {
            foreach ($written as $path) {
                MediaPath::disk()->delete($path);
            }

            throw $e;
        } finally {
            $this->touched();
        }

        return $written;
    }

    /**
     * Streams a checked video to a free name and adds its row. It is never read whole into
     * memory. The stored copy is probed again, so the row describes the bytes on the disk,
     * and a copy that differs from what was checked is removed and refused.
     *
     * @param  array{extension: string, mime: string, bytes: int, duration_ms: ?int}  $video
     * @param  string  $field  the upload's field (files.N or file), as its other refusals are keyed
     * @param  list<string>  $written  the paths written so far, for the caller to remove on a throw
     */
    protected function persistVideo(string $from, string $name, array $video, string $field, string $folder, array &$written, ?int $userId, ?string $userName): string
    {
        $in = @fopen($from, 'rb');
        if ($in === false) {
            throw new RuntimeException("{$name} could not be read.");
        }

        try {
            [$path, $absolute, $out] = $this->claim($this->cleanName($name), $video['extension'], $folder, (int) $video['bytes']);
            $written[] = $path;
            try {
                $copied = stream_copy_to_stream($in, $out);
            } finally {
                fclose($out);
            }
        } finally {
            fclose($in);
        }

        $stored = $copied === $video['bytes'] ? $this->videoProbe()->probe($absolute) : null;
        if ($stored === null || $stored['extension'] !== $video['extension'] || $stored['bytes'] !== $video['bytes']) {
            // The file changed between the check and the copy: refused like any bad upload,
            // and persist() removes the copy while the transaction drops the row.
            throw ValidationException::withMessages([$field => "{$name} could not be stored. Try again."]);
        }

        MediaFile::withoutGlobalScopes()->create([
            'path' => $path,
            'width' => null,
            'height' => null,
            'bytes' => $stored['bytes'],
            'mime' => $stored['mime'],
            'duration_ms' => $stored['duration_ms'],
            'created_by' => $userId,
            'created_by_name' => $userName,
        ]);

        return $path;
    }

    /** @return array<string, true> the lower-cased stems held in the folder, on disk or by a row */
    protected function takenStems(string $folder): array
    {
        return $this->heldStems($folder);
    }

    /**
     * The stems held in the folder, as for a write, leaving out the given paths so a
     * picture can be renamed in place.
     *
     * @param  list<string>  $except
     * @return array<string, true>
     */
    public function heldStems(string $folder, array $except = []): array
    {
        $taken = [];
        foreach (MediaPath::disk()->files($folder) as $file) {
            if (! in_array($file, $except, true)) {
                $taken[mb_strtolower(pathinfo($file, PATHINFO_FILENAME))] = true;
            }
        }

        $prefix = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $folder.'/');
        $rows = MediaFile::withoutGlobalScopes()
            ->whereRaw("path LIKE ? ESCAPE '!'", [$prefix.'%'])
            ->pluck('path');
        foreach ($rows as $path) {
            if (str_starts_with($path, $folder.'/') && ! str_contains(substr($path, strlen($folder) + 1), '/')
                && ! in_array($path, $except, true)) {
                $taken[mb_strtolower(pathinfo($path, PATHINFO_FILENAME))] = true;
            }
        }

        return $taken;
    }

    /** A WebP as a JPEG at quality 90, on white so a transparent area does not turn black. */
    protected function webpToJpeg(string $bytes): ?string
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! DecodeMemory::reserve((int) $info[0], (int) $info[1], (int) $info[0] * (int) $info[1] * 4)) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new RuntimeException('The WebP picture could not be read.');
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);

        ob_start();
        imagejpeg($canvas, null, 90);

        return (string) ob_get_clean();
    }

    /** A configured fixed folder, or the no-brand folder while product pictures go by brand. */
    public function isFixed(string $path): bool
    {
        if (config('media.product_folder') === 'brand' && $path === MediaPath::root().'/'.static::NO_BRAND) {
            return true;
        }

        foreach ($this->fixedNames() as $name) {
            if ($path === MediaPath::root().'/'.$name) {
                return true;
            }
        }

        return false;
    }

    /** Whether a new folder of this name in the parent would take a fixed folder's name, in any case. */
    public function isFixedName(string $parent, string $name): bool
    {
        return MediaPath::isRoot($parent)
            && in_array(mb_strtolower($name), array_map('mb_strtolower', $this->fixedNames()), true);
    }

    /** @return list<string> */
    protected function fixedNames(): array
    {
        return array_values(array_map('strval', (array) config('media.fixed_folders', [])));
    }

    /** A name never ends in a space, a dot or a dash. */
    protected function trimStem(string $stem): string
    {
        return rtrim($stem, ' .-');
    }
}
