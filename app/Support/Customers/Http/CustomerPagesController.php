<?php

namespace App\Support\Customers\Http;

use App\Support\Customers\Contracts\CustomerOrders;
use App\Support\Customers\Contracts\CustomerRecordTabs;
use App\Support\Customers\CustomerGroups;
use App\Support\Customers\Customers;
use App\Support\NameSearch;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * The customer pages. They only read; every form on them posts to CustomerController or
 * CustomerAddressController. Seeing them needs customers.view; the write controls show only
 * with customers.edit, and a reader sees the values read only.
 */
class CustomerPagesController extends Controller
{
    /** The group choice that means a customer with no group. */
    public const NO_GROUP = 'none';

    /** How many of a customer's orders the page lists. */
    public const ORDERS_SHOWN = 10;

    public function index(Request $request): View
    {
        $gate = $this->gate($request, 'customers.view');
        $search = CustomerGroupPagesController::search($request->query('q'));
        $groupNames = $this->groupNames();
        $group = $this->groupFilter($request->query('group'), $groupNames);
        $enabled = $this->enabledFilter($request->query('enabled'));

        $query = Customers::model('customer')::query()->withoutGlobalScopes()
            ->withCount(['orders' => fn (Builder $orders) => $orders->withoutGlobalScopes()]);
        $this->narrow($query, $search, $group, $enabled);

        $customers = $query->orderByDesc($query->getModel()->qualifyColumn('id'))
            ->paginate(CustomerGroupPagesController::perPage($request, 'customers'))
            ->withQueryString();

        return view('customers::customers.index', [
            'customers' => $customers,
            'search' => $search,
            'group' => $group,
            'enabled' => $enabled,
            'filtered' => $search !== null || $group !== null || $enabled !== null,
            'groupNames' => $groupNames,
            'perPage' => CustomerGroupPagesController::defaultPerPage('customers'),
            'mayEdit' => $gate->allows('customers.edit'),
        ]);
    }

    public function create(Request $request, CustomerGroups $groups): View
    {
        $this->gate($request, 'customers.edit');

        return $this->record($request, null, $groups->defaultId());
    }

    public function edit(Request $request, string $customer): View
    {
        $this->gate($request, 'customers.view');
        $found = Customers::model('customer')::query()->withoutGlobalScopes()->findOrFail((int) $customer);

        return $this->record($request, $found, null);
    }

    /**
     * Both pages: read only without customers.edit. The Orders tab shows only to a reader the
     * app's CustomerOrders lets see orders; an app without orders has none.
     */
    protected function record(Request $request, ?Model $customer, ?int $defaultGroup): View
    {
        $by = $this->actor($request);
        $orders = app(CustomerOrders::class);
        $latest = $customer !== null && $orders->visibleTo($by)
            ? $orders->forCustomer($customer, self::ORDERS_SHOWN)
            : null;

        $mayEdit = Gate::forUser($by)->allows('customers.edit');

        return view('customers::customers.edit', [
            'customer' => $customer,
            'addresses' => $customer?->addresses()->orderByDesc('is_default')->orderBy('id')->get() ?? collect(),
            'orders' => $latest,
            'defaultGroup' => $defaultGroup,
            'groupNames' => $this->groupNames(),
            'mayEdit' => $mayEdit,
            'appTabs' => $customer === null ? [] : app(CustomerRecordTabs::class)->tabs($customer, $mayEdit),
        ]);
    }

    /** @return array<int, string> id => name, by name */
    protected function groupNames(): array
    {
        return Customers::model('customer_group')::query()->withoutGlobalScopes()
            ->orderBy('name')->orderBy('id')->pluck('name', 'id')->all();
    }

    /** An id of a group that is there, the no-group choice, or null. */
    protected function groupFilter(mixed $value, array $groups): ?string
    {
        if ($value === self::NO_GROUP) {
            return self::NO_GROUP;
        }

        return is_string($value) && ctype_digit($value) && isset($groups[(int) $value]) ? (string) (int) $value : null;
    }

    /** '1', '0' or null. */
    protected function enabledFilter(mixed $value): ?string
    {
        return $value === '1' || $value === '0' ? $value : null;
    }

    /**
     * Every word of the search must be in the name, in any order; the whole search may also be
     * part of the email or the telephone.
     */
    protected function narrow(Builder $query, ?string $search, ?string $group, ?string $enabled): void
    {
        $model = $query->getModel();
        if ($search !== null) {
            NameSearch::apply(
                $query,
                $search,
                [$model->qualifyColumn('email'), $model->qualifyColumn('telephone')],
                [$model->qualifyColumn('first_name'), $model->qualifyColumn('last_name')],
            );
        }
        if ($group === self::NO_GROUP) {
            $query->whereNull($model->qualifyColumn('customer_group_id'));
        } elseif ($group !== null) {
            $query->where($model->qualifyColumn('customer_group_id'), (int) $group);
        }
        if ($enabled !== null) {
            $query->where($model->qualifyColumn('enabled'), $enabled === '1');
        }
    }

    /** The signed-in admin's gate, after a 403 for one without the ability. */
    protected function gate(Request $request, string $ability): GateContract
    {
        $gate = Gate::forUser($this->actor($request));
        abort_unless($gate->allows($ability), 403);

        return $gate;
    }

    protected function actor(Request $request): ?Authenticatable
    {
        return $request->user(config('customers.guard'));
    }
}
