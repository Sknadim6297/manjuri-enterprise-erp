<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use App\Models\PurchaseBill;
use App\Models\Vendor;
use App\Models\Customer;
use App\Models\Category;
use App\Models\Item;
use App\Models\PurchaseBillItem;
use App\Models\PurchaseReturnItem;
use App\Models\Unit;
use App\Services\GstCalculationService;
use App\Services\InventoryService;
use App\Exports\PurchaseBillsExport;
use App\Models\Setting;
use App\Support\IndianCurrency;
use InvalidArgumentException;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;

class PurchaseBillController extends Controller
{
    public function __construct(
        protected GstCalculationService $gstCalculationService,
        protected InventoryService $inventoryService,
    ) {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = PurchaseBill::with(['vendor'])->orderBy('created_at', 'desc');

        // Search functionality
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('po_number', 'like', "%{$search}%")
                  ->orWhere('reference', 'like', "%{$search}%")
                  ->orWhereHas('vendor', function($vendorQuery) use ($search) {
                      $vendorQuery->where('name', 'like', "%{$search}%");
                  });
            });
        }

        // Vendor filter
        if ($request->filled('vendor_id')) {
            $query->where('vendor_id', $request->vendor_id);
        }

        // Status filter (assuming you have a status field)
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $documentFilter = $request->input('document_type', 'purchases');
        if ($documentFilter === 'debit_note') {
            $query->where('document_type', 'debit_note');
        } elseif ($documentFilter === 'all') {
            // no restriction
        } else {
            $query->where(function ($q) {
                $q->whereNull('document_type')->orWhere('document_type', '!=', 'debit_note');
            });
        }

        if ($request->boolean('tax_mismatch_only')) {
            $query->where('supplier_tax_mismatch', true);
        }

        // PO Date range filter
        if ($request->filled('po_date_from')) {
            $query->where('po_date', '>=', $request->po_date_from);
        }
        if ($request->filled('po_date_to')) {
            $query->where('po_date', '<=', $request->po_date_to);
        }

        // Expected delivery date range filter
        if ($request->filled('expected_delivery_from')) {
            $query->where('expected_delivery', '>=', $request->expected_delivery_from);
        }
        if ($request->filled('expected_delivery_to')) {
            $query->where('expected_delivery', '<=', $request->expected_delivery_to);
        }

        // Amount range filter
        if ($request->filled('min_amount')) {
            $query->where('total', '>=', $request->min_amount);
        }
        if ($request->filled('max_amount')) {
            $query->where('total', '<=', $request->max_amount);
        }

        // Handle export requests
        if ($request->has('export')) {
            $exportType = $request->get('export');
            $filters = array_merge(
                $request->only([
                    'search', 'vendor_id', 'status', 'po_date_from', 'po_date_to',
                    'expected_delivery_from', 'expected_delivery_to', 'min_amount', 'max_amount',
                ]),
                [
                    'document_type' => $documentFilter,
                    'tax_mismatch_only' => $request->boolean('tax_mismatch_only') ? '1' : '',
                ]
            );

            if ($exportType === 'excel') {
                return Excel::download(new PurchaseBillsExport($filters), 'purchase-bills-' . date('Y-m-d') . '.xlsx');
            }

            if ($exportType === 'pdf') {
                $purchaseBills = $query->get();
                $pdf = Pdf::loadView('purchase-bills.pdf', compact('purchaseBills', 'filters'));
                return $pdf->download('purchase-bills-' . date('Y-m-d') . '.pdf');
            }
        }

        $purchaseBills = $query->paginate(15)->withQueryString();
        $vendors = Vendor::select('id', 'name')->orderBy('name')->get();

        return Inertia::render('PurchaseBills/Index', [
            'purchaseBills' => $purchaseBills,
            'vendors' => $vendors,
            'filters' => array_merge(
                $request->only([
                    'search', 'vendor_id', 'status', 'po_date_from', 'po_date_to',
                    'expected_delivery_from', 'expected_delivery_to', 'min_amount', 'max_amount',
                ]),
                [
                    'document_type' => $documentFilter,
                    'tax_mismatch_only' => $request->boolean('tax_mismatch_only') ? '1' : '',
                ]
            ),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $vendors = Vendor::select('id', 'name', 'address', 'gst_number', 'state', 'state_code')->orderBy('name')->get();
        $categories = Category::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $customers = Customer::select('id', 'name', 'address')->orderBy('name')->get();
        $items = Item::active()
            ->with([
                'category:id,name',
                'gstMaster:id,tax_name,classification,gst_percentage,cgst_percentage,sgst_percentage,igst_percentage,is_active',
            ])
            ->get([
                'id', 'item_code', 'name', 'category_id', 'hsn_code', 'unit_type', 'primary_unit_id',
                'default_unit_price', 'default_discount_percentage', 'gst_percentage', 'gst_master_id', 'gst_classification',
            ]);

        return Inertia::render('PurchaseBills/CreateNew', [
            'vendors' => $vendors,
            'categories' => $categories,
            'customers' => $customers,
            'items' => $items,
            'companyStateCode' => $this->gstCalculationService->companyStateCode(),
            'companyState' => \App\Models\Setting::getValue('company_state', ''),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->normalizePurchaseBillItems($request);
        $validated = $request->validate($this->purchaseBillValidationRules());
        $items = $validated['items'];

        $vendor = Vendor::findOrFail($validated['vendor_id']);
        $this->validateSupplierInvoiceUnique(
            (int) $validated['vendor_id'],
            $validated['supplier_invoice_number'] ?? null
        );

        try {
            $computed = $this->buildPurchaseComputation($validated, $items, $vendor);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'items' => $e->getMessage(),
                'gst_rule' => $e->getMessage(),
            ]);
        }

        $items = $computed['items'];
        $billPayload = $computed['payload'];

        DB::beginTransaction();
        
        try {
            $this->syncItemMasterHsnCodes($items);
            // Generate PO number
            $lastPO = PurchaseBill::latest('id')->first();
            $poNumber = 'PO-' . str_pad(($lastPO ? $lastPO->id + 1 : 1), 6, '0', STR_PAD_LEFT);
            
            $status = $validated['status'] ?? 'draft';

            $purchaseBill = PurchaseBill::create(array_merge($billPayload, [
                'po_number' => $poNumber,
                'po_date' => $validated['po_date'],
                'vendor_id' => $validated['vendor_id'],
                'vendor_address' => $validated['vendor_address'],
                'deliver_address' => $validated['deliver_address'],
                'expected_delivery' => $validated['expected_delivery'] ?? null,
                'items' => $items,
                'terms' => $validated['terms'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'reference' => $validated['reference'] ?? null,
                'status' => $status,
                'created_by' => Auth::id(),
            ]));

            $this->persistPurchaseBillItems($purchaseBill, $computed['line_records']);

            // Handle file attachments
            if ($request->hasFile('attachments')) {
                $attachments = [];
                foreach ($request->file('attachments') as $index => $file) {
                    if ($file && $file->isValid()) {
                        $filename = time() . '_' . $index . '_' . $file->getClientOriginalName();
                        $path = $file->storeAs('purchase-bills', $filename, 'public');
                        $attachments[] = [
                            'name' => $file->getClientOriginalName(),
                            'path' => $path,
                            'size' => $file->getSize(),
                            'type' => $file->getClientMimeType()
                        ];
                    }
                }
                $purchaseBill->update(['attachments' => $attachments]);
            }

            DB::commit();

            $redirect = redirect()->route('purchase-bills.show', $purchaseBill->id)
                ->with('success', 'Purchase bill created successfully.');

            if (! empty($billPayload['supplier_tax_mismatch'])) {
                $redirect->with('warning', 'Supplier GST totals differ from calculated GST by more than ₹0.05. Review this purchase.');
            }

            return $redirect;

        } catch (\Exception $e) {
            DB::rollback();

            Log::error('Failed to create purchase bill:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            if ($e instanceof ValidationException) {
                throw $e;
            }

            return back()->withErrors(['error' => 'Failed to create purchase bill: '.$e->getMessage()]);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $purchaseBill = PurchaseBill::with(['vendor', 'creator'])->findOrFail($id);

        return Inertia::render('PurchaseBills/Show', [
            'purchaseBill' => $purchaseBill
        ]);
    }

    public function viewInvoice(string $purchase_bill)
    {
        $purchaseBill = PurchaseBill::with(['vendor', 'purchaseBillItems.item', 'creator'])->findOrFail($purchase_bill);
        $pdf = Pdf::loadView('purchase-bills.purchase-invoice-pdf', $this->purchaseInvoiceViewData($purchaseBill));
        $pdf->setPaper('a4', 'portrait');

        $filename = $this->purchaseInvoiceFilename($purchaseBill);

        return $pdf->stream($filename);
    }

    public function downloadInvoice(string $purchase_bill)
    {
        $purchaseBill = PurchaseBill::with(['vendor', 'purchaseBillItems.item', 'creator'])->findOrFail($purchase_bill);
        $pdf = Pdf::loadView('purchase-bills.purchase-invoice-pdf', $this->purchaseInvoiceViewData($purchaseBill));
        $pdf->setPaper('a4', 'portrait');

        return $pdf->download($this->purchaseInvoiceFilename($purchaseBill));
    }

    private function purchaseInvoiceViewData(PurchaseBill $purchaseBill): array
    {
        $company = Setting::getCompanySettings();

        $lineItems = $purchaseBill->purchaseBillItems->map(function (PurchaseBillItem $line) {
            $itemName = trim((string) ($line->product_name ?: ($line->item->name ?? '')));

            return [
                'name' => $itemName !== '' ? $itemName : 'Item',
                'hsn_code' => $line->hsn_code ?: ($line->item->hsn_code ?? ''),
                'quantity' => (float) $line->quantity,
                'unit' => trim((string) ($line->unit_name ?: '')),
                'unit_price' => (float) $line->unit_price,
                'discount_percentage' => (float) ($line->discount_percentage ?? 0),
                'discount_amount' => (float) ($line->discount_amount ?? 0),
                'taxable_amount' => (float) $line->taxable_amount,
                'gst_rate' => (float) ($line->gst_rate > 0 ? $line->gst_rate : ($line->gst_percentage ?? 0)),
                'cgst_rate' => (float) ($line->cgst_rate ?? 0),
                'sgst_rate' => (float) ($line->sgst_rate ?? 0),
                'igst_rate' => (float) ($line->igst_rate ?? 0),
                'cgst_amount' => (float) ($line->cgst_amount ?? 0),
                'sgst_amount' => (float) ($line->sgst_amount ?? 0),
                'igst_amount' => (float) ($line->igst_amount ?? 0),
                'total' => (float) $line->total,
            ];
        })->values()->all();

        if (empty($lineItems) && is_array($purchaseBill->items)) {
            $lineItems = collect($purchaseBill->items)->map(function (array $item) {
                $quantity = (float) ($item['quantity'] ?? 0);
                $unitPrice = (float) ($item['unit_price'] ?? 0);
                $discountPercentage = (float) ($item['discount_percentage'] ?? 0);
                $taxableAmount = isset($item['taxable_amount'])
                    ? (float) $item['taxable_amount']
                    : round($quantity * $unitPrice * (1 - ($discountPercentage / 100)), 2);

                return [
                    'name' => $item['product'] ?? $item['product_name'] ?? 'Item',
                    'hsn_code' => $item['hsn_code'] ?? '',
                    'quantity' => $quantity,
                    'unit' => $item['measurement'] ?? $item['unit_name'] ?? '',
                    'unit_price' => $unitPrice,
                    'discount_percentage' => $discountPercentage,
                    'discount_amount' => isset($item['discount_amount']) ? (float) $item['discount_amount'] : round($quantity * $unitPrice * ($discountPercentage / 100), 2),
                    'taxable_amount' => $taxableAmount,
                    'gst_rate' => (float) ($item['gst_rate'] ?? $item['gst_percentage'] ?? 0),
                    'cgst_rate' => (float) ($item['cgst_rate'] ?? 0),
                    'sgst_rate' => (float) ($item['sgst_rate'] ?? 0),
                    'igst_rate' => (float) ($item['igst_rate'] ?? 0),
                    'cgst_amount' => (float) ($item['cgst_amount'] ?? 0),
                    'sgst_amount' => (float) ($item['sgst_amount'] ?? 0),
                    'igst_amount' => (float) ($item['igst_amount'] ?? 0),
                    'total' => (float) ($item['total'] ?? $taxableAmount),
                ];
            })->values()->all();
        }

        $supplierAddress = trim((string) ($purchaseBill->vendor_address ?: ($purchaseBill->vendor->address ?? '')));
        $supplierGstin = trim((string) ($purchaseBill->vendor_gstin ?: ($purchaseBill->vendor->gst_number ?? '')));
        $supplierState = trim((string) ($purchaseBill->vendor_state ?: ($purchaseBill->vendor->state ?? '')));
        $supplierStateCode = trim((string) ($purchaseBill->vendor_state_code ?: ($purchaseBill->vendor->state_code ?? '')));
        $isIntra = ($purchaseBill->supply_type ?: 'intra') === 'intra';
        $grandTotal = (float) ($purchaseBill->total ?: $purchaseBill->net_amount ?: 0);

        $hsnSummary = collect($lineItems)->groupBy(fn (array $line) => (string) ($line['hsn_code'] ?: '-'))->map(function ($lines, $hsn) use ($isIntra) {
            $taxable = $lines->sum('taxable_amount');
            $cgstAmount = $lines->sum('cgst_amount');
            $sgstAmount = $lines->sum('sgst_amount');
            $igstAmount = $lines->sum('igst_amount');
            $gstRate = (float) ($lines->max(fn (array $line) => (float) $line['gst_rate']));

            return [
                'hsn_code' => $hsn,
                'taxable_value' => $taxable,
                'cgst_rate' => $isIntra ? $gstRate / 2 : 0,
                'cgst_amount' => $cgstAmount,
                'sgst_rate' => $isIntra ? $gstRate / 2 : 0,
                'sgst_amount' => $sgstAmount,
                'igst_rate' => $isIntra ? 0 : $gstRate,
                'igst_amount' => $igstAmount,
                'total_tax' => $cgstAmount + $sgstAmount + $igstAmount,
            ];
        })->values()->all();

        $companyLogo = $this->resolvePurchaseInvoiceLogo($company['company_logo'] ?? '');

        return array_merge($company, [
            'purchaseBill' => $purchaseBill,
            'lineItems' => $lineItems,
            'supplierAddress' => $supplierAddress,
            'supplierGstin' => $supplierGstin,
            'supplierState' => $supplierState,
            'supplierStateCode' => $supplierStateCode,
            'companyLogo' => $companyLogo,
            'subtotal' => (float) $purchaseBill->subtotal,
            'taxable_total' => (float) $purchaseBill->taxable_amount,
            'discount' => (float) $purchaseBill->discount,
            'delivery_charges' => (float) $purchaseBill->delivery_charges,
            'cgst' => (float) $purchaseBill->cgst_amount,
            'sgst' => (float) $purchaseBill->sgst_amount,
            'igst' => (float) $purchaseBill->igst_amount,
            'round_off' => (float) $purchaseBill->round_off,
            'tcs' => (float) $purchaseBill->tcs_amount,
            'grand_total' => $grandTotal,
            'total_quantity' => collect($lineItems)->sum('quantity'),
            'show_cgst_sgst' => $isIntra && ((float) $purchaseBill->cgst_amount > 0 || (float) $purchaseBill->sgst_amount > 0),
            'show_igst' => ! $isIntra && (float) $purchaseBill->igst_amount > 0,
            'amount_in_words' => IndianCurrency::toWords($grandTotal),
            'tax_amount_in_words' => IndianCurrency::toWords((float) $purchaseBill->total_gst),
            'hsn_summary' => $hsnSummary,
            'is_cancelled' => $purchaseBill->status === 'cancelled' || $purchaseBill->cancelled_at,
        ]);
    }

    private function purchaseInvoiceFilename(PurchaseBill $purchaseBill): string
    {
        $number = $purchaseBill->supplier_invoice_number
            ?: $purchaseBill->po_number
            ?: 'PO-'.$purchaseBill->id;
        $safeNumber = preg_replace('/[^A-Za-z0-9_-]+/', '-', str_replace(['/', '\\'], '-', $number));

        return 'purchase-invoice-'.$safeNumber.'.pdf';
    }

    private function resolvePurchaseInvoiceLogo(?string $logoPath): string
    {
        $logoPath = trim((string) $logoPath);
        if ($logoPath === '') {
            return public_path('images/sayan-sita-logo.png');
        }

        if (str_starts_with($logoPath, 'http://') || str_starts_with($logoPath, 'https://')) {
            return $logoPath;
        }

        if (str_starts_with($logoPath, '/storage/') || str_starts_with($logoPath, 'storage/')) {
            return public_path(ltrim(str_replace('/storage/', 'storage/', $logoPath), '/'));
        }

        if (str_starts_with($logoPath, '/')) {
            return public_path(ltrim($logoPath, '/'));
        }

        return public_path($logoPath);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $purchaseBill = PurchaseBill::with(['vendor', 'purchaseBillItems'])->findOrFail($id);
        $vendors = Vendor::select('id', 'name', 'address', 'gst_number', 'state', 'state_code')->orderBy('name')->get();
        $existingItemIds = $purchaseBill->purchaseBillItems->pluck('item_id')->filter()->unique()->values();
        if ($existingItemIds->isEmpty()) {
            $existingItemIds = collect($purchaseBill->items ?? [])->pluck('item_id')->filter()->unique()->values();
        }
        $items = Item::query()
            ->where(function ($query) use ($existingItemIds) {
                $query->where('is_active', true);
                if ($existingItemIds->isNotEmpty()) {
                    $query->orWhereIn('id', $existingItemIds);
                }
            })
            ->with([
                'category:id,name',
                'gstMaster:id,tax_name,classification,gst_percentage,cgst_percentage,sgst_percentage,igst_percentage,is_active',
            ])
            ->get([
                'id', 'item_code', 'name', 'category_id', 'hsn_code', 'unit_type', 'primary_unit_id',
                'default_unit_price', 'default_discount_percentage', 'gst_percentage', 'gst_master_id', 'gst_classification',
            ]);
        $categories = Category::query()
            ->where('is_active', true)
            ->orWhereHas('items', fn ($query) => $query->whereIn('items.id', $existingItemIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        $lineItems = $purchaseBill->purchaseBillItems->map(function (PurchaseBillItem $line) {
            $gstRate = (float) $line->gst_rate > 0
                ? (float) $line->gst_rate
                : (float) $line->gst_percentage;
            $hasGstSnapshot = $line->gst_classification !== null
                || $gstRate > 0
                || (float) $line->cgst_rate > 0
                || (float) $line->sgst_rate > 0
                || (float) $line->igst_rate > 0;

            return array_merge($line->toArray(), [
                'line_id' => $line->id,
                'gst_percentage' => $gstRate,
                'gst_rate_snapshot' => $hasGstSnapshot,
            ]);
        })->values();

        $billData = $purchaseBill->toArray();
        foreach (['po_date', 'supplier_invoice_date', 'expected_delivery'] as $dateField) {
            $billData[$dateField] = $purchaseBill->{$dateField}?->format('Y-m-d') ?? '';
        }

        return Inertia::render('PurchaseBills/Edit', [
            'purchaseBill' => $billData,
            'lineItems' => $lineItems,
            'vendors' => $vendors,
            'categories' => $categories,
            'items' => $items,
            'companyStateCode' => $this->gstCalculationService->companyStateCode(),
            'companyState' => \App\Models\Setting::getValue('company_state', ''),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $this->normalizePurchaseBillItems($request);
        $validated = $request->validate($this->purchaseBillValidationRules(true));
        $items = $validated['items'];
        $newAttachmentPaths = [];
        $removedAttachmentPaths = [];

        try {
            $purchaseBill = DB::transaction(function () use ($request, $id, $validated, $items, &$newAttachmentPaths, &$removedAttachmentPaths) {
                $purchaseBill = PurchaseBill::with('purchaseBillItems')->lockForUpdate()->findOrFail($id);
                $lineIds = $purchaseBill->purchaseBillItems->pluck('id');
                if ($lineIds->isNotEmpty() && PurchaseReturnItem::whereIn('purchase_bill_item_id', $lineIds)->exists()) {
                    throw ValidationException::withMessages([
                        'items' => 'This bill has recorded purchase returns. Edit is blocked to preserve debit-note quantities and financial references.',
                    ]);
                }

                $vendor = Vendor::findOrFail($validated['vendor_id']);
                $this->validateSupplierInvoiceUnique(
                    (int) $validated['vendor_id'],
                    $validated['supplier_invoice_number'] ?? null,
                    $purchaseBill->id
                );

                $computed = $this->buildPurchaseComputation($validated, $items, $vendor, false, $purchaseBill);
                $oldStatus = $purchaseBill->status;
                $newStatus = $validated['status'] ?? $oldStatus;
                $billPayload = $computed['payload'];
                $billPayload['cancelled_at'] = $newStatus === 'cancelled'
                    ? ($oldStatus === 'cancelled' ? $purchaseBill->cancelled_at : now())
                    : null;

                $existingAttachments = $purchaseBill->attachments ?? [];
                $removePaths = json_decode($validated['remove_attachment_paths'] ?? '[]', true) ?: [];
                $keptAttachments = array_values(array_filter($existingAttachments, function ($attachment) use ($removePaths, &$removedAttachmentPaths) {
                    $remove = isset($attachment['path']) && in_array($attachment['path'], $removePaths, true);
                    if ($remove) {
                        $removedAttachmentPaths[] = $attachment['path'];
                    }

                    return ! $remove;
                }));
                $newAttachments = [];
                foreach ($request->file('attachments', []) as $index => $file) {
                    if (! $file || ! $file->isValid()) {
                        continue;
                    }
                    $filename = uniqid('purchase_', true).'_'.$index.'.'.$file->getClientOriginalExtension();
                    $path = $file->storeAs('purchase-bills', $filename, 'public');
                    $newAttachmentPaths[] = $path;
                    $newAttachments[] = [
                        'name' => $file->getClientOriginalName(),
                        'path' => $path,
                        'size' => $file->getSize(),
                        'type' => $file->getClientMimeType(),
                    ];
                }

                $this->syncItemMasterHsnCodes($computed['items']);
                $purchaseBill->update(array_merge($billPayload, [
                    'po_date' => $validated['po_date'],
                    'vendor_id' => $validated['vendor_id'],
                    'vendor_address' => $validated['vendor_address'],
                    'deliver_address' => $validated['deliver_address'],
                    'expected_delivery' => $validated['expected_delivery'] ?? null,
                    'items' => $computed['items'],
                    'terms' => $validated['terms'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'reference' => $validated['reference'] ?? null,
                    'status' => $newStatus,
                    'attachments' => array_merge($keptAttachments, $newAttachments),
                    'updated_by' => Auth::id(),
                ]));

                $this->syncPurchaseBillItems($purchaseBill, $computed['line_records'], $items);
                return $purchaseBill;
            });

            foreach ($removedAttachmentPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            $redirect = redirect()->route('purchase-bills.show', $purchaseBill->id)
                ->with('success', 'Purchase bill updated successfully.');

            if (! empty($purchaseBill->supplier_tax_mismatch)) {
                $redirect->with('warning', 'Supplier GST totals differ from calculated GST by more than ₹0.05. Review this purchase.');
            }

            return $redirect;
        } catch (\Throwable $e) {
            foreach ($newAttachmentPaths as $path) {
                Storage::disk('public')->delete($path);
            }
            if ($e instanceof ValidationException) {
                throw $e;
            }
            if ($e instanceof InvalidArgumentException) {
                throw ValidationException::withMessages([
                    'items' => $e->getMessage(),
                    'gst_rule' => $e->getMessage(),
                ]);
            }
            return back()->withErrors(['error' => 'Failed to update purchase bill: '.$e->getMessage()]);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        try {
            $purchaseBill = PurchaseBill::findOrFail($id);

            // Delete associated files
            if ($purchaseBill->attachments) {
                foreach ($purchaseBill->attachments as $attachment) {
                    if (isset($attachment['path'])) {
                        Storage::disk('public')->delete($attachment['path']);
                    }
                }
            }
            
            $purchaseBill->delete();

            return redirect()->route('purchase-bills.index')
                ->with('success', 'Purchase bill deleted successfully.');

        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Failed to delete purchase bill: ' . $e->getMessage()]);
        }
    }

    /**
     * Validate purchase bill GST structure.
     */
    private function purchaseBillValidationRules(bool $includeStatus = false): array
    {
        $rules = [
            'po_date' => 'required|date',
            'inv_cha_no' => 'nullable|string|max:100',
            'supplier_invoice_number' => 'nullable|string|max:100',
            'supplier_invoice_date' => 'nullable|date',
            'vendor_id' => 'required|exists:vendors,id',
            'vendor_address' => 'required|string|max:500',
            'vendor_gstin' => 'nullable|string|max:20',
            'vendor_state' => 'nullable|string|max:100',
            'vendor_state_code' => 'nullable|string|max:4',
            'place_of_supply' => 'nullable|string|max:100',
            'place_of_supply_code' => 'nullable|string|max:4',
            'deliver_address' => 'required|string|max:500',
            'expected_delivery' => 'nullable|date',
            'items' => 'required|array|min:1',
            'items.*.line_id' => 'nullable|integer',
            'items.*.item_id' => 'required|integer|exists:items,id',
            'items.*.quantity' => 'required|numeric|gt:0',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
            'items.*.gst_percentage' => 'nullable|numeric|min:0|max:100',
            'items.*.gst_classification' => 'nullable|string|max:32',
            'items.*.gst_rate_snapshot' => 'nullable|boolean',
            'items.*.cgst_rate' => 'nullable|numeric|min:0|max:100',
            'items.*.sgst_rate' => 'nullable|numeric|min:0|max:100',
            'items.*.igst_rate' => 'nullable|numeric|min:0|max:100',
            'subtotal' => 'required|numeric|min:0',
            'delivery_charges' => 'nullable|numeric|min:0',
            'gst_type' => 'nullable|in:intra,inter',
            'cgst_percentage' => 'nullable|numeric|min:0|max:100',
            'sgst_percentage' => 'nullable|numeric|min:0|max:100',
            'igst_percentage' => 'nullable|numeric|min:0|max:100',
            'cgst_amount' => 'nullable|numeric|min:0',
            'sgst_amount' => 'nullable|numeric|min:0',
            'igst_amount' => 'nullable|numeric|min:0',
            'itc_eligible' => 'nullable|boolean',
            'is_gst_document' => 'nullable|boolean',
            'tcs_percentage' => 'nullable|numeric|min:0|max:100',
            'tcs_amount' => 'nullable|numeric|min:0',
            'round_off' => 'nullable|numeric',
            'gross_amount' => 'nullable|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'total' => 'required|numeric|min:0',
            'net_amount' => 'nullable|numeric|min:0',
            'terms' => 'nullable|string|max:1000',
            'notes' => 'nullable|string|max:1000',
            'reference' => 'nullable|string|max:255',
            'attachments' => 'nullable|array',
            'attachments.*' => 'nullable|file|max:10240',
            'remove_attachment_paths' => 'nullable|string',
        ];

        if ($includeStatus) {
            $rules['status'] = 'nullable|in:draft,sent,received,completed,cancelled';
        } else {
            $rules['status'] = 'nullable|in:draft,sent,received,completed,cancelled';
        }

        return $rules;
    }

    private function normalizePurchaseBillItems(Request $request): void
    {
        $items = $request->input('items');
        if (is_string($items)) {
            $decoded = json_decode($items, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $items = $decoded;
            }
        }

        if (is_array($items)) {
            $items = array_values(array_filter($items, fn ($item) => is_array($item) && ! empty($item['item_id'])));
            $request->merge(['items' => $items]);
        }
    }

    private function validatePurchaseBillGst(array $data): array
    {
        $cgstPercentage = (float) ($data['cgst_percentage'] ?? 0);
        $sgstPercentage = (float) ($data['sgst_percentage'] ?? 0);
        $igstPercentage = (float) ($data['igst_percentage'] ?? 0);

        $hasCgst = $cgstPercentage > 0;
        $hasSgst = $sgstPercentage > 0;
        $hasIgst = $igstPercentage > 0;

        if (($hasCgst xor $hasSgst) && ($hasCgst || $hasSgst)) {
            throw ValidationException::withMessages([
                'gst_rule' => 'Both CGST and SGST are required when either is specified.',
            ]);
        }

        if ($hasIgst && ($hasCgst || $hasSgst)) {
            throw ValidationException::withMessages([
                'gst_rule' => 'You cannot enter IGST with CGST & SGST.',
            ]);
        }

        return [
            'cgst_percentage' => $hasCgst ? $cgstPercentage : 0,
            'sgst_percentage' => $hasSgst ? $sgstPercentage : 0,
            'igst_percentage' => $hasIgst ? $igstPercentage : 0,
        ];
    }

    private function validateSupplierInvoiceUnique(int $vendorId, ?string $supplierInvoiceNumber, ?int $ignoreId = null): void
    {
        $number = trim((string) $supplierInvoiceNumber);
        if ($number === '') {
            return;
        }

        $query = PurchaseBill::query()
            ->where('vendor_id', $vendorId)
            ->where('supplier_invoice_number', $number);

        if ($ignoreId) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'supplier_invoice_number' => 'This supplier invoice number already exists for the selected vendor.',
            ]);
        }
    }

    /**
     * Ensure every purchase bill item has an HSN code.
     */
    private function validatePurchaseBillItemsHsn(array $items): void
    {
        foreach ($items as $item) {
            if (empty($item['item_id'])) {
                continue;
            }

            $hsnCode = trim((string) ($item['hsn_code'] ?? ''));
            if ($hsnCode === '') {
                throw ValidationException::withMessages([
                    'items' => 'HSN Code is required for this product.',
                ]);
            }
        }
    }

    /**
     * Keep item master HSN in sync with latest purchase bill entries.
     */
    private function syncItemMasterHsnCodes(array $items): void
    {
        foreach ($items as $item) {
            $itemId = (int) ($item['item_id'] ?? 0);
            if ($itemId <= 0) {
                continue;
            }

            $hsnCode = trim((string) ($item['hsn_code'] ?? ''));
            if ($hsnCode === '') {
                continue;
            }

            Item::where('id', $itemId)->update(['hsn_code' => $hsnCode]);
        }
    }

    private function buildPurchaseComputation(array $validated, array $items, Vendor $vendor, bool $useRateSnapshots = false, ?PurchaseBill $existingBill = null): array
    {

        $vendorGstin = trim((string) ($validated['vendor_gstin'] ?? $vendor->gst_number ?? ''));
        $vendorState = trim((string) ($validated['vendor_state'] ?? $vendor->state ?? ''));
        $vendorStateCode = $this->gstCalculationService->normalizeStateCode(
            $validated['vendor_state_code'] ?? $vendor->state_code ?? null,
            $vendorState ?: null
        );

        $place = $this->gstCalculationService->resolvePlaceOfSupply(
            $vendorStateCode !== '' ? $vendorStateCode : null,
            $vendorState ?: null,
            $validated['place_of_supply_code'] ?? null,
            $validated['place_of_supply'] ?? null,
        );

        // Domestic ordinary purchases: supply type is always derived from place of supply.
        $supplyType = $place['supply_type'];
        $gstLines = [];
        $enrichedItems = [];
        $lineRecords = [];
        $inventoryLines = [];

        foreach ($items as $index => $row) {
            if (empty($row['item_id'])) {
                continue;
            }

            $itemMaster = Item::with(['gstMaster', 'category'])->find($row['item_id']);
            if (! $itemMaster) {
                throw ValidationException::withMessages([
                    'items' => "Product #{$row['item_id']} not found.",
                ]);
            }

            $unit = $this->resolveItemUnit($itemMaster, isset($row['unit_id']) ? (int) $row['unit_id'] : null);
            $master = $itemMaster->gstMaster;

            $effectiveHsn = $this->resolveEffectiveHsn($row, $itemMaster, $existingBill);
            $row['hsn_code'] = $effectiveHsn;
            $items[$index] = $row;
            if ($effectiveHsn === '') {
                throw ValidationException::withMessages([
                    "items.{$index}.hsn_code" => 'HSN Code is required for this product.',
                ]);
            }
            $lineUsesSnapshot = $useRateSnapshots || filter_var($row['gst_rate_snapshot'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $classification = $lineUsesSnapshot
                ? ($row['gst_classification'] ?? GstCalculationService::TAXABLE)
                : ($master?->classification ?? $itemMaster->gst_classification ?? GstCalculationService::TAXABLE);

            $lineInput = [
                'quantity' => $row['quantity'] ?? 0,
                'unit_rate' => $row['unit_price'] ?? 0,
                'discount_percentage' => $row['discount_percentage'] ?? 0,
                'gst_classification' => $classification,
                'gst_percentage' => $lineUsesSnapshot
                    ? ($row['gst_percentage'] ?? $row['gst_rate'] ?? 0)
                    : ($master?->gst_percentage ?? $itemMaster->gst_percentage),
                'gst_master_id' => $lineUsesSnapshot
                    ? ($row['gst_master_id'] ?? $itemMaster->gst_master_id)
                    : ($master?->id ?? $itemMaster->gst_master_id),
                'gst_rate_snapshot' => $lineUsesSnapshot,
            ];

            if ($lineUsesSnapshot) {
                $lineInput['cgst_percentage'] = $row['cgst_rate'] ?? 0;
                $lineInput['sgst_percentage'] = $row['sgst_rate'] ?? 0;
                $lineInput['igst_percentage'] = $row['igst_rate'] ?? 0;
            } elseif ($master) {
                $lineInput['cgst_percentage'] = $master->cgst_percentage;
                $lineInput['sgst_percentage'] = $master->sgst_percentage;
                $lineInput['igst_percentage'] = $master->igst_percentage;
            }

            $gstLines[] = $lineInput;
            try {
                $calculated = $this->gstCalculationService->calculateLine($lineInput, $supplyType);
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException(
                    "Line ".($index + 1)." ({$itemMaster->name}): ".$e->getMessage(),
                    0,
                    $e
                );
            }

            $netRate = $calculated['quantity'] > 0
                ? round($calculated['taxable_amount'] / $calculated['quantity'], 2)
                : 0;

            $enriched = array_merge($row, [
                'unit_id' => $unit->id,
                'unit_name' => $unit->name,
                'product_name' => $itemMaster->name,
                'category_id' => $itemMaster->category_id,
                'gst_classification' => $calculated['gst_classification'],
                'gst_percentage' => $calculated['gst_rate'],
                'net_rate' => $netRate,
                'amount' => $calculated['line_total'],
            ]);
            $enrichedItems[] = $enriched;

            $lineRecords[] = [
                'item_id' => $itemMaster->id,
                'unit_id' => $unit->id,
                'category_id' => $itemMaster->category_id,
                'product_name' => $itemMaster->name,
                'unit_name' => $unit->name,
                'hsn_code' => $effectiveHsn,
                'quantity' => $calculated['quantity'],
                'unit_price' => $calculated['unit_rate'],
                'discount_percentage' => $calculated['discount_percentage'],
                'discount_amount' => $calculated['discount_amount'],
                'gross_amount' => $calculated['gross_amount'],
                'taxable_amount' => $calculated['taxable_amount'],
                'total' => $calculated['line_total'],
                'gst_classification' => $calculated['gst_classification'],
                'gst_percentage' => $calculated['gst_rate'],
                'gst_rate' => $calculated['gst_rate'],
                'cgst_rate' => $calculated['cgst_rate'],
                'sgst_rate' => $calculated['sgst_rate'],
                'igst_rate' => $calculated['igst_rate'],
                'cgst_amount' => $calculated['cgst_amount'],
                'sgst_amount' => $calculated['sgst_amount'],
                'igst_amount' => $calculated['igst_amount'],
                'total_gst' => $calculated['total_gst'],
                'gst_master_id' => $lineInput['gst_master_id'] ?? null,
                'line_index' => $index,
            ];

            $inventoryLines[] = [
                'item' => $itemMaster,
                'unit' => $unit,
                'quantity' => (float) $calculated['quantity'],
                'unit_cost' => (float) $calculated['unit_rate'],
            ];
        }

        $roundOff = (float) ($validated['round_off'] ?? 0);
        $document = $this->gstCalculationService->calculateDocument($gstLines, $supplyType, 0);

        $deliveryCharges = (float) ($validated['delivery_charges'] ?? 0);
        $tcsPercentage = (float) ($validated['tcs_percentage'] ?? 0);
        $discountAmount = (float) ($validated['discount'] ?? 0);

        $totals = $document['totals'];
        $preRoundTotal = $totals['taxable_amount'] + $totals['exempted_amount'] + $totals['total_gst'] + $deliveryCharges;
        $tcsAmount = round($preRoundTotal * ($tcsPercentage / 100), 2);
        $netAmount = round(max(0, $preRoundTotal + $tcsAmount + $roundOff - $discountAmount), 2);

        $clientGst = (float) ($validated['cgst_amount'] ?? 0)
            + (float) ($validated['sgst_amount'] ?? 0)
            + (float) ($validated['igst_amount'] ?? 0);
        $supplierTaxMismatch = abs($clientGst - (float) $totals['total_gst']) > 0.05;

        $headerPercentages = $this->validatePurchaseBillGst($validated);
        if ((float) $totals['taxable_amount'] > 0 && $supplyType === 'intra') {
            $headerPercentages['cgst_percentage'] = $totals['taxable_amount'] > 0
                ? round(((float) $totals['cgst_amount'] / (float) $totals['taxable_amount']) * 100, 3)
                : 0;
            $headerPercentages['sgst_percentage'] = $totals['taxable_amount'] > 0
                ? round(((float) $totals['sgst_amount'] / (float) $totals['taxable_amount']) * 100, 3)
                : 0;
        } elseif ((float) $totals['taxable_amount'] > 0 && $supplyType === 'inter') {
            $headerPercentages['igst_percentage'] = round(((float) $totals['igst_amount'] / (float) $totals['taxable_amount']) * 100, 3);
        }

        $subtotal = round($totals['taxable_amount'] + $totals['exempted_amount'], 2);
        $grossAmountWithDelivery = round($subtotal + $deliveryCharges, 2);

        $itcEligible = filter_var($validated['itc_eligible'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isGstDocument = filter_var($validated['is_gst_document'] ?? true, FILTER_VALIDATE_BOOLEAN);

        return [
            'items' => $enrichedItems,
            'line_records' => $lineRecords,
            'inventory_lines' => $inventoryLines,
            'payload' => [
                'inv_cha_no' => $validated['inv_cha_no'] ?? null,
                'supplier_invoice_number' => trim((string) ($validated['supplier_invoice_number'] ?? '')) ?: null,
                'supplier_invoice_date' => $validated['supplier_invoice_date'] ?? null,
                'vendor_gstin' => $vendorGstin ?: null,
                'vendor_state' => $vendorState ?: $place['place_of_supply'],
                'vendor_state_code' => $place['place_of_supply_code'],
                'place_of_supply' => $place['place_of_supply'],
                'place_of_supply_code' => $place['place_of_supply_code'],
                'supply_type' => $supplyType,
                'subtotal' => $subtotal,
                'delivery_charges' => $deliveryCharges,
                'gst_type' => $supplyType,
                'cgst_percentage' => $headerPercentages['cgst_percentage'],
                'sgst_percentage' => $headerPercentages['sgst_percentage'],
                'igst_percentage' => $headerPercentages['igst_percentage'],
                'cgst_amount' => $totals['cgst_amount'],
                'sgst_amount' => $totals['sgst_amount'],
                'igst_amount' => $totals['igst_amount'],
                'taxable_amount' => $totals['taxable_amount'],
                'exempted_amount' => $totals['exempted_amount'],
                'gross_subtotal' => $totals['gross_subtotal'],
                'total_gst' => $totals['total_gst'],
                'tax' => $totals['total_gst'],
                'supplier_tax_mismatch' => $supplierTaxMismatch,
                'itc_eligible' => $itcEligible,
                'is_gst_document' => $isGstDocument,
                'tcs_percentage' => $tcsPercentage,
                'tcs_amount' => $tcsAmount,
                'round_off' => $roundOff,
                'gross_amount' => $grossAmountWithDelivery,
                'discount' => $discountAmount,
                'total' => $netAmount,
                'net_amount' => $netAmount,
            ],
        ];
    }

    private function resolveEffectiveHsn(array $row, Item $itemMaster, ?PurchaseBill $existingBill = null): string
    {
        $lineId = (int) ($row['line_id'] ?? 0);
        if ($lineId > 0 && $existingBill) {
            $savedLine = PurchaseBillItem::query()
                ->where('id', $lineId)
                ->where('purchase_bill_id', $existingBill->id)
                ->first();
            $savedHsn = trim((string) ($savedLine?->hsn_code ?? ''));
            if ($savedHsn !== '') {
                return $savedHsn;
            }
        }

        $submittedHsn = trim((string) ($row['hsn_code'] ?? ''));
        if ($submittedHsn !== '') {
            return $submittedHsn;
        }

        return trim((string) ($itemMaster->hsn_code ?? ''));
    }

    private function persistPurchaseBillItems(PurchaseBill $purchaseBill, array $lineRecords): void
    {
        foreach ($lineRecords as $record) {
            unset($record['line_index']);
            PurchaseBillItem::create(array_merge($record, [
                'purchase_bill_id' => $purchaseBill->id,
            ]));
        }
    }

    private function syncPurchaseBillItems(PurchaseBill $purchaseBill, array $lineRecords, array $submittedItems): void
    {
        $existing = $purchaseBill->purchaseBillItems()->lockForUpdate()->get()->keyBy('id');
        $retained = [];

        foreach ($lineRecords as $record) {
            $lineIndex = (int) ($record['line_index'] ?? 0);
            $submitted = $submittedItems[$lineIndex] ?? [];
            $lineId = (int) ($submitted['line_id'] ?? 0);
            unset($record['line_index']);

            if ($lineId > 0) {
                $line = $existing->get($lineId);
                if (! $line) {
                    throw ValidationException::withMessages([
                        "items.{$lineIndex}.line_id" => 'This purchase line does not belong to the bill being edited.',
                    ]);
                }
                $line->update($record);
                $retained[] = $lineId;
                continue;
            }

            $purchaseBill->purchaseBillItems()->create($record);
        }

        $removeIds = $existing->keys()->diff($retained);
        if ($removeIds->isNotEmpty()) {
            $purchaseBill->purchaseBillItems()->whereIn('id', $removeIds)->delete();
        }
    }

    private function resolveItemUnit(Item $item, ?int $unitId): Unit
    {
        if ($unitId) {
            $unit = Unit::find($unitId);
            if ($unit) {
                $this->inventoryService->assertItemUnitAllowed($item, $unit);

                return $unit;
            }
        }

        if ($item->primary_unit_id) {
            $unit = Unit::find($item->primary_unit_id);
            if ($unit) {
                return $unit;
            }
        }

        $unit = Unit::query()
            ->where('name', $item->unit_type)
            ->orWhere('code', $item->unit_type)
            ->first();

        if (! $unit) {
            throw ValidationException::withMessages([
                'items' => "Unit is not configured for product {$item->name}.",
            ]);
        }

        return $unit;
    }

    public function createReturn(string $id)
    {
        $purchaseBill = PurchaseBill::with(['vendor', 'purchaseBillItems.item'])->findOrFail($id);

        if ($purchaseBill->isDebitNote()) {
            return redirect()->route('purchase-bills.show', $purchaseBill->id)
                ->withErrors(['error' => 'Cannot return against a debit note.']);
        }

        if ($purchaseBill->status === 'cancelled') {
            return redirect()->route('purchase-bills.show', $purchaseBill->id)
                ->withErrors(['error' => 'Cancelled purchase bills cannot be returned.']);
        }

        $lines = $purchaseBill->purchaseBillItems->map(function (PurchaseBillItem $line) {
            $prior = $this->returnedQuantityForPurchaseLine($line->id);
            $originalQty = (float) $line->quantity;
            $returnable = max(0, round($originalQty - $prior, 3));

            return [
                'id' => $line->id,
                'product_name' => $line->product_name,
                'unit_name' => $line->unit_name,
                'quantity' => $originalQty,
                'quantity_returned_prior' => $prior,
                'quantity_returnable' => $returnable,
                'unit_price' => (float) $line->unit_price,
                'total' => (float) $line->total,
            ];
        })->values();

        return Inertia::render('PurchaseBills/Return', [
            'purchaseBill' => $purchaseBill,
            'lines' => $lines,
        ]);
    }

    public function storeReturn(Request $request, string $id)
    {
        $purchaseBill = PurchaseBill::with(['vendor', 'purchaseBillItems.item'])->findOrFail($id);

        if ($purchaseBill->isDebitNote() || $purchaseBill->status === 'cancelled') {
            throw ValidationException::withMessages(['error' => 'Invalid purchase bill for return.']);
        }

        $validated = $request->validate([
            'debit_note_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
            'return_items' => 'required|array|min:1',
            'return_items.*.purchase_bill_item_id' => 'required|exists:purchase_bill_items,id',
            'return_items.*.quantity_returned' => 'required|numeric|min:0.01',
        ]);

        $linesById = $purchaseBill->purchaseBillItems->keyBy('id');
        $itemsPayload = [];
        $lineMeta = [];

        foreach ($validated['return_items'] as $index => $row) {
            $lineId = (int) $row['purchase_bill_item_id'];
            $line = $linesById->get($lineId);
            if (! $line || (int) $line->purchase_bill_id !== (int) $purchaseBill->id) {
                throw ValidationException::withMessages([
                    "return_items.{$index}.purchase_bill_item_id" => 'Line does not belong to this purchase bill.',
                ]);
            }

            $qtyReturned = (float) $row['quantity_returned'];
            $prior = $this->returnedQuantityForPurchaseLine($lineId);
            $max = max(0, (float) $line->quantity - $prior);
            if ($qtyReturned - $max > 0.0001) {
                throw ValidationException::withMessages([
                    "return_items.{$index}.quantity_returned" => "Return quantity exceeds available (max {$max}).",
                ]);
            }

            $ratio = (float) $line->quantity > 0 ? $qtyReturned / (float) $line->quantity : 0;
            $scale = fn (float $v) => round($v * $ratio, 2);

            $itemsPayload[] = [
                'item_id' => $line->item_id,
                'unit_id' => $line->unit_id,
                'hsn_code' => $line->hsn_code,
                'quantity' => $qtyReturned,
                'unit_price' => (float) $line->unit_price,
                'discount_percentage' => (float) $line->discount_percentage,
                'discount_amount' => $scale((float) $line->discount_amount),
                'gst_classification' => $line->gst_classification,
                'gst_percentage' => $line->gst_rate ?? $line->gst_percentage,
                'gst_rate' => $line->gst_rate ?? $line->gst_percentage,
                'cgst_rate' => $line->cgst_rate,
                'sgst_rate' => $line->sgst_rate,
                'igst_rate' => $line->igst_rate,
            ];

            $lineMeta[] = [
                'source_line' => $line,
                'qty_returned' => $qtyReturned,
            ];
        }

        try {
            $computed = $this->buildPurchaseComputation(
                [
                    'po_date' => $validated['debit_note_date'],
                    'vendor_id' => $purchaseBill->vendor_id,
                    'vendor_address' => $purchaseBill->vendor_address,
                    'deliver_address' => $purchaseBill->deliver_address,
                    'supplier_invoice_number' => 'DN-'.uniqid(),
                    'supplier_invoice_date' => $validated['debit_note_date'],
                    'place_of_supply' => $purchaseBill->place_of_supply,
                    'place_of_supply_code' => $purchaseBill->place_of_supply_code,
                    'status' => 'received',
                    'gst_type' => $purchaseBill->supply_type === 'inter' ? 'inter' : 'intra',
                    'cgst_percentage' => $purchaseBill->cgst_percentage,
                    'sgst_percentage' => $purchaseBill->sgst_percentage,
                    'igst_percentage' => $purchaseBill->igst_percentage,
                    'subtotal' => 0,
                    'total' => 0,
                    'notes' => $validated['notes'] ?? null,
                ],
                $itemsPayload,
                $purchaseBill->vendor,
                true
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['gst_rule' => $e->getMessage()]);
        }

        $debitTotal = (float) ($computed['payload']['total'] ?? $computed['payload']['net_amount'] ?? 0);

        DB::beginTransaction();

        try {
            $lastPO = PurchaseBill::latest('id')->first();
            $poNumber = 'DN-'.str_pad((string) (($lastPO ? $lastPO->id + 1 : 1)), 6, '0', STR_PAD_LEFT);

            $debitNote = PurchaseBill::create(array_merge($computed['payload'], [
                'po_number' => $poNumber,
                'document_type' => 'debit_note',
                'original_purchase_bill_id' => $purchaseBill->id,
                'return_of_purchase_bill_id' => $purchaseBill->id,
                'po_date' => $validated['debit_note_date'],
                'vendor_id' => $purchaseBill->vendor_id,
                'vendor_address' => $purchaseBill->vendor_address,
                'deliver_address' => $purchaseBill->deliver_address,
                'items' => $computed['items'],
                'notes' => $validated['notes'] ?? null,
                'reference' => $purchaseBill->po_number,
                'status' => 'received',
                'created_by' => Auth::id(),
            ]));

            foreach ($computed['line_records'] as $idx => $record) {
                unset($record['line_index']);
                $debitNote->purchaseBillItems()->create($record);

                $meta = $lineMeta[$idx] ?? null;
                if (! $meta) {
                    continue;
                }

                /** @var PurchaseBillItem $source */
                $source = $meta['source_line'];
                PurchaseReturnItem::create([
                    'purchase_bill_id' => $debitNote->id,
                    'purchase_bill_item_id' => $source->id,
                    'quantity_returned' => $meta['qty_returned'],
                ]);

            }

            $purchaseBill->total = max(0, round((float) $purchaseBill->total - $debitTotal, 2));
            $purchaseBill->net_amount = max(0, round((float) $purchaseBill->net_amount - $debitTotal, 2));
            $purchaseBill->save();

            DB::commit();

            return redirect()->route('purchase-bills.show', $debitNote->id)
                ->with('success', 'Purchase return (debit note) recorded successfully.');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Failed to store purchase return', ['error' => $e->getMessage()]);

            return back()->withErrors(['error' => 'Failed to create debit note: '.$e->getMessage()]);
        }
    }

    private function returnedQuantityForPurchaseLine(int $purchaseBillItemId): float
    {
        return (float) PurchaseReturnItem::query()
            ->where('purchase_bill_item_id', $purchaseBillItemId)
            ->whereHas('debitNote', function ($q) {
                $q->where('document_type', 'debit_note')
                    ->where('status', '!=', 'cancelled');
            })
            ->sum('quantity_returned');
    }
}
