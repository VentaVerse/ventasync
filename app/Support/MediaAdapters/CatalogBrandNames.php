<?php

namespace App\Support\MediaAdapters;

use App\Models\Catalog\Brand;
use App\Support\Media\Contracts\BrandNames;

/** A brand's name for its picture folder, from the Master Catalog's brands: a model, an id or a name. */
class CatalogBrandNames implements BrandNames
{
    public function name(mixed $brand): ?string
    {
        if ($brand instanceof Brand) {
            return $brand->name;
        }
        if (is_int($brand) || (is_string($brand) && ctype_digit($brand))) {
            return (int) $brand > 0 ? Brand::query()->whereKey((int) $brand)->value('name') : null;
        }

        return is_string($brand) && $brand !== '' ? $brand : null;
    }
}
