<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\GstMaster;
use App\Models\Item;
use App\Models\Stock;
use App\Models\StockAdjustment;
use App\Models\Unit;
use App\Services\GstCalculationService;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ItemController extends Controller
{
    public function index(Request $request)
    {
        $query = Item::with([
            'category:id,name,discount_percentage',
            'primaryUnit:id,name,allows_decimal',
            'gstMaster:id,tax_name,classification,gst_percentage,igst_percentage',
        ])->orderBy('created_at', 'desc');

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $searchTerms = $this->extractSearchTerms($search);

            $query->where(function ($q) use ($search, $searchTerms) {
                $q->where('item_code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('hsn_code', 'like', "%{$search}%")
                    ->orWhere('unit_type', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('category', function ($categoryQuery) use ($search) {
                        $categoryQuery->where('name', 'like', "%{$search}%");
                    });

                if (!empty($searchTerms)) {
                    $q->orWhere(function ($termQuery) use ($searchTerms) {
                        foreach ($searchTerms as $term) {
                            $likeTerm = "%{$term}%";
                            $termQuery->where(function ($singleTermQuery) use ($likeTerm) {
                                $singleTermQuery->whereRaw('LOWER(name) like ?', [$likeTerm])
                                    ->orWhereRaw('LOWER(item_code) like ?', [$likeTerm])
                                    ->orWhereRaw('LOWER(hsn_code) like ?', [$likeTerm])
                                    ->orWhereRaw('LOWER(unit_type) like ?', [$likeTerm])
                                    ->orWhereRaw('LOWER(description) like ?', [$likeTerm])
                                    ->orWhereHas('category', function ($categoryQuery) use ($likeTerm) {
                                        $categoryQuery->whereRaw('LOWER(name) like ?', [$likeTerm]);
                                    });
                            });
                        }
                    });
                }
            });
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        return Inertia::render('Items/Index', [
            'items' => $query->with('stocks:id,item_id,unit_id,unit,quantity_on_hand')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (Item $item) => array_merge($item->toArray(), [
                    'current_stock' => $this->currentStockForItem($item),
                ])),
            'filters' => $request->only(['search', 'status', 'category_id']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create()
    {
        return Inertia::render('Items/Create', [
            'categories' => Category::where('is_active', true)
                ->with(['units' => fn ($q) => $q->where('units.is_active', true)->orderBy('name')])
                ->orderBy('name')
                ->get(['id', 'name', 'discount_percentage']),
            'gstMasters' => GstMaster::active()->orderBy('tax_name')->get(),
            'canManageStock' => Auth::user()?->hasPermission('stock_management') ?? false,
        ]);
    }

    public function store(Request $request)
    {
        $request->merge([
            'name' => $this->normalizeItemName($request->input('name')),
        ]);

        $validated = $this->validateProduct($request);
        $this->assertCategoryUnits($validated);
        $this->assertStockPermission($validated, null);

        DB::transaction(function () use ($validated) {
            $unit = Unit::find($validated['primary_unit_id']);
            $gstMaster = !empty($validated['gst_master_id'])
                ? GstMaster::find($validated['gst_master_id'])
                : null;

            $payload = $this->mapProductPayload($validated, $unit, $gstMaster);
            $payload['created_by'] = Auth::id();
            $payload['updated_by'] = Auth::id();
            $payload['is_active'] = true;

            $item = Item::create($payload);
            $item->units()->sync($validated['allowed_unit_ids']);

            $this->syncOpeningStock($item, 0, (float) ($validated['minimum_stock'] ?? 0));
            $this->setCurrentStock($item, (float) ($validated['current_stock'] ?? 0), $unit);
        });

        return redirect()->route('items.index')->with('success', 'Product created successfully.');
    }

    public function show(Item $item)
    {
        return Inertia::render('Items/Show', [
            'item' => $item->load(
                'creator',
                'updater',
                'category',
                'primaryUnit',
                'secondaryUnit',
                'gstMaster',
                'units',
                'stocks.unitRef'
            ),
            'stockAdjustments' => StockAdjustment::with(['authorizedBy:id,name', 'unit:id,name'])
                ->where('item_id', $item->id)
                ->latest()
                ->get(),
        ]);
    }

    public function edit(Item $item)
    {
        $item->load(['units:id,name,allows_decimal', 'primaryUnit', 'secondaryUnit', 'gstMaster', 'stocks:id,item_id,unit_id,unit,quantity_on_hand']);
        $item->setAttribute('current_stock', $this->currentStockForItem($item));

        return Inertia::render('Items/Edit', [
            'item' => $item,
            'categories' => Category::query()
                ->where(function ($q) use ($item) {
                    $q->where('is_active', true)->orWhere('id', $item->category_id);
                })
                ->with(['units' => fn ($q) => $q->orderBy('name')])
                ->orderBy('name')
                ->get(['id', 'name', 'discount_percentage']),
            'gstMasters' => GstMaster::query()
                ->where(function ($q) use ($item) {
                    $q->where('is_active', true)->orWhere('id', $item->gst_master_id);
                })
                ->orderBy('tax_name')
                ->get(),
            'canManageStock' => Auth::user()?->hasPermission('stock_management') ?? false,
        ]);
    }

    public function update(Request $request, Item $item)
    {
        $request->merge([
            'name' => $this->normalizeItemName($request->input('name')),
        ]);

        $validated = $this->validateProduct($request, $item);
        $this->assertCategoryUnits($validated);
        $this->assertStockPermission($validated, $item);

        DB::transaction(function () use ($validated, $item) {
            $unit = Unit::find($validated['primary_unit_id']);
            $gstMaster = !empty($validated['gst_master_id'])
                ? GstMaster::find($validated['gst_master_id'])
                : null;

            $payload = $this->mapProductPayload($validated, $unit, $gstMaster);
            $payload['updated_by'] = Auth::id();
            if (array_key_exists('is_active', $validated)) {
                $payload['is_active'] = (bool) $validated['is_active'];
            }

            $item->update($payload);
            $item->units()->sync($validated['allowed_unit_ids']);

            $this->syncOpeningStock($item, 0, (float) ($validated['minimum_stock'] ?? 0));
            $unit = Unit::find($validated['primary_unit_id']);
            if (Auth::user()?->hasPermission('stock_management')) {
                $this->setCurrentStock($item, (float) ($validated['current_stock'] ?? $this->currentStockForItem($item)), $unit);
            }
        });

        return redirect()->route('items.index')->with('success', 'Product updated successfully.');
    }

    public function destroy(Item $item)
    {
        if ($item->stocks()->where('quantity_on_hand', '>', 0)->exists() || $item->purchaseBillItems()->exists()) {
            return redirect()->route('items.index')->with('error', 'Cannot delete product that has stock or purchase records.');
        }

        $item->units()->detach();
        $item->delete();

        return redirect()->route('items.index')->with('success', 'Product deleted successfully.');
    }

    public function getActive()
    {
        return response()->json(
            Item::active()
                ->with([
                    'category:id,name,discount_percentage',
                    'primaryUnit:id,name,allows_decimal',
                    'gstMaster:id,tax_name,classification,gst_percentage,cgst_percentage,sgst_percentage,igst_percentage,is_active',
                ])
                ->get([
                    'id',
                    'item_code',
                    'name',
                    'category_id',
                    'hsn_code',
                    'unit_type',
                    'primary_unit_id',
                    'default_unit_price',
                    'selling_rate',
                    'purchase_rate',
                    'default_discount_percentage',
                    'gst_percentage',
                    'gst_master_id',
                    'gst_classification',
                ])
        );
    }

    public function checkDuplicate(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'item_id' => 'nullable|integer|exists:items,id',
        ]);

        $itemName = $this->normalizeItemName($validated['name']);
        $ignoreItemId = $validated['item_id'] ?? null;

        $query = Item::query();
        if ($ignoreItemId) {
            $query->where('id', '!=', $ignoreItemId);
        }

        $existingItem = $query
            ->get(['id', 'item_code', 'name'])
            ->first(fn ($item) => $this->normalizeItemName($item->name) === $itemName);

        return response()->json([
            'exists' => (bool) $existingItem,
            'message' => $existingItem
                ? 'This product already exists. Please use a different product name.'
                : null,
            'item' => $existingItem,
        ]);
    }

    private function validateProduct(Request $request, ?Item $item = null): array
    {
        $nameRules = [
            'required',
            'string',
            'max:255',
            function ($attribute, $value, $fail) use ($item) {
                $normalizedName = $this->normalizeItemName($value);
                $query = Item::query();
                if ($item) {
                    $query->where('id', '!=', $item->id);
                }
                $alreadyExists = $query->get(['id', 'name'])->contains(
                    fn ($existing) => $this->normalizeItemName($existing->name) === $normalizedName
                );
                if ($alreadyExists) {
                    $fail('This product already exists. Please use a different product name.');
                }
            },
        ];

        if ($item) {
            $nameRules[] = Rule::unique('items', 'name')->ignore($item->id);
        } else {
            $nameRules[] = Rule::unique('items', 'name');
        }

        $validated = $request->validate([
            'name' => $nameRules,
            'category_id' => 'required|exists:categories,id',
            'hsn_code' => 'nullable|string|max:32',
            'description' => 'nullable|string|max:1000',
            'allowed_unit_ids' => 'required|array|min:1',
            'allowed_unit_ids.*' => 'exists:units,id',
            'primary_unit_id' => 'required|exists:units,id',
            'secondary_unit_id' => 'nullable|exists:units,id|different:primary_unit_id',
            'conversion_factor' => 'nullable|numeric|min:0.0001',
            'gst_master_id' => 'required|exists:gst_masters,id',
            'gst_classification' => ['nullable', Rule::in(GstMaster::CLASSIFICATIONS)],
            'gst_percentage' => 'nullable|numeric|min:0|max:100',
            'purchase_rate' => 'nullable|numeric|min:0',
            'selling_rate' => 'nullable|numeric|min:0',
            'default_unit_price' => 'nullable|numeric|min:0',
            'default_discount_percentage' => 'nullable|numeric|min:0|max:100',
            'opening_stock' => 'nullable|numeric|min:0',
            'current_stock' => 'nullable|numeric|min:0',
            'minimum_stock' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
        ], [
            'name.unique' => 'This product already exists. Please use a different product name.',
        ]);

        $gstMaster = GstMaster::find($validated['gst_master_id']);
        $rateErrors = app(GstCalculationService::class)->validateMasterRates($gstMaster->classification, $gstMaster->toArray());
        if ($rateErrors !== []) {
            throw ValidationException::withMessages([
                'gst_master_id' => 'The selected GST Master has incomplete or inconsistent rates. Correct it in GST Master before assigning it.',
            ]);
        }

        return $validated;
    }

    private function assertCategoryUnits(array $validated): void
    {
        $categoryId = (int) $validated['category_id'];
        $allowedIds = collect($validated['allowed_unit_ids'])->map(fn ($id) => (int) $id)->unique()->values();
        $primaryId = (int) $validated['primary_unit_id'];
        $secondaryId = !empty($validated['secondary_unit_id']) ? (int) $validated['secondary_unit_id'] : null;

        $categoryUnitIds = DB::table('category_unit')
            ->where('category_id', $categoryId)
            ->pluck('unit_id')
            ->map(fn ($id) => (int) $id);

        if ($categoryUnitIds->isEmpty()) {
            throw ValidationException::withMessages([
                'category_id' => 'Selected category has no allowed units configured.',
            ]);
        }

        $invalid = $allowedIds->diff($categoryUnitIds);
        if ($invalid->isNotEmpty()) {
            throw ValidationException::withMessages([
                'allowed_unit_ids' => 'One or more units are not allowed for the selected category.',
            ]);
        }

        if (!$allowedIds->contains($primaryId) || !$categoryUnitIds->contains($primaryId)) {
            throw ValidationException::withMessages([
                'primary_unit_id' => 'Primary unit must be allowed for the selected category.',
            ]);
        }

        if ($secondaryId !== null && (!$allowedIds->contains($secondaryId) || !$categoryUnitIds->contains($secondaryId))) {
            throw ValidationException::withMessages([
                'secondary_unit_id' => 'Secondary unit must be allowed for the selected category.',
            ]);
        }

        if ($secondaryId !== null && empty($validated['conversion_factor'])) {
            // Optional conversion: allowed empty — stock stays unit-wise.
        }

        $primaryUnit = Unit::find($primaryId);
        if ($primaryUnit && !$primaryUnit->allows_decimal) {
            $currentStock = $validated['current_stock'] ?? null;
            if ($currentStock !== null && $currentStock !== '' && floor((float) $currentStock) != (float) $currentStock) {
                throw ValidationException::withMessages([
                    'current_stock' => "Current stock for {$primaryUnit->name} must be a whole number.",
                ]);
            }
        }

        $currentStock = (float) ($validated['current_stock'] ?? 0);
        if (round($currentStock, 3) !== $currentStock) {
            throw ValidationException::withMessages([
                'current_stock' => 'Current stock supports up to three decimal places.',
            ]);
        }
    }

    private function mapProductPayload(array $validated, ?Unit $unit, ?GstMaster $gstMaster): array
    {
        $sellingRate = $validated['selling_rate'] ?? $validated['default_unit_price'] ?? 0;
        $gstPercentage = $validated['gst_percentage'] ?? null;

        if ($gstMaster) {
            $zeroTax = in_array($gstMaster->classification, ['exempted', 'exempt', 'nil_rated', 'non_gst'], true);
            $gstPercentage = $zeroTax ? 0 : ($gstMaster->igst_percentage ?: $gstMaster->gst_percentage);
            $validated['gst_classification'] = $gstMaster->classification;
        }

        return [
            'name' => $validated['name'],
            'category_id' => $validated['category_id'],
            'hsn_code' => $validated['hsn_code'] ?? null,
            'description' => $validated['description'] ?? null,
            'unit_type' => $unit?->name ?? 'KG',
            'primary_unit_id' => $validated['primary_unit_id'],
            'secondary_unit_id' => $validated['secondary_unit_id'] ?? null,
            'conversion_factor' => $validated['conversion_factor'] ?? null,
            'gst_master_id' => $validated['gst_master_id'] ?? null,
            'gst_classification' => $validated['gst_classification'] ?? ($gstMaster?->classification),
            'gst_percentage' => $gstPercentage ?? 0,
            'purchase_rate' => $validated['purchase_rate'] ?? 0,
            'selling_rate' => $sellingRate,
            'default_unit_price' => $sellingRate,
            'default_discount_percentage' => $validated['default_discount_percentage'] ?? 0,
            'opening_stock' => $validated['opening_stock'] ?? 0,
            'minimum_stock' => $validated['minimum_stock'] ?? 0,
        ];
    }

    private function syncOpeningStock(Item $item, float $openingStock, float $minimumStock): void
    {
        $stock = Stock::firstOrCreate(
            ['item_id' => $item->id],
            [
                'item_name' => $item->name,
                'item_description' => $item->description ?? '',
                'unit' => $item->unit_type,
                'quantity_on_hand' => 0,
                'unit_cost' => $item->purchase_rate ?? 0,
                'selling_price' => $item->selling_rate ?? $item->default_unit_price ?? 0,
                'total_value' => 0,
                'reorder_level' => (int) ceil($minimumStock),
                'last_updated_by' => Auth::id(),
            ]
        );

        $stock->item_name = $item->name;
        $stock->unit = $item->unit_type;
        $stock->reorder_level = (int) ceil($minimumStock);
        $stock->unit_cost = $item->purchase_rate ?? $stock->unit_cost;
        $stock->selling_price = $item->selling_rate ?? $stock->selling_price;

        // Only set quantity from opening stock when stock has never moved (fresh product).
        if ((float) $stock->quantity_on_hand == 0.0 && $openingStock > 0 && $stock->wasRecentlyCreated) {
            $stock->quantity_on_hand = $openingStock;
            $stock->total_value = $openingStock * (float) $stock->unit_cost;
        }

        $stock->last_updated_by = Auth::id();
        $stock->save();
    }

    private function assertStockPermission(array $validated, ?Item $item): void
    {
        if ($item && ! array_key_exists('current_stock', $validated)) {
            return;
        }

        $requested = (float) ($validated['current_stock'] ?? 0);
        $current = $item ? $this->currentStockForItem($item) : 0.0;
        if (abs($requested - $current) > 0.0001 && ! Auth::user()?->hasPermission('stock_management')) {
            abort(403, 'You are not authorized to update current stock.');
        }
    }

    private function currentStockForItem(Item $item): float
    {
        $stocks = $item->relationLoaded('stocks') ? $item->stocks : $item->stocks()->get();
        $primaryUnitId = (int) $item->primary_unit_id;
        $stock = $primaryUnitId
            ? $stocks->first(fn (Stock $row) => (int) $row->unit_id === $primaryUnitId)
            : null;

        if (! $stock && $primaryUnitId) {
            $unit = $item->relationLoaded('primaryUnit') ? $item->primaryUnit : Unit::find($primaryUnitId);
            $stock = $stocks->first(fn (Stock $row) => $row->unit_id === null
                && $unit
                && in_array(strtolower((string) $row->unit), [strtolower($unit->name), strtolower((string) $unit->code)], true));
        }

        if (! $stock && ! $primaryUnitId) {
            $stock = $stocks->first();
        }

        return (float) ($stock?->quantity_on_hand ?? 0);
    }

    private function setCurrentStock(Item $item, float $quantity, Unit $unit): void
    {
        $stock = app(InventoryService::class)->getOrCreateStock($item, $unit, true);
        $previousQuantity = (float) $stock->quantity_on_hand;
        if (abs($quantity - $previousQuantity) < 0.0001) {
            return;
        }

        $delta = $quantity - $previousQuantity;
        $adjustment = StockAdjustment::create([
            'stock_id' => $stock->id,
            'item_id' => $item->id,
            'unit_id' => $unit->id,
            'quantity' => abs($delta),
            'previous_quantity' => $previousQuantity,
            'new_quantity' => $quantity,
            'direction' => $delta > 0 ? 'in' : 'out',
            'adjustment_date' => now()->toDateString(),
            'reason' => 'Current stock updated from product master',
            'authorized_by' => Auth::id(),
        ]);

        try {
            $movement = app(InventoryService::class)->applyMovement(
                $item,
                $unit,
                $delta,
                'adjustment',
                'stock_adjustment',
                (int) $adjustment->id,
                'Current stock updated from product master'
            );
            $adjustment->update([
                'previous_quantity' => $previousQuantity,
                'new_quantity' => $previousQuantity + ($movement->direction === 'in' ? 1 : -1) * (float) $movement->quantity,
            ]);
        } catch (\InvalidArgumentException|\RuntimeException $exception) {
            $adjustment->delete();
            throw ValidationException::withMessages(['current_stock' => $exception->getMessage()]);
        }
    }

    private function normalizeItemName($name): string
    {
        $normalized = str_replace("\xc2\xa0", ' ', (string) $name);
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;

        return trim($normalized);
    }

    private function extractSearchTerms(string $search): array
    {
        $normalized = mb_strtolower(str_replace("\xc2\xa0", ' ', $search));
        $normalized = preg_replace('/[^\pL\pN]+/u', ' ', $normalized) ?? $normalized;

        return collect(explode(' ', trim($normalized)))
            ->filter(fn ($term) => mb_strlen($term) >= 2)
            ->unique()
            ->values()
            ->all();
    }
}
