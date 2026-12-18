<?php

namespace App\Support\Customers\Http;

use App\Support\Customers\CustomerWriter;
use App\Support\Customers\Customers;
use App\Support\Customers\Models\Customer;
use App\Support\Customers\Models\CustomerAddress;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * The address page and doors of one customer. Each needs customers.edit. Every address is looked
 * up under the customer in the route, so another customer's address is a 404. The posted fields
 * go to the writer, which refuses any key that is not an address field (an id, a customer id),
 * and the browser goes back to the customer page.
 */
class CustomerAddressController extends Controller
{
    public function __construct(protected CustomerWriter $writer) {}

    public function create(Request $request, string $customer): View
    {
        $this->authorize($request, 'customers.view');

        return $this->page($this->customer($customer), null);
    }

    public function edit(Request $request, string $customer, string $address): View
    {
        $this->authorize($request, 'customers.view');
        $found = $this->customer($customer);

        return $this->page($found, $this->address($found, $address));
    }

    public function store(Request $request, string $customer): RedirectResponse
    {
        $this->authorize($request);
        $found = $this->customer($customer);
        $this->writer->saveAddress($found, null, $this->fields($request));

        return $this->back($found)->with('status', 'Address added.');
    }

    public function update(Request $request, string $customer, string $address): RedirectResponse
    {
        $this->authorize($request);
        $found = $this->customer($customer);
        $this->writer->saveAddress($found, (int) $this->address($found, $address)->getKey(), $this->fields($request));

        return $this->back($found)->with('status', 'Address saved.');
    }

    public function destroy(Request $request, string $customer, string $address): RedirectResponse
    {
        $this->authorize($request);
        $found = $this->customer($customer);
        $this->writer->deleteAddress($found, (int) $this->address($found, $address)->getKey());

        return $this->back($found)->with('status', 'Address deleted.');
    }

    public function makeDefault(Request $request, string $customer, string $address): RedirectResponse
    {
        $this->authorize($request);
        $found = $this->customer($customer);
        $this->writer->makeDefaultAddress($found, (int) $this->address($found, $address)->getKey());

        return $this->back($found)->with('status', 'Default address set.');
    }

    protected function page(Customer $customer, ?CustomerAddress $address): View
    {
        return view('customers::customers.address', ['customer' => $customer, 'address' => $address]);
    }

    protected function back(Customer $customer): RedirectResponse
    {
        return redirect()->to(Customers::url('customers.edit', [$customer->getKey(), 'tab' => 'addresses']));
    }

    /**
     * The posted fields, without the form's own keys.
     *
     * @return array<string, mixed>
     */
    protected function fields(Request $request): array
    {
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();

        return array_diff_key($body, array_flip(CustomerController::FORM_KEYS));
    }

    protected function authorize(Request $request, string $ability = 'customers.edit'): void
    {
        abort_unless(Gate::forUser($request->user(config('customers.guard')))->allows($ability), 403);
    }

    protected function customer(string $id): Customer
    {
        return Customers::model('customer')::query()->withoutGlobalScopes()->findOrFail((int) $id);
    }

    /** Only under this customer: another customer's address is not found. */
    protected function address(Customer $customer, string $id): CustomerAddress
    {
        return Customers::model('customer_address')::query()->withoutGlobalScopes()
            ->where('customer_id', $customer->getKey())->findOrFail((int) $id);
    }
}
