<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditNoteItem extends Model
{
    protected $fillable = [
        'invoice_id',
        'invoice_product_item_id',
        'quantity_returned',
    ];

    protected $casts = [
        'quantity_returned' => 'decimal:3',
    ];

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    public function invoiceProductItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceProductItem::class);
    }
}