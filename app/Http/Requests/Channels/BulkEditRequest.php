<?php

namespace App\Http\Requests\Channels;

use App\Channels\Listings\Bulk\ListingSelection;
use App\Support\BackTo;
use Illuminate\Foundation\Http\FormRequest;

class BulkEditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'product_ids' => ['nullable', 'array', 'max:' . ListingSelection::MAX],
            'product_ids.*' => ['integer', 'min:1'],
            'product_list' => ['nullable', 'string', 'max:' . (ListingSelection::MAX * 11), 'regex:/^[0-9]+(,[0-9]+)*$/'],
            'all_matching' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:200'],
            'brand' => ['nullable', 'string', 'max:20'],
            'catalog_status' => ['nullable', 'in:all,enabled,disabled'],
            'catalog_category' => ['nullable', 'integer', 'min:1'],
            'markup' => ['nullable', 'string', 'max:40', 'regex:/^(none|[0-9]{0,6}(\.[0-9]{1,2})?:[0-9]{0,10}(\.[0-9]{1,2})?)$/'],
            'recent' => ['nullable', 'boolean'],
            'changes' => ['nullable', 'array'],
            'changes.*' => ['array'],
            'changes.*.on' => ['nullable', 'in:0,1'],
            'changes.*.op' => ['nullable', 'string', 'in:set,add_points,set_fixed,catalog_brand,none'],
            'changes.*.value' => ['nullable'],
            'changes.*.value.*' => ['nullable', 'integer', 'min:1'],
            'changes.*.name' => ['nullable', 'string', 'max:191'],
            'attributes' => ['nullable', 'array', 'max:200'],
            'attributes.*' => ['nullable', function (string $attribute, mixed $value, \Closure $fail) {
                $values = is_array($value) ? $value : [$value];
                if (count($values) > 50) {
                    $fail('An answer can hold up to 50 values.');

                    return;
                }
                foreach ($values as $one) {
                    if ($one !== null && (! is_scalar($one) || mb_strlen((string) $one) > 500)) {
                        $fail('Each answer can be up to 500 characters.');

                        return;
                    }
                }
            }],
            'send' => ['nullable', 'boolean'],
            'accept_below_cost' => ['nullable', 'boolean'],
            '_return' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'product_ids.max' => 'Pick up to ' . number_format(ListingSelection::MAX) . ' products at a time.',
            'product_list.max' => 'Pick up to ' . number_format(ListingSelection::MAX) . ' products at a time.',
            'changes.*.value.*.integer' => 'One of the picked values is not one this store has.',
        ];
    }

    public function filters(): array
    {
        return array_filter([
            'q' => trim((string) $this->input('q', '')),
            'brand' => (string) $this->input('brand', ''),
            'catalog_status' => (string) $this->input('catalog_status', ''),
            'catalog_category' => (string) $this->input('catalog_category', ''),
            'markup' => (string) $this->input('markup', ''),
            'recent' => $this->boolean('recent') ? '1' : '',
        ], fn ($v) => $v !== '' && $v !== 'all');
    }

    public function postedIds(): array
    {
        $ids = (array) $this->input('product_ids', []);
        $list = (string) $this->input('product_list', '');
        if ($list !== '') {
            $ids = array_merge($ids, explode(',', $list));
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));
    }

    protected function getRedirectUrl()
    {
        return BackTo::safe($this->input('_return'), url()->previous());
    }
}
