<?php

namespace App\Channels\Listings;

use App\Support\Media\ColumnReference;
use App\Support\Media\MediaReferences;
use Illuminate\Contracts\Container\Container;

/**
 * A channel's listing picture columns, each a JSON list of library paths. They follow a move
 * or rename in the media library and never count as use, so a picture only a listing holds
 * may still be deleted.
 */
final class ListingPictureReferences
{
    /** @param  list<string>  $columns */
    public static function register(Container $app, string $table, array $columns, string $label): void
    {
        $app->extend(MediaReferences::class, function (MediaReferences $references) use ($table, $columns, $label): MediaReferences {
            foreach ($columns as $column) {
                $references->register(ColumnReference::json($table, $column, $label, countsAsUse: false));
            }

            return $references;
        });
    }
}
