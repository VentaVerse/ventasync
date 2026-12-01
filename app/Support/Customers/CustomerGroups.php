<?php

namespace App\Support\Customers;

use App\Support\Customers\Events\CustomerGroupsChanged;
use App\Support\Customers\Models\CustomerGroup;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The one writer of customer groups. Among a group's siblings (the whole table, or the set the
 * app's model scopes it to) names are unique however they are cased and exactly one group is
 * the default. The default cannot be deleted or switched off, a group that any registered
 * usage source counts cannot be deleted, and every change fires after commit.
 *
 * Every write needs the customer-groups.edit ability. A copy made with actingAs() checks that
 * user. Without one, code outside an HTTP request (console, jobs) passes, a copy made with
 * asSystem() passes, and a write inside a request checks the request's signed-in user on the
 * configured guard, so a page that forgets to pass its user fails closed.
 */
class CustomerGroups
{
    public const ABILITY = 'customer-groups.edit';

    public const NAME_MAX = 64;

    public const DESCRIPTION_MAX = 500;

    public const REFUSED = 'You do not have permission to do this.';

    protected ?Authenticatable $user = null;

    /** A write the system makes with no user on purpose, set only by asSystem(), never from input. */
    protected bool $system = false;

    public function __construct(protected CustomerGroupUsage $usage) {}

    /** A copy that writes for the user, refused without the ability. */
    public function actingAs(?Authenticatable $user): static
    {
        $clone = clone $this;
        $clone->user = $user;

        return $clone;
    }

    /** A copy for a write that is the system's own, made inside a request with no user. Set in code only. */
    public function asSystem(): static
    {
        $clone = clone $this;
        $clone->system = true;

        return $clone;
    }

    /** Runs before the payload is read, so a refused caller learns nothing about its input. */
    protected function authorize(): void
    {
        if (! $this->allowed()) {
            throw ValidationException::withMessages(['group' => [self::REFUSED]]);
        }
    }

    protected function allowed(): bool
    {
        if ($this->user !== null) {
            return Gate::forUser($this->user)->allows(self::ABILITY);
        }
        if ($this->system || ! $this->inRequest()) {
            return true;
        }

        $user = app('request')->user(config('customers.guard'));

        return $user !== null && Gate::forUser($user)->allows(self::ABILITY);
    }

    protected function inRequest(): bool
    {
        return ! app()->runningInConsole() || (app()->bound('request') && app('request')->route() !== null);
    }

    /** @param  array{name?: mixed, description?: mixed, is_default?: mixed}  $data */
    public function create(array $data): CustomerGroup
    {
        $this->authorize();
        $this->refuseOtherKeys($data);
        $name = $this->cleanName($data['name'] ?? '');
        $description = $this->cleanDescription($data['description'] ?? null);

        return DB::transaction(function () use ($data, $name, $description): CustomerGroup {
            $group = $this->newModel();
            $group->fill(['name' => $name, 'description' => $description, 'is_default' => false]);
            $this->assertNameFree($group, $name);
            $this->save($group, $name);

            $events = [[$group->getKey(), 'created', [], $this->state($group)]];
            // The first group among its siblings is the default, so there always is one.
            $first = ! $group->siblings()->whereKeyNot($group->getKey())->exists();
            if (! empty($data['is_default']) || $first) {
                $this->promote($group, $events);
            }
            $this->fire($events);

            return $group->refresh();
        });
    }

    /** @param  array{name?: mixed, description?: mixed, is_default?: mixed}  $data */
    public function update(CustomerGroup $group, array $data): CustomerGroup
    {
        $this->authorize();
        $this->refuseOtherKeys($data);
        $name = array_key_exists('name', $data) ? $this->cleanName($data['name']) : null;
        $description = array_key_exists('description', $data) ? $this->cleanDescription($data['description']) : null;

        return DB::transaction(function () use ($group, $data, $name, $description): CustomerGroup {
            $row = $this->lock($group->getKey());
            $before = $this->state($row);

            if (array_key_exists('is_default', $data) && ! $data['is_default'] && $row->is_default) {
                throw ValidationException::withMessages([
                    'is_default' => "{$row->name} is the default group; make another group the default instead.",
                ]);
            }

            if ($name !== null) {
                $this->assertNameFree($row, $name);
                $row->name = $name;
            }
            if (array_key_exists('description', $data)) {
                $row->description = $description;
            }
            $this->save($row, $row->name);

            $events = [[$row->getKey(), 'updated', $before, $this->state($row)]];
            if (! empty($data['is_default']) && ! $row->is_default) {
                $this->promote($row, $events);
            }
            $this->fire($events);

            return $row->refresh();
        });
    }

    public function makeDefault(CustomerGroup $group): void
    {
        $this->authorize();
        DB::transaction(function () use ($group): void {
            $row = $this->lock($group->getKey());
            $events = [[$row->getKey(), 'updated', $this->state($row), []]];
            $this->promote($row, $events);
            $this->fire($events);
        });
    }

