<?php

namespace App\Support\Customers\Http;

use App\Support\Customers\CustomerGroups;
use App\Support\Customers\Customers;
use App\Support\Customers\Models\CustomerGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * The customer group doors. Each one needs customer-groups.edit, makes one CustomerGroups call
 * acting as the signed-in admin and goes back with a status. A refusal goes back with the
 * writer's own message, keyed by field (a delete or default refusal on group or is_default).
 */
class CustomerGroupController extends Controller
{
    public function __construct(protected CustomerGroups $groups) {}

    public function store(Request $request): RedirectResponse
    {
        $group = $this->writer($request)->create($this->fields($request));

        return redirect()->to(Customers::url('customer-groups.edit', $group->getKey()))
            ->with('status', 'The customer group was created.');
    }

    public function update(Request $request, string $group): RedirectResponse
    {
        $writer = $this->writer($request);
        $found = $this->find($group);
        $writer->update($found, $this->fields($request));

        return redirect()->to(Customers::url('customer-groups.edit', $found->getKey()))
            ->with('status', 'The customer group was saved.');
    }

    public function makeDefault(Request $request, string $group): RedirectResponse
    {
        $writer = $this->writer($request);
        $writer->makeDefault($this->find($group));

        return back()->with('status', 'The default customer group was changed.');
    }

    public function destroy(Request $request, string $group): RedirectResponse
    {
        $writer = $this->writer($request);
        $writer->delete($this->find($group));

        return redirect()->to(Customers::url('customer-groups.index'))->with('status', 'The customer group was deleted.');
    }

    /**
     * The fields the form sends. Default is sent only when it is on: the form cannot turn the
     * default off (another group is made the default instead), and an absent box means no change.
     *
     * @return array<string, mixed>
     */
    protected function fields(Request $request): array
    {
        $data = $request->only(['name', 'description']);
        if ($request->boolean('is_default')) {
            $data['is_default'] = true;
        }

        return $data;
    }

    /** The writer acting as the signed-in admin, after a 403 for one without the ability. */
    protected function writer(Request $request): CustomerGroups
    {
        $user = $request->user(config('customers.guard'));
        abort_unless(Gate::forUser($user)->allows(CustomerGroups::ABILITY), 403);

        return $this->groups->actingAs($user);
    }

    protected function find(string $id): CustomerGroup
    {
        return Customers::model('customer_group')::query()->withoutGlobalScopes()->findOrFail((int) $id);
    }
}
