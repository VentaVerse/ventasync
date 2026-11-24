<?php

namespace App\Http\Requests\Channels;

use Illuminate\Foundation\Http\FormRequest;

class NewListingDefaultsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'markup_percent' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'markup_fixed' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'couriers' => ['nullable', 'array', 'max:50'],
            'couriers.*' => ['integer', 'min:1'],
            'watermark' => ['nullable', 'integer', 'min:1'],
            'description_prefix' => ['nullable', 'integer', 'min:1'],
            'description_suffix' => ['nullable', 'integer', 'min:1'],
            'weight' => ['nullable', 'numeric', 'min:0.01', 'max:99999.999'],
            'package_length' => ['nullable', 'numeric', 'min:0.01', 'max:1000000'],
            'package_width' => ['nullable', 'numeric', 'min:0.01', 'max:1000000'],
            'package_height' => ['nullable', 'numeric', 'min:0.01', 'max:1000000'],
            'category' => ['prohibited'],
            'brand' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'category.prohibited' => 'Category is never filled in for new listings. Set it on the listing or in Edit listings.',
            'brand.prohibited' => 'Brand is never filled in for new listings. Set it on the listing or in Edit listings.',
        ];
    }

    public function attributes(): array
    {
        return [
            'markup_percent' => 'percent added',
            'markup_fixed' => 'fixed amount added',
            'package_length' => 'length',
            'package_width' => 'width',
            'package_height' => 'height',
        ];
    }

    public function defaults(array $keys): array
    {
        $data = $this->validated();
        $all = [
            'markup' => [$data['markup_percent'] ?? null, $data['markup_fixed'] ?? null],
            'couriers' => $data['couriers'] ?? null,
            'watermark' => $data['watermark'] ?? null,
            'description_prefix' => $data['description_prefix'] ?? null,
            'description_suffix' => $data['description_suffix'] ?? null,
            'parcel' => [$data['weight'] ?? null, $data['package_length'] ?? null, $data['package_width'] ?? null, $data['package_height'] ?? null],
        ];

        return array_intersect_key($all, array_flip($keys));
    }
}
