<?php

namespace App\Support\CustomerAdapters;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Services\ActivityLogger;
use App\Support\Customers\Contracts\CustomerRecordTabs;
use App\Support\Customers\CustomerGroupUsage;
use App\Support\Customers\Events\CustomerSaved;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * VentaSync's Activity tab on the customer page: the customer's own entries in the activity
 * log, newest first. Each customer and address save is logged there.
 */
class CustomerActivity implements CustomerRecordTabs
{
    public const SUBJECT = 'Customer';

    private const LABELS = [
        'customer_group_id' => 'Group',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'email' => 'Email',
        'telephone' => 'Telephone',
        'enabled' => 'Enabled',
        'addresses' => 'Addresses',
    ];

    public function tabs(Model $customer, bool $mayEdit): array
    {
        return ['activity' => ['label' => 'Activity', 'view' => 'customers.activity']];
    }

    public static function record(CustomerSaved $event): void
    {
        $customer = Customer::query()->find($event->id);
        $name = $customer ? trim($customer->first_name.' '.$customer->last_name) : null;
        $changes = [];
        foreach ($event->changes as $key => [$before, $after]) {
            $changes[$key] = $key === 'addresses'
                ? [count((array) $before).' before', count((array) $after).' after']
                : [self::text($before), self::text($after)];
        }

        ActivityLogger::log($event->created ? 'created' : 'updated', self::SUBJECT, $event->id, $name, $changes ?: null);
    }

    private static function text(mixed $value): string
    {
        return is_bool($value) ? ($value ? 'Yes' : 'No') : (string) ($value ?? '');
    }

    /** @return Collection<int, ActivityLog> */
    public static function entries(Model $customer, int $limit = 100): Collection
    {
        return ActivityLog::query()
            ->where('subject_type', self::SUBJECT)
            ->where('subject_id', $customer->getKey())
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public static function sentence(ActivityLog $entry): string
    {
        if ($entry->action === 'created') {
            return 'Created';
        }

        $labels = array_values(array_filter(array_map(
            fn (string $key): ?string => self::LABELS[$key] ?? null,
            array_keys((array) $entry->changes)
        )));

        return $labels === [] ? 'Changed' : 'Changed '.CustomerGroupUsage::serial(array_map('strtolower', $labels));
    }
}
