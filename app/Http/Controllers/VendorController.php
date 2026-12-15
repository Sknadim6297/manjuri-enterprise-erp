<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use App\Support\GstinRules;
use Illuminate\Http\Request;
use Inertia\Inertia;

class VendorController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Vendor::query();

        // Search functionality
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('vend_id', 'like', "%{$search}%")
                  ->orWhere('mobile_number', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%")
                  ->orWhere('supply_of_goods', 'like', "%{$search}%");
            });
        }

        // Date range filtering
        if ($request->filled('from_date')) {
            $query->whereDate('created_at', '>=', $request->from_date);
        }

        if ($request->filled('to_date')) {
            $query->whereDate('created_at', '<=', $request->to_date);
        }

        $vendors = $query->orderBy('created_at', 'desc')->paginate(10);
        
        return Inertia::render('Vendors/Index', [
            'vendors' => $vendors,
            'filters' => $request->only(['search', 'from_date', 'to_date'])
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('Vendors/Create');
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
            'shipping_address' => 'nullable|string',
            'pincode' => 'required|digits:6',
            'location' => 'required|string|max:255',
            'state' => 'nullable|string|max:100',
            'state_code' => 'nullable|string|max:4',
            'alternate_mobile' => 'nullable|string|max:10',
            'supply_of_goods' => 'required|string|max:255',
            'gst_number' => GstinRules::forParty($request),
            'is_gst_registered' => 'boolean',
            'opening_balance' => 'nullable|numeric',
            'is_active' => 'boolean',
        ], GstinRules::messages());

        Vendor::create([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'mobile_number' => $validated['mobile_number'],
            'address' => $validated['address'],
            'shipping_address' => $validated['shipping_address'] ?? null,
            'pincode' => $validated['pincode'],
            'location' => $validated['location'],
            'state' => $validated['state'] ?? null,
            'state_code' => \App\Support\IndianStates::normalize(
                $validated['state_code'] ?? null,
                $validated['state'] ?? null
            ) ?: ($validated['state_code'] ?? null),
            'alternate_mobile' => $validated['alternate_mobile'] ?? null,
            'supply_of_goods' => $validated['supply_of_goods'],
            'gst_number' => $validated['gst_number'] ?? null,
            'is_gst_registered' => $request->boolean('is_gst_registered'),
            'opening_balance' => $validated['opening_balance'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('vendors.index')
            ->with('success', 'Vendor created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Vendor $vendor)
    {
        return Inertia::render('Vendors/Show', [
            'vendor' => $vendor
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Vendor $vendor)
    {
        return Inertia::render('Vendors/Edit', [
            'vendor' => $vendor
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Vendor $vendor)
    {
        $request->merge([
            'gst_number' => GstinRules::normalize($request->input('gst_number')),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile_number' => 'required|string|max:10',
            'address' => 'required|string',
            'shipping_address' => 'nullable|string',
            'pincode' => 'required|digits:6',
            'location' => 'required|string|max:255',
            'state' => 'nullable|string|max:100',
            'state_code' => 'nullable|string|max:4',
            'alternate_mobile' => 'nullable|string|max:10',
            'supply_of_goods' => 'required|string|max:255',
            'gst_number' => GstinRules::forParty($request),
            'is_gst_registered' => 'boolean',
            'opening_balance' => 'nullable|numeric',
            'is_active' => 'boolean',
        ], GstinRules::messages());

        $vendor->update([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'mobile_number' => $validated['mobile_number'],
            'address' => $validated['address'],
            'shipping_address' => $validated['shipping_address'] ?? null,
            'pincode' => $validated['pincode'],
            'location' => $validated['location'],
            'state' => $validated['state'] ?? null,
            'state_code' => \App\Support\IndianStates::normalize(
                $validated['state_code'] ?? null,
                $validated['state'] ?? null
            ) ?: ($validated['state_code'] ?? null),
            'alternate_mobile' => $validated['alternate_mobile'] ?? null,
            'supply_of_goods' => $validated['supply_of_goods'],
            'gst_number' => $validated['gst_number'] ?? null,
            'is_gst_registered' => $request->boolean('is_gst_registered'),
            'opening_balance' => $validated['opening_balance'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('vendors.index')
            ->with('success', 'Vendor updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Vendor $vendor)
    {
        $vendor->delete();

        return redirect()->route('vendors.index')
            ->with('success', 'Vendor deleted successfully.');
    }
}
