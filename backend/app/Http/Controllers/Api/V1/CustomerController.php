<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class CustomerController extends Controller
{
    /**
     * Customers, most recently in touch first, with how many tickets each has open.
     */
    public function index(Request $request, Workspace $workspace): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [Customer::class, $workspace]);
        $filters = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $customers = $workspace->customers()
            ->search($filters['q'] ?? null)
            ->withCount(['tickets', 'openTickets'])
            ->orderByRaw('last_contacted_at is null')
            ->orderByDesc('last_contacted_at')
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 25)
            ->withQueryString();

        return CustomerResource::collection($customers);
    }

    public function show(Workspace $workspace, Customer $customer): CustomerResource
    {
        Gate::authorize('view', $customer);

        return CustomerResource::make($customer->loadCount(['tickets', 'openTickets']));
    }

    public function update(UpdateCustomerRequest $request, Workspace $workspace, Customer $customer): CustomerResource
    {
        $customer->update($request->validated());

        return CustomerResource::make($customer->loadCount(['tickets', 'openTickets']));
    }
}
