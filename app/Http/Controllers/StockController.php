<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Item;
use App\Models\Stock;
use App\Models\StockAdjustment;
use App\Models\Unit;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Exports\StocksExport;
use App\Exports\StockMovementsExport;
use Maatwebsite\Excel\Facades\Excel;
use InvalidArgumentException;

class StockController extends Controller
{
    public function __construct(protected InventoryService $inventoryService)
    {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Stock::query()->with(['item.category', 'unitRef']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('item_name', 'like', '%'.$search.'%')
                    ->orWhere('item_description', 'like', '%'.$search.'%')
                    ->orWhereHas('item', function ($itemQuery) use ($search) {
                        $itemQuery->where('item_code', 'like', '%'.$search.'%');
                    });
            });
        }

        if ($request->filled('category_id')) {
            $query->whereHas('item', fn ($q) => $q->where('category_id', $request->category_id));
        }

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->item_id);
        }

        if ($request->filled('unit_id')) {
            $query->where('unit_id', $request->unit_id);
        }

        if ($request->boolean('low_stock')) {
            $query->whereRaw('quantity_on_hand <= reorder_level');
        }

        if ($request->has('export')) {
            $exportType = $request->get('export');
            $search = $request->get('search');
            $lowStock = $request->get('low_stock');

            if ($exportType === 'excel') {
                return Excel::download(new StocksExport($search, $lowStock), 'stock-report-'.date('Y-m-d').'.xlsx');
            }

            if ($exportType === 'pdf') {
                $stocks = $query->orderBy('item_name')->get();
                $pdf = Pdf::loadView('stocks.pdf', compact('stocks', 'search', 'lowStock'));

                return $pdf->download('stock-report-'.date('Y-m-d').'.pdf');
            }
        }

        $stocks = $query->orderBy('item_name')
            ->orderBy('unit')
            ->paginate(10)
            ->through(fn (Stock $stock) => $this->formatStockRow($stock))
            ->appends($request->all());

        return Inertia::render('Stock/Index', [
            'stocks' => $stocks,
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'items' => Item::active()->orderBy('name')->get(['id', 'name', 'item_code']),
            'units' => Unit::active()->orderBy('name')->get(['id', 'name', 'code']),
            'filters' => $request->only(['search', 'low_stock', 'category_id', 'item_id', 'unit_id']),
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Stock $stock)
    {
        $stock->load([
            'item.category',
            'unitRef',
            'stockMovements' => function ($query) {
                $query->with('createdBy')->orderBy('created_at', 'desc');
            },
        ]);

        if ($request->has('export')) {
            $exportType = $request->get('export');

            if ($exportType === 'excel') {
                return Excel::download(new StockMovementsExport($stock), 'stock-movement-'.$stock->item_name.'-'.date('Y-m-d').'.xlsx');
            }

            if ($exportType === 'pdf') {
                $pdf = Pdf::loadView('stocks.movement-pdf', compact('stock'));

                return $pdf->download('stock-movement-'.$stock->item_name.'-'.date('Y-m-d').'.pdf');
            }
        }

        return Inertia::render('Stock/Show', [
            'stock' => $this->formatStockRow($stock),
            'movements' => $stock->stockMovements,
        ]);
    }

    public function adjust(Request $request, Stock $stock)
    {
        $validated = $request->validate([
            'quantity' => 'required|numeric|min:0.001',
            'direction' => 'required|in:in,out',
            'adjustment_date' => 'required|date',
            'reason' => 'required|string|max:500',
        ]);

        $stock->loadMissing(['item', 'unitRef']);
        $item = $stock->item;
        if (! $item) {
            return back()->withErrors(['error' => 'Linked product not found for this stock row.']);
        }

        $unit = $stock->unitRef;
        if (! $unit && $stock->unit_id) {
            $unit = Unit::find($stock->unit_id);
        }
        if (! $unit) {
            return back()->withErrors(['error' => 'Unit is not configured for this stock row.']);
        }

        $signedQty = $validated['direction'] === 'in'
            ? (float) $validated['quantity']
            : -((float) $validated['quantity']);

        try {
            $stock->refresh();
            $previousQuantity = (float) $stock->quantity_on_hand;
            $adjustment = StockAdjustment::create([
                'stock_id' => $stock->id,
                'item_id' => $item->id,
                'unit_id' => $unit->id,
                'quantity' => $validated['quantity'],
                'previous_quantity' => $previousQuantity,
                'new_quantity' => $previousQuantity + $signedQty,
                'direction' => $validated['direction'],
                'adjustment_date' => $validated['adjustment_date'],
                'reason' => $validated['reason'],
                'authorized_by' => Auth::id(),
            ]);

            $movement = $this->inventoryService->applyMovement(
                $item,
                $unit,
                $signedQty,
                'adjustment',
                'stock_adjustment',
                (int) $adjustment->id,
                $validated['reason'].' (date: '.$validated['adjustment_date'].')',
                false
            );
            $adjustment->update([
                'unit_id' => $movement->unit_id,
                'quantity' => $movement->quantity,
                'previous_quantity' => $previousQuantity,
                'new_quantity' => $previousQuantity + ($movement->direction === 'in' ? 1 : -1) * (float) $movement->quantity,
            ]);
        } catch (InvalidArgumentException|\RuntimeException $e) {
            if (isset($adjustment)) {
                $adjustment->delete();
            }

            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Stock adjustment recorded successfully.');
    }

    protected function formatStockRow(Stock $stock): array
    {
        $available = (float) $stock->quantity_on_hand;
        $minimum = (float) $stock->reorder_level;
        $status = $available <= $minimum ? 'low' : 'ok';

        return [
            'id' => $stock->id,
            'item_id' => $stock->item_id,
            'unit_id' => $stock->unit_id,
            'item_name' => $stock->item_name,
            'item_description' => $stock->item_description,
            'unit' => $stock->unit,
            'category' => $stock->item?->category?->only(['id', 'name']),
            'opening_stock' => (float) ($stock->opening_stock ?? 0),
            'total_in' => (float) ($stock->total_in ?? 0),
            'total_out' => (float) ($stock->total_out ?? 0),
            'quantity_on_hand' => $available,
            'available' => $available,
            'reorder_level' => $minimum,
            'minimum_stock' => $minimum,
            'stock_status' => $status,
            'unit_cost' => (float) $stock->unit_cost,
            'total_value' => (float) $stock->total_value,
            'updated_at' => $stock->updated_at,
            'stock_movements' => $stock->relationLoaded('stockMovements') ? $stock->stockMovements : null,
        ];
    }
}