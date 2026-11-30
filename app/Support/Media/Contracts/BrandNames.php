<?php

namespace App\Support\Media\Contracts;

/**
 * Reads a brand's name for the product folder (config media.product_folder = 'brand'). Each
 * app binds its own, so the library never names an app's brand model.
 */
interface BrandNames
{
    /** The brand's name, or null for no brand. $brand is whatever the app passes: a model or a key. */
    public function name(mixed $brand): ?string;
}
