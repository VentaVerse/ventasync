<?php

namespace App\Support\MediaAdapters;

use App\Models\Setting;
use App\Services\Media\ImageCache;
use App\Support\Media\ConfigMediaSizes;
use Illuminate\Support\Facades\Schema;

/**
 * The library's copy sizes read from Settings: image_thumb_size, image_preview_size and
 * image_push_size, each kept within ImageCache::LIMITS. A push copy is capped at Lazada's
 * 1 MB. Any other kind comes from config/media.php.
 */
class SettingsMediaSizes extends ConfigMediaSizes
{
    private ?array $sides = null;

    public function side(string $kind): int
    {
        return $this->sides()[$kind] ?? parent::side($kind);
    }

    public function maxBytes(string $kind): ?int
    {
        return match ($kind) {
            ImageCache::PUSH => ImageCache::PUSH_MAX_BYTES,
            ImageCache::THUMB, ImageCache::PREVIEW => null,
            default => parent::maxBytes($kind),
        };
    }

    public function forget(): void
    {
        $this->sides = null;
    }

    /** @return array<string, int> */
    private function sides(): array
    {
        if ($this->sides !== null) {
            return $this->sides;
        }

        $setting = rescue(
            fn () => Schema::hasTable('settings') && Schema::hasColumn('settings', 'image_thumb_size') ? Setting::query()->first() : null,
            null,
            false,
        );

        $sides = [];
        foreach (ImageCache::DEFAULTS as $kind => $default) {
            [$min, $max] = ImageCache::LIMITS[$kind];
            $value = (int) ($setting?->{'image_'.$kind.'_size'} ?? $default);
            $sides[$kind] = $value >= $min && $value <= $max ? $value : $default;
        }

        return $this->sides = $sides;
    }
}
