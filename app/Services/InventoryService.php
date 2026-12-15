<?php

namespace App\Services;

use App\Models\Item;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Unit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class InventoryService
{
    /**
     * Validate quantity against unit decimal rules.
     */
    public function assertQuantityAllowed(Unit $unit, float|int|string $quantity): float
    {
        $qty = (float) $quantity;
        if ($qty <= 0) {
            throw new InvalidArgumentException('Quantity must be greater than zero.');
        }

        if (! $unit->allows_decimal && floor($qty) != $qty) {
            throw new InvalidArgumentException("Unit {$unit->name} does not allow fractional quantities.");
        }

        return round($qty, $unit->allows_decimal ? 3 : 0);
    }

    /**
     * Ensure product allows the selected unit (category/item unit masters).
     */
    public function assertItemUnitAllowed(Item $item, Unit $unit): void
    {
        $allowedIds = $item->units()->pluck('units.id')->all();
        if (empty($allowedIds)) {
            $allowedIds = array_filter([
                $item->primary_unit_id,
                $item->secondary_unit_id,
            ]);
        }

        if ($item->category) {
            $categoryUnitIds = $item->category->units()->pluck('units.id')->all();
            if (! empty($categoryUnitIds)) {
                $allowedIds = array_values(array_intersect($allowedIds ?: $categoryUnitIds, $categoryUnitIds));
                if (empty($allowedIds) && ! empty($categoryUnitIds)) {
                    // If item has no units yet, fall back to category units.
                    $allowedIds = $item->units()->exists()
                        ? array_values(array_intersect($item->units()->pluck('units.id')->all(), $categoryUnitIds))
                        : $categoryUnitIds;
                }
            }
        }

        if (! empty($allowedIds) && ! in_array($unit->id, $allowedIds, true)) {
            throw new InvalidArgumentException("Unit {$unit->name} is not allowed for product {$item->name}.");
        }
    }

    /**
     * Get or create stock row for item+unit. Never merges incompatible units.
     */
    public function getOrCreateStock(Item $item, Unit $unit, bool $lock = false): Stock
    {
        $query = Stock::query()->where('item_id', $item->id)->where('unit_id', $unit->id);
        if ($lock) {
            $query->lockForUpdate();
        }

        $stock = $query->first();
        if ($stock) {
            return $stock;
        }

        // Legacy rows may have item_id with null unit_id and matching unit string.
        $legacy = Stock::query()
            ->where('item_id', $item->id)
            ->whereNull('unit_id')
            ->where(function ($q) use ($unit) {
                $q->where('unit', $unit->name)->orWhere('unit', $unit->code);
            });
        if ($lock) {
            $legacy->lockForUpdate();
        }
        $legacyStock = $legacy->first();
        if ($legacyStock) {
            $legacyStock->unit_id = $unit->id;
            $legacyStock->unit = $unit->name;
            $legacyStock->save();

            return $legacyStock;
        }

        return Stock::create([
            'item_id' => $item->id,
            'item_name' => $item->name,
            'item_description' => $item->description,
            'unit_id' => $unit->id,
            'unit' => $unit->name,
            'quantity_on_hand' => 0,
            'unit_cost' => $item->purchase_rate ?? $item->default_unit_price ?? 0,
            'selling_price' => $item->selling_rate ?? $item->default_unit_price ?? 0,
            'total_value' => 0,
            'reorder_level' => (int) ($item->minimum_stock ?? 0),
            'last_updated_by' => Auth::id(),
        ]);
    }

    /**
     * Apply stock movement with locking. Positive quantity = IN, negative = OUT.
     */
    public function applyMovement(
        Item $item,
        Unit $unit,
        float $quantityDelta,
        string $movementType,
        string $referenceType,
        ?int $referenceId = null,
        ?string $notes = null,
        bool $allowNegative = false,
        ?float $unitCost = null
    ): StockMovement {
        return DB::transaction(function () use ($item, $unit, $quantityDelta, $movementType, $referenceType, $referenceId, $notes, $allowNegative, $unitCost) {
            $item = $item->fresh() ?? $item;
            [$ledgerUnit, $signed, $conversionSnapshot, $inputUnit] = $this->normalizeMovementQuantity($item, $unit, $quantityDelta);

            $qty = $this->assertQuantityAllowed($inputUnit, abs($quantityDelta));
            $this->assertItemUnitAllowed($item, $inputUnit);

            $signed = $quantityDelta < 0 ? -abs($signed) : abs($signed);
            $stock = $this->getOrCreateStock($item, $ledgerUnit, true);

            $newQty = (float) $stock->quantity_on_hand + $signed;
            if (! $allowNegative && $newQty < -0.0001) {
                throw new RuntimeException("Insufficient stock for {$item->name} ({$ledgerUnit->name}). Available: {$stock->quantity_on_hand}");
            }

            if ($unitCost !== null && $signed > 0) {
                $currentValue = (float) $stock->quantity_on_hand * (float) $stock->unit_cost;
                $addedValue = $signed * $unitCost;
                $combinedQty = (float) $stock->quantity_on_hand + $signed;
                if ($combinedQty > 0) {
                    $stock->unit_cost = round(($currentValue + $addedValue) / $combinedQty, 4);
                }
            }

            $direction = $signed >= 0 ? 'in' : 'out';
            // DB enum only allows in|out|adjustment — keep semantic type in notes.
            $normalizedType = in_array($movementType, ['in', 'out', 'adjustment'], true)
                ? $movementType
                : ($direction === 'in' ? 'in' : 'out');

            $stock->quantity_on_hand = round($newQty, 3);
            $this->applyStockLedgerCounters($stock, $movementType, $signed);
            $stock->total_value = round((float) $stock->quantity_on_hand * (float) $stock->unit_cost, 2);
            $stock->last_updated_by = Auth::id();
            $stock->item_name = $item->name;
            $stock->unit = $ledgerUnit->name;
            $stock->save();

            $movementNotes = trim(($notes ? $notes.' ' : '').'['.$movementType.']');
            if ($conversionSnapshot !== null && $inputUnit->id !== $ledgerUnit->id) {
                $movementNotes .= ' (from '.$qty.' '.$inputUnit->name.')';
            }

            return StockMovement::create([
                'stock_id' => $stock->id,
                'movement_type' => $normalizedType,
                'quantity' => abs($signed),
                'unit_cost' => $unitCost ?? $stock->unit_cost,
                'total_cost' => round(abs($signed) * (float) ($unitCost ?? $stock->unit_cost), 2),
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'notes' => $movementNotes,
                'created_by' => Auth::id(),
                'unit_id' => $ledgerUnit->id,
                'unit_name' => $ledgerUnit->name,
                'conversion_factor_snapshot' => $conversionSnapshot,
                'direction' => $direction,
            ]);
        });
    }

    /**
     * When item has primary, secondary, and conversion_factor, ledger in primary unit only.
     *
     * @return array{0: Unit, 1: float, 2: ?float, 3: Unit}
     */
    protected function normalizeMovementQuantity(Item $item, Unit $unit, float $quantityDelta): array
    {
        if (! $this->hasVerifiedUnitConversion($item)) {
            return [$unit, $quantityDelta, null, $unit];
        }

        $primary = Unit::find((int) $item->primary_unit_id);
        $secondary = Unit::find((int) $item->secondary_unit_id);
        $factor = (float) $item->conversion_factor;

        if (! $primary || ! $secondary || $factor <= 0) {
            return [$unit, $quantityDelta, null, $unit];
        }

        if ($unit->id === $primary->id) {
            return [$primary, $quantityDelta, $factor, $unit];
        }

        if ($unit->id === $secondary->id) {
            return [$primary, $quantityDelta * $factor, $factor, $unit];
        }

        return [$unit, $quantityDelta, null, $unit];
    }

    public function hasVerifiedUnitConversion(Item $item): bool
    {
        return (bool) (
            $item->primary_unit_id
            && $item->secondary_unit_id
            && $item->conversion_factor !== null
            && (float) $item->conversion_factor > 0
        );
    }

    /**
     * Reverse all movements for a reference exactly once (idempotent via notes marker / existing reverse check).
     */
    public function reverseReferenceMovements(string $referenceType, int $referenceId, string $reason = 'reversal'): void
    {
        DB::transaction(function () use ($referenceType, $referenceId, $reason) {
            $movements = StockMovement::query()
                ->where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)
                ->where(function ($q) {
                    $q->whereNull('notes')->orWhere('notes', 'not like', '%[REVERSED]%');
                })
                ->lockForUpdate()
                ->get();

            foreach ($movements as $movement) {
                if (str_contains((string) $movement->notes, '[REVERSED]')) {
                    continue;
                }

                $stock = Stock::query()->lockForUpdate()->find($movement->stock_id);
                if (! $stock) {
                    continue;
                }

                $direction = $movement->direction
                    ?? (in_array($movement->movement_type, ['in', 'purchase', 'sales_return', 'adjustment_in', 'opening'], true) ? 'in' : 'out');

                $delta = $direction === 'in' ? -((float) $movement->quantity) : (float) $movement->quantity;
                $stock->quantity_on_hand = round((float) $stock->quantity_on_hand + $delta, 3);
                if ($direction === 'in') {
                    $stock->total_in = round(max(0, (float) $stock->total_in - (float) $movement->quantity), 3);
                } else {
                    $stock->total_out = round(max(0, (float) $stock->total_out - (float) $movement->quantity), 3);
                }
                $stock->total_value = round((float) $stock->quantity_on_hand * (float) $stock->unit_cost, 2);
                $stock->save();

                $movement->notes = trim(($movement->notes ? $movement->notes.' ' : '').'[REVERSED] '.$reason);
                $movement->save();

                $revDirection = $direction === 'in' ? 'out' : 'in';
                StockMovement::create([
                    'stock_id' => $stock->id,
                    'movement_type' => $revDirection,
                    'quantity' => $movement->quantity,
                    'unit_cost' => $movement->unit_cost,
                    'total_cost' => $movement->total_cost,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'notes' => 'Reversal of movement #'.$movement->id.' — '.$reason.' [reversal]',
                    'created_by' => Auth::id(),
                    'unit_id' => $movement->unit_id,
                    'unit_name' => $movement->unit_name,
                    'direction' => $revDirection,
                ]);
            }
        });
    }

    /**
     * Opening stock movement without duplication.
     */
    public function ensureOpeningStock(Item $item, Unit $unit, float $quantity): ?StockMovement
    {
        if ($quantity <= 0) {
            return null;
        }

        $exists = StockMovement::query()
            ->where('reference_type', Item::class)
            ->where('reference_id', $item->id)
            ->where('unit_id', $unit->id)
            ->where(function ($q) {
                $q->where('notes', 'like', '%[opening]%')
                    ->orWhere('notes', 'like', 'Opening stock%');
            })
            ->exists();

        if ($exists) {
            return null;
        }

        return $this->applyMovement(
            $item,
            $unit,
            $quantity,
            'opening',
            Item::class,
            $item->id,
            'Opening stock',
            false,
            (float) ($item->purchase_rate ?? $item->default_unit_price ?? 0)
        );
    }

    protected function applyStockLedgerCounters(Stock $stock, string $movementType, float $signedQty): void
    {
        $qty = abs($signedQty);
        if ($qty <= 0) {
            return;
        }

        if ($movementType === 'opening') {
            $stock->opening_stock = round((float) $stock->opening_stock + $qty, 3);
        }

        if ($signedQty >= 0) {
            $stock->total_in = round((float) $stock->total_in + $qty, 3);
        } else {
            $stock->total_out = round((float) $stock->total_out + $qty, 3);
        }
    }
}
