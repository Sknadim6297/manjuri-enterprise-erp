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
use App\Models\Item;
use App\Models\PurchaseBillItem;
use App\Models\PurchaseReturnItem;
use App\Models\Unit;
use App\Services\GstCalculationService;
use App\Services\InventoryService;
use App\Exports\PurchaseBillsExport;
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
        // Handle items field - convert array to JSON string if needed for FormData submissions
        $requestData = $request->all();
        if (isset($requestData['items']) && is_array($requestData['items'])) {
            $requestData['items'] = json_encode($requestData['items']);
            $request->merge($requestData);
        }
        
        $validated = $request->validate($this->purchaseBillValidationRules());

        $items = is_array($validated['items'])
            ? $validated['items']
            : json_decode($validated['items'], true);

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

            $this->syncPurchaseInventory($purchaseBill, $computed['inventory_lines'], null, $status);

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

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $purchaseBill = PurchaseBill::with(['vendor'])->findOrFail($id);
        $vendors = Vendor::select('id', 'name', 'address', 'gst_number', 'state', 'state_code')->orderBy('name')->get();
        $items = Item::active()
            ->with([
                'category:id,name',
                'gstMaster:id,tax_name,classification,gst_percentage,cgst_percentage,sgst_percentage,igst_percentage,is_active',
            ])
            ->get([
                'id', 'item_code', 'name', 'category_id', 'hsn_code', 'unit_type', 'primary_unit_id',
                'default_unit_price', 'default_discount_percentage', 'gst_percentage', 'gst_master_id', 'gst_classification',
            ]);

        return Inertia::render('PurchaseBills/Edit', [
            'purchaseBill' => $purchaseBill,
            'vendors' => $vendors,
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
        $purchaseBill = PurchaseBill::findOrFail($id);

        $validated = $request->validate($this->purchaseBillValidationRules(true));

        $items = is_array($validated['items'])
            ? $validated['items']
            : json_decode($validated['items'], true);

        $vendor = Vendor::findOrFail($validated['vendor_id']);
        $this->validateSupplierInvoiceUnique(
            (int) $validated['vendor_id'],
            $validated['supplier_invoice_number'] ?? null,
            $purchaseBill->id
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
        $oldStatus = $purchaseBill->status;
        $newStatus = $validated['status'] ?? $oldStatus;

        if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
            $billPayload['cancelled_at'] = now();
        } elseif ($newStatus !== 'cancelled') {
            $billPayload['cancelled_at'] = null;
        }

        DB::beginTransaction();

        try {
            $purchaseBill->update(array_merge($billPayload, [
                'po_date' => $validated['po_date'],
                'vendor_id' => $validated['vendor_id'],
                'vendor_address' => $validated['vendor_address'],
                'deliver_address' => $validated['deliver_address'],
                'expected_delivery' => $validated['expected_delivery'],
                'items' => $items,
                'terms' => $validated['terms'],
                'notes' => $validated['notes'],
                'reference' => $validated['reference'],
                'status' => $newStatus,
                'updated_by' => Auth::id(),
            ]));

            $purchaseBill->purchaseBillItems()->delete();
            $this->persistPurchaseBillItems($purchaseBill, $computed['line_records']);

            // Handle new file attachments
            if ($request->hasFile('attachments')) {
                $existingAttachments = $purchaseBill->attachments ?? [];
                $newAttachments = [];
                
                foreach ($request->file('attachments') as $index => $file) {
                    if ($file && $file->isValid()) {
                        $filename = time() . '_' . $index . '_' . $file->getClientOriginalName();
                        $path = $file->storeAs('purchase-bills', $filename, 'public');
                        $newAttachments[] = [
                            'name' => $file->getClientOriginalName(),
                            'path' => $path,
                            'size' => $file->getSize(),
                            'type' => $file->getClientMimeType()
                        ];
                    }
                }
                
                $allAttachments = array_merge($existingAttachments, $newAttachments);
                $purchaseBill->update(['attachments' => $allAttachments]);
            }

            $this->syncPurchaseInventory($purchaseBill, $computed['inventory_lines'], $oldStatus, $newStatus);

            DB::commit();

            $redirect = redirect()->route('purchase-bills.show', $purchaseBill->id)
                ->with('success', 'Purchase bill updated successfully.');

            if (! empty($billPayload['supplier_tax_mismatch'])) {
                $redirect->with('warning', 'Supplier GST totals differ from calculated GST by more than ₹0.05. Review this purchase.');
            }

            return $redirect;

        } catch (\Exception $e) {
            DB::rollback();

            if ($e instanceof ValidationException) {
                throw $e;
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

            $this->inventoryService->reverseReferenceMovements('purchase_bill', (int) $purchaseBill->id, 'purchase bill deleted');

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
            'items' => 'required',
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
            'attachments.*' => 'nullable|file|max:10240',
        ];

        if ($includeStatus) {
            $rules['status'] = 'nullable|in:draft,sent,received,completed,cancelled';
        } else {
            $rules['status'] = 'nullable|in:draft,sent,received,completed,cancelled';
        }

        return $rules;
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

    private function buildPurchaseComputation(array $validated, array $items, Vendor $vendor, bool $useRateSnapshots = false): array
    {
        $this->validatePurchaseBillItemsHsn($items);
        $this->syncItemMasterHsnCodes($items);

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
            $classification = $useRateSnapshots
                ? ($row['gst_classification'] ?? GstCalculationService::TAXABLE)
                : ($master?->classification ?? $itemMaster->gst_classification ?? GstCalculationService::TAXABLE);

            $lineInput = [
                'quantity' => $row['quantity'] ?? 0,
                'unit_rate' => $row['unit_price'] ?? 0,
                'discount_percentage' => $row['discount_percentage'] ?? 0,
                'gst_classification' => $classification,
                'gst_percentage' => $useRateSnapshots
                    ? ($row['gst_percentage'] ?? $row['gst_rate'] ?? 0)
                    : ($master?->gst_percentage ?? $itemMaster->gst_percentage),
                'gst_master_id' => $useRateSnapshots
                    ? $itemMaster->gst_master_id
                    : ($master?->id ?? $itemMaster->gst_master_id),
                'gst_rate_snapshot' => $useRateSnapshots,
            ];

            if ($useRateSnapshots) {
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
                'hsn_code' => $row['hsn_code'] ?? $itemMaster->hsn_code,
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

    private function persistPurchaseBillItems(PurchaseBill $purchaseBill, array $lineRecords): void
    {
        foreach ($lineRecords as $record) {
            unset($record['line_index']);
            PurchaseBillItem::create(array_merge($record, [
                'purchase_bill_id' => $purchaseBill->id,
            ]));
        }
    }

    private function inventoryAppliesForStatus(?string $status): bool
    {
        return in_array($status, ['received', 'completed'], true);
    }

    private function syncPurchaseInventory(PurchaseBill $purchaseBill, array $inventoryLines, ?string $oldStatus, string $newStatus): void
    {
        $wasApplied = $this->inventoryAppliesForStatus($oldStatus);
        $shouldApply = $this->inventoryAppliesForStatus($newStatus);

        if ($wasApplied || $shouldApply || $newStatus === 'cancelled') {
            $this->inventoryService->reverseReferenceMovements(
                'purchase_bill',
                (int) $purchaseBill->id,
                $newStatus === 'cancelled' ? 'purchase cancelled' : 'purchase updated'
            );
        }

        if (! $shouldApply || $newStatus === 'cancelled') {
            return;
        }

        foreach ($inventoryLines as $line) {
            if ($line['quantity'] <= 0) {
                continue;
            }

            $this->inventoryService->applyMovement(
                $line['item'],
                $line['unit'],
                $line['quantity'],
                'in',
                'purchase_bill',
                (int) $purchaseBill->id,
                'From Purchase Bill: '.$purchaseBill->po_number,
                false,
                $line['unit_cost']
            );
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

        if (! $this->inventoryAppliesForStatus($purchaseBill->status)) {
            return redirect()->route('purchase-bills.show', $purchaseBill->id)
                ->withErrors(['error' => 'Stock was not received on this bill; return is not allowed.']);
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

        if ($purchaseBill->isDebitNote() || $purchaseBill->status === 'cancelled' || ! $this->inventoryAppliesForStatus($purchaseBill->status)) {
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

                $item = Item::find($source->item_id);
                $unit = Unit::find($source->unit_id);
                if ($item && $unit) {
                    $this->inventoryService->applyMovement(
                        $item,
                        $unit,
                        -1 * (float) $meta['qty_returned'],
                        'purchase_return',
                        'purchase_bill',
                        (int) $debitNote->id,
                        'Debit note '.$poNumber.' purchase return'
                    );
                }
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
