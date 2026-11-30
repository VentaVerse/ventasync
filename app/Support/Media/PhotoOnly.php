<?php

namespace App\Support\Media;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A picture-only field refuses a video, typed as the gallery types it: by its media_files
 * mime, or by its extension when it has no row or a row with no mime. One instance serves
 * every field of one validation: on its first setData() it collects every `image` and
 * `video_poster` value in the data and reads their mimes in one chunked query, so a save
 * with many Variation images or order lines reads media_files once, not once per value.
 */
class PhotoOnly implements DataAwareRule, ValidationRule
{
    public const MESSAGE = 'Pick a photo.';

    /** The data keys whose values are picture paths. */
    protected const KEYS = ['image', 'video_poster'];

    /** @var array<string, string>|null mime by path, read once */
    protected ?array $mimes = null;

    /** @var array<string, true> the paths the read covered */
    protected array $read = [];

    /**
     * @param  bool  $stripQuery  an order line image may be a URL: its query and fragment are dropped
     * @param  bool  $storableOnly  leave a path MediaPath refuses to the field's own path rule
     */
    public function __construct(protected bool $stripQuery = false, protected bool $storableOnly = false) {}

    public function setData(array $data): static
    {
        if ($this->mimes === null) {
            $paths = [];
            $this->collect($data, $paths);
            $this->read = array_fill_keys($paths, true);
            $this->mimes = app(MediaLibrary::class)->mimes($paths);
        }

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }
        if ($this->storableOnly && MediaPath::storable($value) === null) {
            return;
        }
        $path = $this->clean($value);
        if (! isset($this->read[$path])) {
            // A value the data walk did not see (a key outside KEYS): read it alone.
            $this->mimes = ($this->mimes ?? []) + app(MediaLibrary::class)->mimes([$path]);
            $this->read[$path] = true;
        }
        if (MediaRules::isVideo($this->mimes[$path] ?? null, $path)) {
            $fail(self::MESSAGE);
        }
    }

    /** @param  list<string>  $paths */
    protected function collect(mixed $data, array &$paths): void
    {
        if (! is_array($data)) {
            return;
        }
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $this->collect($value, $paths);
            } elseif (is_string($key) && in_array($key, self::KEYS, true) && is_string($value) && $value !== '') {
                $paths[] = $this->clean($value);
            }
        }
    }

    protected function clean(string $value): string
    {
        return $this->stripQuery ? (string) preg_replace('/[?#].*$/s', '', $value) : $value;
    }
}
