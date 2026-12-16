<?php

namespace App\Http\Controllers;

use App\Models\GstMaster;
use App\Services\GstCalculationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class GstMasterController extends Controller
{
    public function index(Request $request)
    {
        $query = GstMaster::query()->orderBy('tax_name');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('tax_name', 'like', "%{$search}%")
                    ->orWhere('classification', 'like', "%{$search}%");
            });
        }

        if ($request->filled('classification')) {
            $query->where('classification', $request->classification);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        $gstMasters = $query->paginate(15)->withQueryString();
        $gstMasters->getCollection()->transform(fn (GstMaster $master) => $this->withConfigurationStatus($master));

        return Inertia::render('GstMaster/Index', [
            'gstMasters' => $gstMasters,
            'filters' => $request->only(['search', 'classification', 'status']),
            'classifications' => GstMaster::CLASSIFICATIONS,
        ]);
    }

    public function create()
    {
        return Inertia::render('GstMaster/Create', [
            'classifications' => GstMaster::CLASSIFICATIONS,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateGst($request);
        GstMaster::create($validated);

        return redirect()->route('gst-masters.index')->with('success', 'GST master created successfully.');
    }

    public function show(GstMaster $gstMaster)
    {
        return Inertia::render('GstMaster/Show', [
            'gstMaster' => $this->withConfigurationStatus($gstMaster),
        ]);
    }

    public function edit(GstMaster $gstMaster)
    {
        return Inertia::render('GstMaster/Edit', [
            'gstMaster' => $this->withConfigurationStatus($gstMaster),
            'classifications' => GstMaster::CLASSIFICATIONS,
        ]);
    }

    public function update(Request $request, GstMaster $gstMaster)
    {
        $validated = $this->validateGst($request);
        $gstMaster->update($validated);

        return redirect()->route('gst-masters.index')->with('success', 'GST master updated successfully.');
    }

    public function destroy(GstMaster $gstMaster)
    {
        if ($gstMaster->items()->exists()) {
            return back()->with('error', 'Cannot delete a GST master linked to products.');
        }

        $gstMaster->delete();

        return redirect()->route('gst-masters.index')->with('success', 'GST master deleted successfully.');
    }

    public function toggleStatus(GstMaster $gstMaster)
    {
        $gstMaster->update(['is_active' => !$gstMaster->is_active]);

        return back()->with('success', 'GST master status updated.');
    }

    private function validateGst(Request $request): array
    {
        $validated = $request->validate([
            'tax_name' => 'required|string|max:255',
            'classification' => ['required', Rule::in(GstMaster::CLASSIFICATIONS)],
            'gst_percentage' => 'nullable|numeric|min:0|max:100',
            'cgst_percentage' => 'nullable|numeric|min:0|max:100',
            'sgst_percentage' => 'nullable|numeric|min:0|max:100',
            'igst_percentage' => 'nullable|numeric|min:0|max:100',
            'is_active' => 'boolean',
        ]);

        $gstService = app(GstCalculationService::class);
        $rateErrors = $gstService->validateMasterRates($validated['classification'], $validated);
        if ($rateErrors !== []) {
            throw ValidationException::withMessages($rateErrors);
        }

        $zeroTax = $gstService->isZeroRated($validated['classification']);

        if ($zeroTax) {
            $validated['gst_percentage'] = 0;
            $validated['cgst_percentage'] = 0;
            $validated['sgst_percentage'] = 0;
            $validated['igst_percentage'] = 0;
        } else {
            $validated['gst_percentage'] = (float) $validated['igst_percentage'];
            $validated['cgst_percentage'] = (float) $validated['cgst_percentage'];
            $validated['sgst_percentage'] = (float) $validated['sgst_percentage'];
            $validated['igst_percentage'] = (float) $validated['igst_percentage'];
        }

        $validated['is_active'] = $request->boolean('is_active', true);

        return $validated;
    }

    private function withConfigurationStatus(GstMaster $gstMaster): GstMaster
    {
        $errors = app(GstCalculationService::class)->validateMasterRates(
            $gstMaster->classification,
            $gstMaster->toArray()
        );
        $gstMaster->setAttribute('configuration_valid', $errors === []);

        return $gstMaster;
    }
}
