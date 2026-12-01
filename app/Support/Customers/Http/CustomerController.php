<?php

namespace App\Support\Customers\Http;

use App\Support\Customers\CustomerWriter;
use App\Support\Customers\Customers;
use App\Support\Customers\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * The customer doors: add, save and delete. Each one needs customers.edit, hands the posted
 * fields to the writer, which refuses any key that neither the shared rules nor the app's fields
 * declare, and goes back with a status. A field that is not posted is left as stored.
 */
class CustomerController extends Controller
{
    /** What a form post carries besides the fields. */
    public const FORM_KEYS = ['_token', '_method', '_form'];

    public function __construct(protected CustomerWriter $writer) {}

    public function store(Request $request): RedirectResponse
    {
        $this->authorize($request);
        $customer = $this->writer->create($this->fields($request));

        return redirect()->to(Customers::url('customers.edit', $customer->getKey()))->with('status', 'Customer added.');
    }

    public function update(Request $request, string $customer): RedirectResponse
    {
        $this->authorize($request);
        $found = $this->find($customer);
        $this->writer->update($found, $this->fields($request));

        return redirect()->to(Customers::url('customers.edit', $found->getKey()))->with('status', 'Customer saved.');
    }

    /** Its addresses go with it; its orders stay, with no customer. */
    public function destroy(Request $request, string $customer): RedirectResponse
    {
        $this->authorize($request);
        $this->writer->delete($this->find($customer));

        return redirect()->to(Customers::url('customers.index'))->with('status', 'Customer deleted.');
    }

    /**
     * The posted fields, without the form's own keys. A blank password or a blank group comes in
     * as null.
     *
     * @return array<string, mixed>
     */
    protected function fields(Request $request): array
    {
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();

        return array_diff_key($body, array_flip(self::FORM_KEYS));
    }

    protected function authorize(Request $request): void
    {
        abort_unless(Gate::forUser($request->user(config('customers.guard')))->allows('customers.edit'), 403);
    }

    protected function find(string $id): Customer
    {
        return Customers::model('customer')::query()->withoutGlobalScopes()->findOrFail((int) $id);
    }
}
