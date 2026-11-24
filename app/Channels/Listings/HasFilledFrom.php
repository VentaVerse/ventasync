<?php

namespace App\Channels\Listings;

trait HasFilledFrom
{
    private array $filledFresh = [];

    public static function bootHasFilledFrom(): void
    {
        static::saving(function ($listing) {
            $fresh = $listing->takeFilledFresh();
            if (! $listing->exists) {
                return;
            }
            FilledFrom::clear($listing, array_values(array_diff(FilledFrom::changed($listing), $fresh)));
        });
    }

    public function initializeHasFilledFrom(): void
    {
        $this->mergeCasts(['filled_from' => 'array']);
    }

    public function filledJustNow(array $keys): void
    {
        $this->filledFresh = array_values(array_unique(array_merge($this->filledFresh, $keys)));
    }

    public function takeFilledFresh(): array
    {
        $fresh = $this->filledFresh;
        $this->filledFresh = [];

        return $fresh;
    }
}
