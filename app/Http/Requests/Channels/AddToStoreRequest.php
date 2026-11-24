<?php

namespace App\Http\Requests\Channels;

use App\Channels\Listings\AddToStore;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Validator;

class AddToStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'product_ids' => ['nullable', 'array', 'max:' . AddToStore::MAX],
            'product_ids.*' => ['integer', 'min:1'],
            'product_list' => ['nullable', 'string', 'max:' . (AddToStore::MAX * 11), 'regex:/^[0-9]+(,[0-9]+)*$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'product_ids.max' => 'Pick up to ' . number_format(AddToStore::MAX) . ' products at a time.',
            'product_list.max' => 'Pick up to ' . number_format(AddToStore::MAX) . ' products at a time.',
            'product_list.regex' => 'Pick products from the list.',
            'product_ids.*.integer' => 'Pick products from the list.',
            'product_ids.*.min' => 'Pick products from the list.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $n = count($this->ids());
                if ($n === 0) {
                    $validator->errors()->add('product_ids', 'Pick at least one product to add.');
                } elseif ($n > AddToStore::MAX) {
                    $validator->errors()->add('product_ids', 'Pick up to ' . number_format(AddToStore::MAX) . ' products at a time.');
                }
            },
        ];
    }

    protected function failedValidation(ValidatorContract $validator): void
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }

        throw new HttpResponseException(redirect()->back()->with('error', (string) $validator->errors()->first()));
    }

    public function ids(): array
    {
        $ids = (array) $this->input('product_ids', []);
        $list = (string) $this->input('product_list', '');
        if ($list !== '') {
            $ids = array_merge($ids, explode(',', $list));
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));
    }
}
