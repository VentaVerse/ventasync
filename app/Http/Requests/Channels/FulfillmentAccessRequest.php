<?php

namespace App\Http\Requests\Channels;

use Illuminate\Foundation\Http\FormRequest;

class FulfillmentAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'access' => ['nullable', 'array', 'max:2000'],
            'access.*' => ['string', 'in:none,read,rw'],
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.required' => 'Pick a person first.',
            'user_id.exists' => 'That person is no longer here. Pick again.',
            'access.*.in' => 'Pick None, See orders or See and pack for each store.',
        ];
    }
}
