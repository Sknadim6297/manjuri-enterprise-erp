<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasFactory, LogsActivity;

    protected static function boot()
    {
        parent::boot();

        // Auto-sync payment status when retrieved
        static::retrieved(function ($invoice) {
            $invoice->syncPaymentStatus();
        });
    }

    protected $fillable = [
        'company_id',
        'invoice_number',
        'document_type',
        'original_invoice_id',
        'return_of_invoice_id',
        'invoice_date',
        'financial_year',
        'customer_id',
        'customer_gstin',
        'billing_address',
        'shipping_address',
        'customer_state',
        'customer_state_code',
        'place_of_supply',
        'place_of_supply_code',
        'supply_type',
        'payment_terms',
        'payment_mode',
        'reference_number',
        'delivery_details',
        'selected_company_address',
        'selected_company_address_label',
        'billing_company_snapshot',
        'subtotal',
        'gross_subtotal',
        'taxable_amount',
        'exempted_amount',
        'gst_percentage',
        'cgst_percentage',
        'sgst_percentage',
        'igst_percentage',
        'cgst_amount',
        'sgst_amount',
        'igst_amount',
        'total_gst',
        'round_off',
        'discount',
        'discount_percentage',
        'total',
        'amount_paid',
        'due_amount',
        'payment_status',
        'status',
        'cancelled_at',
        'is_gst_document',
        'buyer_logo',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'cancelled_at' => 'datetime',
        'is_gst_document' => 'boolean',
        'billing_company_snapshot' => 'array',
        'subtotal' => 'decimal:2',
        'gross_subtotal' => 'decimal:2',
        'taxable_amount' => 'decimal:2',
        'exempted_amount' => 'decimal:2',
        'gst_percentage' => 'decimal:2',
        'cgst_percentage' => 'decimal:3',
        'sgst_percentage' => 'decimal:3',
        'igst_percentage' => 'decimal:3',
        'cgst_amount' => 'decimal:2',
        'sgst_amount' => 'decimal:2',
        'igst_amount' => 'decimal:2',
        'total_gst' => 'decimal:2',
        'round_off' => 'decimal:2',
        'discount' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'total' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'due_amount' => 'decimal:2',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function billingCompany(): BelongsTo
    {
        return $this->belongsTo(BillingCompany::class, 'company_id');
    }

    public function resolvedBillingCompanySettings(): array
    {
        if (is_array($this->billing_company_snapshot) && ! empty($this->billing_company_snapshot)) {
            $snapshot = $this->billing_company_snapshot;
            if (! empty($this->selected_company_address)) {
                $snapshot['company_address'] = $this->selected_company_address;
            }

            return $snapshot;
        }

        if ($this->billingCompany) {
            return $this->billingCompany->toInvoiceSnapshot(
                $this->selected_company_address,
                $this->selected_company_address_label
            );
        }

        return Setting::getCompanySettings();
    }


    public function serviceItems(): HasMany
    {
        return $this->hasMany(InvoiceServiceItem::class);
    }

    // Alias for compatibility with code expecting 'invoiceServiceItems' relationship
    public function invoiceServiceItems(): HasMany
    {
        return $this->hasMany(InvoiceServiceItem::class, 'invoice_id');
    }

    public function productItems(): HasMany
    {
        return $this->hasMany(InvoiceProductItem::class);
    }

    public function creditNoteItems(): HasMany
    {
        return $this->hasMany(CreditNoteItem::class);
    }

    public function returnOfInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'return_of_invoice_id');
    }

    public function originalInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'original_invoice_id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(Invoice::class, 'return_of_invoice_id')
            ->where('document_type', 'credit_note');
    }

    public function isCreditNote(): bool
    {
        return $this->document_type === 'credit_note';
    }

    public function isSalesInvoice(): bool
    {
        return in_array($this->document_type, [null, '', 'tax_invoice', 'bill_of_supply'], true);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Sync payment status without saving (for display consistency)
     */
    public function syncPaymentStatus(): void
    {
        $paidAmount = (float) ($this->amount_paid ?? 0);
        $totalAmount = (float) ($this->total ?? 0);

        if ($paidAmount >= $totalAmount) {
            $this->attributes['payment_status'] = 'paid';
            $this->attributes['due_amount'] = 0;
        } elseif ($paidAmount > 0) {
            $this->attributes['payment_status'] = 'partial';
            $this->attributes['due_amount'] = $totalAmount - $paidAmount;
        } else {
            $this->attributes['payment_status'] = 'unpaid';
            $this->attributes['due_amount'] = $totalAmount;
        }
    }

    /**
     * Update payment status based on amounts paid
     */
    public function updatePaymentStatus(): void
    {
        if ($this->amount_paid >= $this->total) {
            $this->payment_status = 'paid';
            $this->due_amount = 0;
        } elseif ($this->amount_paid > 0) {
            $this->payment_status = 'partial';
            $this->due_amount = $this->total - $this->amount_paid;
        } else {
            $this->payment_status = 'unpaid';
            $this->due_amount = $this->total;
        }
        $this->save();
    }

    /**
     * Add a payment to this invoice
     */
    public function addPayment(float $amount, array $paymentData = []): Payment
    {
        $this->amount_paid += $amount;
        $this->updatePaymentStatus();

        return $this->payments()->create(array_merge($paymentData, [
            'amount' => $amount
        ]));
    }
}
