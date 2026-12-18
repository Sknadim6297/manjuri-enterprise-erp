<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAdjustment extends Model
{
    protected $fillable = [
        'stock_id',
        'item_id',
        'unit_id',
        'quantity',
        'previous_quantity',
        'new_quantity',
        'direction',
        'adjustment_date',
        'reason',
        'authorized_by',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'previous_quantity' => 'decimal:3',
        'new_quantity' => 'decimal:3',
        'adjustment_date' => 'date',
    ];

    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function authorizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }
}