<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GstMaster extends Model
{
    protected $table = 'gst_masters';

    public const CLASSIFICATIONS = [
        'exempted',
        'non_exempted',
        'taxable',
        'exempt',
        'nil_rated',
        'non_gst',
    ];

    protected $fillable = [
        'tax_name',
        'classification',
        'gst_percentage',
        'cgst_percentage',
        'sgst_percentage',
        'igst_percentage',
        'is_active',
    ];

    protected $casts = [
        'gst_percentage' => 'decimal:2',
        'cgst_percentage' => 'decimal:2',
        'sgst_percentage' => 'decimal:2',
        'igst_percentage' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'gst_master_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
