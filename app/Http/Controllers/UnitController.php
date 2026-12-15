<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class UnitController extends Controller
{
    public function index(Request $request)
    {
        $query = Unit::with('categories:id,name')->orderBy('name');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        return Inertia::render('Units/Index', [
            'units' => $query->paginate(15)->withQueryString(),
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    public function create()
    {
        return Inertia::render('Units/Create', [
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateUnit($request);
        $unit = Unit::create(collect($validated)->except('category_ids')->all());
        $unit->categories()->sync($validated['category_ids'] ?? []);

        return redirect()->route('units.index')->with('success', 'Unit created successfully.');
    }

    public function show(Unit $unit)
    {
        return Inertia::render('Units/Show', [
            'unit' => $unit->load('categories:id,name'),
        ]);
    }

    public function edit(Unit $unit)
    {
        return Inertia::render('Units/Edit', [
            'unit' => $unit->load('categories:id,name'),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Unit $unit)
    {
        $validated = $this->validateUnit($request, $unit);
        $unit->update(collect($validated)->except('category_ids')->all());
        $unit->categories()->sync($validated['category_ids'] ?? []);

        return redirect()->route('units.index')->with('success', 'Unit updated successfully.');
    }

    public function destroy(Unit $unit)
    {
        if ($unit->items()->exists()) {
            return back()->with('error', 'Cannot delete a unit that is linked to products.');
        }

        $unit->categories()->detach();
        $unit->delete();

        return redirect()->route('units.index')->with('success', 'Unit deleted successfully.');
    }

    public function toggleStatus(Unit $unit)
    {
        $unit->update(['is_active' => !$unit->is_active]);

        return back()->with('success', 'Unit status updated.');
    }

    /**
     * API: units allowed for a category.
     */
    public function byCategory(Request $request)
    {
        $validated = $request->validate([
            'category_id' => 'required|exists:categories,id',
        ]);

        $units = Unit::active()
            ->whereHas('categories', fn ($q) => $q->where('categories.id', $validated['category_id']))
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'allows_decimal']);

        return response()->json(['units' => $units]);
    }

    private function validateUnit(Request $request, ?Unit $unit = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('units', 'name')->ignore($unit?->id),
            ],
            'code' => 'nullable|string|max:32',
            'allows_decimal' => 'boolean',
            'is_active' => 'boolean',
            'category_ids' => 'nullable|array',
            'category_ids.*' => 'exists:categories,id',
        ]);
    }
}
