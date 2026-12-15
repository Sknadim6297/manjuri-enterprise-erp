<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Traits\LogsActivity;

class Item extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'item_code',
        'category_id',
        'name',
        'hsn_code',
        'description',
        'unit_type',
        'primary_unit_id',
        'secondary_unit_id',
        'conversion_factor',
        'default_unit_price',
        'purchase_rate',
        'selling_rate',
        'opening_stock',
        'minimum_stock',
        'default_discount_percentage',
        'gst_percentage',
        'gst_master_id',
        'gst_classification',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'category_id' => 'integer',
        'primary_unit_id' => 'integer',
        'secondary_unit_id' => 'integer',
        'gst_master_id' => 'integer',
        'conversion_factor' => 'decimal:4',
        'default_unit_price' => 'decimal:2',
        'purchase_rate' => 'decimal:2',
        'selling_rate' => 'decimal:2',
        'opening_stock' => 'decimal:2',
        'minimum_stock' => 'decimal:2',
        'default_discount_percentage' => 'decimal:2',
        'gst_percentage' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($item) {
            if (empty($item->item_code)) {
                $lastItem = Item::where('item_code', 'like', 'ITM-%')
                    ->orderByRaw("CAST(SUBSTRING(item_code, 5) AS UNSIGNED) DESC")
                    ->first();

                $nextNumber = 1;
                if ($lastItem) {
                    $lastNumber = (int) substr($lastItem->item_code, 4);
                    $nextNumber = $lastNumber + 1;
                }

                $item->item_code = 'ITM-' . str_pad($nextNumber, 6, '0', STR_PAD_LEFT);
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function primaryUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'primary_unit_id');
    }

    public function secondaryUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'secondary_unit_id');
    }

    public function gstMaster(): BelongsTo
    {
        return $this->belongsTo(GstMaster::class, 'gst_master_id');
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'item_unit')->withTimestamps();
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    public function purchaseBillItems(): HasMany
    {
        return $this->hasMany(PurchaseBillItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getFormattedItemCodeAttribute(): string
    {
        return $this->item_code;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