    public function delete(CustomerGroup $group): void
    {
        $this->authorize();
        DB::transaction(function () use ($group): void {
            $row = $this->query()->lockForUpdate()->find($group->getKey());
            if ($row === null) {
                return;
            }

            if ($row->is_default) {
                throw ValidationException::withMessages([
                    'group' => "{$row->name} is the default group and cannot be deleted.",
                ]);
            }

            $id = (int) $row->getKey();
            $refusal = $this->usage->refusal($row->name, $this->usage->counts([$id])[$id]);
            if ($refusal !== null) {
                throw ValidationException::withMessages(['group' => $refusal]);
            }

            $before = $this->state($row);
            try {
                $row->delete();
            } catch (QueryException $e) {
                // A table keyed to this group that no usage source counts.
                if (! str_starts_with((string) $e->getCode(), '23')) {
                    throw $e;
                }
                throw ValidationException::withMessages([
                    'group' => "{$row->name} is still used elsewhere and cannot be deleted.",
                ]);
            }
            $this->fire([[$id, 'deleted', $before, []]]);
        });
    }

    /** The default group among $group's siblings (the whole table without one): the lowest id flagged. */
    public function defaultId(?CustomerGroup $within = null): ?int
    {
        $query = $within?->siblings() ?? $this->query();
        $id = $query->where('is_default', true)->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** A buyer with no group is in the default group; a group that does not exist buys as nobody. */
    public function forBuyer(?int $groupId): ?int
    {
        if ($groupId === null) {
            return $this->defaultId();
        }

        return $this->query()->whereKey($groupId)->exists() ? $groupId : null;
    }

    /**
     * Makes $group the only default among its siblings, locking the rows it changes. $events
     * carries the entry for $group, whose after-state is filled in here; an entry is added for
     * each previous default.
     *
     * @param  list<array{0: int, 1: string, 2: array, 3: array}>  $events
     */
    protected function promote(CustomerGroup $group, array &$events): void
    {
        $others = $group->siblings()->where('is_default', true)->whereKeyNot($group->getKey())
            ->orderBy('id')->lockForUpdate()->get();

        foreach ($others as $other) {
            $before = $this->state($other);
            $other->is_default = false;
            $other->save();
            $events[] = [$other->getKey(), 'updated', $before, $this->state($other)];
        }

        $group->is_default = true;
        $group->save();

        foreach ($events as $i => [$id]) {
            if ($id === $group->getKey()) {
                $events[$i][3] = $this->state($group);
            }
        }
    }

    /** @param  list<array{0: int, 1: string, 2: array, 3: array}>  $events */
    protected function fire(array $events): void
    {
        foreach ($events as [$id, $change, $before, $after]) {
            if ($change === 'updated' && $before === $after) {
                continue;
            }
            CustomerGroupsChanged::dispatch((int) $id, $change, $before, $after, $this->user);
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function refuseOtherKeys(array $data): void
    {
        $other = array_diff_key($data, array_flip(['name', 'description', 'is_default']));
        if ($other !== []) {
            throw ValidationException::withMessages(array_map(fn () => ['Not allowed.'], $other));
        }
    }

    protected function cleanName(mixed $name): string
    {
        $name = is_string($name) ? trim($name) : '';
        $length = mb_strlen($name);

        if ($length < 1 || $length > self::NAME_MAX) {
            throw ValidationException::withMessages([
                'name' => 'The name must be between 1 and '.self::NAME_MAX.' characters.',
            ]);
        }

        return $name;
    }

    /** A trimmed text of at most the limit; blank is stored as null. */
    protected function cleanDescription(mixed $description): ?string
    {
        if ($description === null) {
            return null;
        }
        if (! is_string($description) || mb_strlen(trim($description)) > self::DESCRIPTION_MAX) {
            throw ValidationException::withMessages([
                'description' => 'The description must be text of at most '.self::DESCRIPTION_MAX.' characters.',
            ]);
        }
        $description = trim($description);

        return $description === '' ? null : $description;
    }

    /** Compared in PHP, among the group's siblings, so the answer does not depend on the database collation. */
    protected function assertNameFree(CustomerGroup $group, string $name): void
    {
        $folded = mb_strtolower($name);
        $query = $group->siblings();
        if ($group->exists) {
            $query->whereKeyNot($group->getKey());
        }

        foreach ($query->pluck('name') as $stored) {
            if (mb_strtolower(trim((string) $stored)) === $folded) {
                $this->nameClash($name);
            }
        }
    }

    protected function save(CustomerGroup $group, string $name): void
    {
        try {
            $group->save();
        } catch (UniqueConstraintViolationException) {
            // A collation that also folds accents sees a clash that the PHP comparison did not.
            $this->nameClash($name);
        }
    }

    protected function nameClash(string $name): never
    {
        throw ValidationException::withMessages(['name' => "A customer group named {$name} already exists."]);
    }

    protected function lock(int|string $id): CustomerGroup
    {
        return $this->query()->lockForUpdate()->findOrFail($id);
    }

    /** @return array{name: string, description: ?string, is_default: bool} */
    protected function state(CustomerGroup $group): array
    {
        return [
            'name' => $group->name,
            'description' => $group->description,
            'is_default' => (bool) $group->is_default,
        ];
    }

    protected function newModel(): CustomerGroup
    {
        return Customers::make('customer_group');
    }

    protected function query(): Builder
    {
        return Customers::model('customer_group')::query()->withoutGlobalScopes();
    }
}
