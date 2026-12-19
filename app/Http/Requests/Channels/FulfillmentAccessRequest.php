<?php

namespace App\Http\Requests\Channels;

use App\Support\Fulfillment\FulfillmentAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class FulfillmentAccessRequest extends FormRequest
{
    private const IDS = '/^\d{1,10}(,\d{1,10})*$/';

    private const KEY = '/^[a-z0-9_]{1,32}:[1-9]\d{0,9}$/';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'packing_check' => ['nullable', 'in:0,1'],
            'access' => ['nullable', 'array', 'max:2000'],
            'access.*' => ['array:pack,orders'],
            'access.*.pack' => ['nullable', 'string', 'max:20000', 'regex:' . self::IDS],
            'access.*.orders' => ['nullable', 'string', 'max:20000', 'regex:' . self::IDS],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach ((array) $this->input('access', []) as $key => $lanes) {
                if (! is_string($key) || preg_match(self::KEY, $key) !== 1) {
                    $validator->errors()->add('access', 'A store on the page is not one of yours. Reload and try again.');

                    return;
                }

                if (! is_array($lanes)) {
                    continue;
                }

                if (array_intersect(self::ids($lanes['pack'] ?? null), self::ids($lanes['orders'] ?? null)) !== []) {
                    $validator->errors()->add('access', 'A person has one level per store.');

                    return;
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'access.max' => 'Save at most 2,000 stores at once.',
            'access.*.array' => 'A store on the page is not one of yours. Reload and try again.',
            'access.*.pack.regex' => 'Pick people from the list.',
            'access.*.orders.regex' => 'Pick people from the list.',
        ];
    }

    public function assignments(): array
    {
        $out = [];

        foreach ((array) ($this->validated('access') ?? []) as $key => $lanes) {
            $out[$key] = [];

            foreach (['orders' => FulfillmentAccess::ORDERS, 'pack' => FulfillmentAccess::PACK] as $lane => $level) {
                foreach (self::ids($lanes[$lane] ?? null) as $id) {
                    $out[$key][$id] = $level;
                }
            }
        }

        return $out;
    }

    private static function ids(mixed $list): array
    {
        if (! is_string($list) || $list === '') {
            return [];
        }

        return array_values(array_unique(array_map('intval', explode(',', $list))));
    }
}
