<?php

namespace App\Support\Media;

use App\Support\Media\Contracts\BrandNames;

/** The default BrandNames: a string is the name, an object's `name` property is read, anything else is no brand. */
class NamePropertyBrands implements BrandNames
{
    public function name(mixed $brand): ?string
    {
        if (is_string($brand)) {
            return $brand;
        }

        return is_object($brand) && is_string($brand->name ?? null) ? $brand->name : null;
    }
}
