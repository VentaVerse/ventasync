<?php

namespace App\Support\Customers\Http;

use App\Support\Customers\CustomerGroupUsage;
use App\Support\Customers\Customers;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * The customer group list and page. They only read; every form on them posts to
 * CustomerGroupController. Seeing them needs customer-groups.view; the form and the default and
 * delete controls show only with customer-groups.edit, and a reader sees the values read only.
 */
class CustomerGroupPagesController extends Controller
{
    /** The longest search kept; more is cut, never refused. */
    public const SEARCH_MAX = 200;

    /** The page sizes the list offers besides its own (customers.per_page.groups). */
    public const PAGE_SIZES = [20, 50, 100];

    public function __construct(protected CustomerGroupUsage $usage) {}

    public function index(Request $request): View
    {
        $gate = $this->gate($request, 'customer-groups.view');
        $search = self::search($request->query('q'));

        $query = $this->groups();
        if ($search !== null) {
            $query->whereRaw("name LIKE ? ESCAPE '!'", ['%'.self::escapeLike($search).'%']);
        }
        $groups = $query->orderByDesc('is_default')->orderBy('name')->orderBy('id')
            ->paginate(self::perPage($request, 'groups'))
            ->withQueryString();

        $counts = $this->usage->counts($groups->getCollection()->map(fn ($group): int => (int) $group->getKey())->all());

        return view('customers::customer-groups.index', [
            'groups' => $groups,
            'usage' => $counts,
            'kinds' => $this->kindsInUse($counts),
            'search' => $search,
            'filtered' => $search !== null,
            'perPage' => self::defaultPerPage('groups'),
            'mayEdit' => $gate->allows('customer-groups.edit'),
        ]);
    }

    public function create(Request $request): View
    {
        $gate = $this->gate($request, 'customer-groups.view');

        return view('customers::customer-groups.edit', ['group' => null, 'used' => [], 'mayEdit' => $gate->allows('customer-groups.edit')]);
    }

    public function edit(Request $request, string $group): View
    {
        $gate = $this->gate($request, 'customer-groups.view');
        $found = $this->groups()->findOrFail((int) $group);
        $id = (int) $found->getKey();

        return view('customers::customer-groups.edit', [
            'group' => $found,
            'used' => $this->usage->phrases($this->usage->counts([$id])[$id]),
            'mayEdit' => $gate->allows('customer-groups.edit'),
        ]);
    }

    /**
     * The kinds that any group on this page is used by, in their registered order, so a list
     * never draws a column of zeros.
     *
     * @param  array<int, array<string, int>>  $counts
     * @return array<string, array{0: string, 1: string}>
     */
    protected function kindsInUse(array $counts): array
    {
        return array_filter(
            $this->usage->kinds(),
            fn (string $kind): bool => collect($counts)->contains(fn (array $row): bool => ($row[$kind] ?? 0) > 0),
            ARRAY_FILTER_USE_KEY,
        );
    }

    protected function groups(): Builder
    {
        return Customers::model('customer_group')::query()->withoutGlobalScopes();
    }

    /** The signed-in admin's gate, after a 403 for one without the ability. */
    protected function gate(Request $request, string $ability): \Illuminate\Contracts\Auth\Access\Gate
    {
        $gate = Gate::forUser($this->actor($request));
        abort_unless($gate->allows($ability), 403);

        return $gate;
    }

    protected function actor(Request $request): ?Authenticatable
    {
        return $request->user(config('customers.guard'));
    }

    /** A trimmed search of at most SEARCH_MAX characters, or null when blank. */
    public static function search(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, self::SEARCH_MAX);
    }

    /** The rows per page asked for (per_page) when it is one the list offers, else the list's own. */
    public static function perPage(Request $request, string $list): int
    {
        $default = self::defaultPerPage($list);
        $asked = $request->query('per_page');
        $allowed = [...self::PAGE_SIZES, $default];

        return is_string($asked) && ctype_digit($asked) && in_array((int) $asked, $allowed, true) ? (int) $asked : $default;
    }

    public static function defaultPerPage(string $list): int
    {
        return max(1, (int) config("customers.per_page.{$list}", 20));
    }

    /** LIKE wildcards typed by a person are literal characters, escaped with ! on every database. */
    public static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
