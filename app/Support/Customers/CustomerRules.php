<?php

namespace App\Support\Customers;

use App\Support\Customers\Contracts\CustomerAppFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The limits a customer input is held to: the shared columns' own, plus the app's fields from
 * its CustomerAppFields. A key neither declares is refused, so a posted id, customer_id or
 * timestamp never reaches a row.
 */
class CustomerRules
{
    /** The shared address columns a caller may send, besides is_default. */
    public const ADDRESS_FIELDS = [
        'first_name', 'last_name', 'company', 'address_1', 'address_2', 'barangay', 'district',
        'city', 'state', 'postcode', 'country', 'country_code', 'telephone',
    ];

    public const NAME_MAX = 128;

    public const EMAIL_MAX = 255;

    public const TELEPHONE_MAX = 32;

    public const POSTCODE_MAX = 16;

    public const COUNTRY_MAX = 128;

    public function __construct(protected CustomerAppFields $appFields) {}

    /**
     * The shared customer columns' rules. On create the names are required.
     *
     * @return array<string, list<mixed>>
     */
    public function details(bool $create): array
    {
        $required = $create ? ['required'] : ['sometimes', 'required'];

        return [
            'customer_group_id' => ['nullable', 'integer', 'min:1', Rule::exists(Customers::table('customer_group'), 'id')],
            'first_name' => [...$required, 'string', 'max:'.self::NAME_MAX],
            'last_name' => [...$required, 'string', 'max:'.self::NAME_MAX],
            'email' => ['nullable', 'string', 'email', 'max:'.self::EMAIL_MAX],
            'telephone' => ['nullable', 'string', 'max:'.self::TELEPHONE_MAX],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * The shared address columns' rules.
     *
     * @return array<string, list<mixed>>
     */
    public function address(): array
    {
        $rules = ['is_default' => ['sometimes', 'boolean']];

        foreach (self::ADDRESS_FIELDS as $field) {
            $rules[$field] = ['nullable', 'string', 'max:'.match ($field) {
                'postcode' => self::POSTCODE_MAX,
                'country' => self::COUNTRY_MAX,
                'country_code' => 2,
                'telephone' => self::TELEPHONE_MAX,
                'address_1', 'address_2' => 65535,
                default => 255,
            }];
        }

        return $rules;
    }

    /**
     * One customer's input: the shared columns, the app's fields and, when sent, `addresses`
     * as a list of address rows. Throws one ValidationException with every problem: details at
     * the top level, addresses as `addresses.{i}.*`, and `addresses` when more than one is
     * marked the default.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?Model $customer = null): array
    {
        $rules = self::merge($this->details($customer === null), $this->appFields->customerRules($customer));
        $errors = [];

        foreach (array_diff_key($data, $rules, ['addresses' => true]) as $key => $value) {
            $errors[$key][] = 'Not allowed.';
        }

        $rules['addresses'] = ['sometimes', 'array', 'list'];
        $rules['addresses.*'] = ['array'];
        foreach ($this->addressRules(null) as $field => $fieldRules) {
            $rules["addresses.*.$field"] = $fieldRules;
        }

        $validator = Validator::make(array_intersect_key($data, $rules), $rules, [
            'customer_group_id.exists' => 'That customer group does not exist.',
        ]);

        foreach ($validator->errors()->messages() as $key => $messages) {
            $errors[$key] = array_merge($errors[$key] ?? [], $messages);
        }

        if ($errors === [] && isset($data['addresses'])) {
            $allowed = $this->addressRules(null);
            foreach ($data['addresses'] as $i => $address) {
                foreach (array_diff_key($address, $allowed) as $key => $value) {
                    $errors["addresses.$i.$key"][] = 'Not allowed.';
                }
            }

            $marked = count(array_filter($data['addresses'], fn (array $address) => ! empty($address['is_default'])));
            if ($marked > 1) {
                $errors['addresses'][] = 'Only one address can be the default.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $validator->validated();
    }

    /**
     * The shared and the app's address rules together.
     *
     * @return array<string, list<mixed>>
     */
    public function addressRules(?Model $address): array
    {
        return self::merge($this->address(), $this->appFields->addressRules($address));
    }

    /**
     * One address's fields: the address keys and is_default only, so an id or customer_id is
     * refused. A new address needs at least one shared detail.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validateAddress(array $data, ?Model $address): array
    {
        $rules = $this->addressRules($address);
        $errors = [];

        foreach (array_diff_key($data, $rules) as $key => $value) {
            $errors[$key][] = 'Not allowed.';
        }

        $validator = Validator::make(array_intersect_key($data, $rules), $rules);
        foreach ($validator->errors()->messages() as $key => $messages) {
            $errors[$key] = array_merge($errors[$key] ?? [], $messages);
        }

        if ($errors === [] && $address === null && ! self::hasDetail($data)) {
            $errors['address_1'][] = 'Enter a detail.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $validator->validated();
    }

    /** @param  array<string, mixed>  $values */
    public static function hasDetail(array $values): bool
    {
        foreach (self::ADDRESS_FIELDS as $field) {
            if (filled($values[$field] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The app's rules for a shared key are added after the shared ones; its own keys are added
     * as they are.
     *
     * @param  array<string, list<mixed>>  $shared
     * @param  array<string, list<mixed>>  $app
     * @return array<string, list<mixed>>
     */
    protected static function merge(array $shared, array $app): array
    {
        foreach ($app as $key => $rules) {
            $shared[$key] = [...($shared[$key] ?? []), ...(array) $rules];
        }

        return $shared;
    }
}
