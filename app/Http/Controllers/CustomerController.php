<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Support\GstinRules;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CustomerController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Customer::query();

        // Search functionality
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('cust_id', 'like', "%{$search}%")
                  ->orWhere('mobile_number', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%")
                  ->orWhere('source', 'like', "%{$search}%");
            });
        }

        // Date range filtering
        if ($request->filled('from_date')) {
            $query->whereDate('created_at', '>=', $request->from_date);
        }

        if ($request->filled('to_date')) {
            $query->whereDate('created_at', '<=', $request->to_date);
        }

        $customers = $query->orderBy('created_at', 'desc')->paginate(10);
        
        return Inertia::render('Customers/Index', [
            'customers' => $customers,
            'filters' => $request->only(['search', 'from_date', 'to_date'])
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('Customers/Create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->merge([
            'gst_number' => GstinRules::normalize($request->input('gst_number')),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile_number' => 'required|string|max:10',
            'address' => 'required|string',
            'delivery_address' => 'nullable|string',
            'pincode' => 'required|digits:6',
            'location' => 'required|string|max:255',
            'state' => 'nullable|string|max:100',
            'state_code' => 'nullable|string|max:4',
            'alternate_mobile' => 'nullable|string|max:10',
            'source' => 'required|string|max:255',
            'gst_number' => GstinRules::forParty($request),
            'is_gst_registered' => 'boolean',
            'opening_balance' => 'nullable|numeric',
            'is_active' => 'boolean',
        ], GstinRules::messages());

        Customer::create([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'mobile_number' => $validated['mobile_number'],
            'address' => $validated['address'],
            'delivery_address' => $validated['delivery_address'] ?? null,
            'pincode' => $validated['pincode'],
            'location' => $validated['location'],
            'state' => $validated['state'] ?? null,
            'state_code' => \App\Support\IndianStates::normalize(
                $validated['state_code'] ?? null,
                $validated['state'] ?? null
            ) ?: ($validated['state_code'] ?? null),
            'alternate_mobile' => $validated['alternate_mobile'] ?? null,
            'source' => $validated['source'],
            'gst_number' => $validated['gst_number'] ?? null,
            'is_gst_registered' => $request->boolean('is_gst_registered'),
            'opening_balance' => $validated['opening_balance'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('customers.index')
            ->with('success', 'Customer created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Customer $customer)
    {
        $customer->load(['invoices' => function ($query) {
            $query->orderBy('created_at', 'desc');
        }]);

        return Inertia::render('Customers/Show', [
            'customer' => $customer
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Customer $customer)
    {
        return Inertia::render('Customers/Edit', [
            'customer' => $customer
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Customer $customer)
    {
        $request->merge([
            'gst_number' => GstinRules::normalize($request->input('gst_number')),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile_number' => 'required|string|max:10',
            'address' => 'required|string',
            'delivery_address' => 'nullable|string',
            'pincode' => 'required|digits:6',
            'location' => 'required|string|max:255',
            'state' => 'nullable|string|max:100',
            'state_code' => 'nullable|string|max:4',
            'alternate_mobile' => 'nullable|string|max:10',
            'source' => 'required|string|max:255',
            'gst_number' => GstinRules::forParty($request),
            'is_gst_registered' => 'boolean',
            'opening_balance' => 'nullable|numeric',
            'is_active' => 'boolean',
        ], GstinRules::messages());

        $customer->update([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'mobile_number' => $validated['mobile_number'],
            'address' => $validated['address'],
            'delivery_address' => $validated['delivery_address'] ?? null,
            'pincode' => $validated['pincode'],
            'location' => $validated['location'],
            'state' => $validated['state'] ?? null,
            'state_code' => \App\Support\IndianStates::normalize(
                $validated['state_code'] ?? null,
                $validated['state'] ?? null
            ) ?: ($validated['state_code'] ?? null),
            'alternate_mobile' => $validated['alternate_mobile'] ?? null,
            'source' => $validated['source'],
            'gst_number' => $validated['gst_number'] ?? null,
            'is_gst_registered' => $request->boolean('is_gst_registered'),
            'opening_balance' => $validated['opening_balance'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('customers.index')
            ->with('success', 'Customer updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Customer $customer)
    {
        $customer->delete();

        return redirect()->route('customers.index')
            ->with('success', 'Customer deleted successfully.');
    }
}
