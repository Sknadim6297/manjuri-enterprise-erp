<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\LogsActivity;

class PurchaseBillItem extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'purchase_bill_id',
        'item_id',
        'unit_id',
        'category_id',
        'product_name',
        'unit_name',
        'hsn_code',
        'quantity',
        'unit_price',
        'discount_percentage',
        'discount_amount',
        'gross_amount',
        'taxable_amount',
        'total',
        'gst_classification',
        'gst_percentage',
        'gst_rate',
        'cgst_rate',
        'sgst_rate',
        'igst_rate',
        'cgst_amount',
        'sgst_amount',
        'igst_amount',
        'total_gst',
        'gst_master_id',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'unit_price' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'gross_amount' => 'decimal:2',
        'taxable_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'gst_percentage' => 'decimal:2',
        'gst_rate' => 'decimal:3',
        'cgst_rate' => 'decimal:3',
        'sgst_rate' => 'decimal:3',
        'igst_rate' => 'decimal:3',
        'cgst_amount' => 'decimal:2',
        'sgst_amount' => 'decimal:2',
        'igst_amount' => 'decimal:2',
        'total_gst' => 'decimal:2',
        'gst_master_id' => 'integer',
    ];

    /**
     * Get the purchase bill this item belongs to.
     */
    public function purchaseBill(): BelongsTo
    {
        return $this->belongsTo(PurchaseBill::class);
    }

    /**
     * Get the item master record.
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
