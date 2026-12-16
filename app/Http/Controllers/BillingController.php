<?php

namespace App\Http\Controllers;

use App\Models\BillingCompany;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CreditNoteItem;
use App\Models\Invoice;
use App\Models\InvoiceProductItem;
use App\Models\Payment;
use App\Models\Stock;
use App\Models\Setting;
use App\Models\Unit;
use App\Services\GstCalculationService;
use App\Services\InventoryService;
use App\Support\FinancialYear;
use App\Support\IndianCurrency;
use App\Support\InvoiceNumberFormatter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;
use RuntimeException;

class BillingController extends Controller
{
	public function __construct(
		protected GstCalculationService $gstService,
		protected InventoryService $inventoryService
	) {
	}

	public function index(Request $request)
	{
		$query = Invoice::with(['customer', 'billingCompany:id,name'])
			->select(
				'id',
				'company_id',
				'invoice_number',
				'invoice_date',
				'financial_year',
				'document_type',
				'customer_id',
				'total',
				'amount_paid',
				'due_amount',
				'payment_status',
				'status',
				'supply_type',
				'total_gst',
				'created_at'
			)
			->orderBy('created_at', 'desc');

		$documentFilter = $request->input('document_type', 'sales');
		if ($documentFilter === 'credit_note') {
			$query->where('document_type', 'credit_note');
		} elseif ($documentFilter === 'all') {
			// no document_type restriction
		} else {
			$query->where(function ($q) {
				$q->whereNull('document_type')
					->orWhereIn('document_type', ['tax_invoice', 'bill_of_supply']);
			});
		}

		if ($request->filled('search')) {
			$search = $request->search;
			$query->where(function ($q) use ($search) {
				$q->where('invoice_number', 'like', "%{$search}%")
					->orWhere('reference_number', 'like', "%{$search}%")
					->orWhereHas('customer', function ($customerQuery) use ($search) {
						$customerQuery->where('name', 'like', "%{$search}%")
							->orWhere('email', 'like', "%{$search}%")
							->orWhere('mobile_number', 'like', "%{$search}%")
							->orWhere('cust_id', 'like', "%{$search}%");
					});
			});
		}

		if ($request->filled('customer_id')) {
			$query->where('customer_id', $request->customer_id);
		}

		if ($request->filled('payment_status')) {
			$query->where('payment_status', $request->payment_status);
		}

		if ($request->filled('financial_year')) {
			$query->where('financial_year', $request->financial_year);
		}

		if ($request->filled('invoice_date_from')) {
			$query->whereDate('invoice_date', '>=', $request->invoice_date_from);
		}

		if ($request->filled('invoice_date_to')) {
			$query->whereDate('invoice_date', '<=', $request->invoice_date_to);
		}

		if ($request->filled('category_id')) {
			$query->whereHas('productItems', function ($q) use ($request) {
				$q->where('category_id', $request->category_id);
			});
		}

		if ($request->filled('item_id')) {
			$query->whereHas('productItems', function ($q) use ($request) {
				$q->where('item_id', $request->item_id);
			});
		}

		if ($request->filled('supply_type')) {
			$query->where('supply_type', $request->supply_type);
		}

		if ($request->filled('company_id')) {
			$query->where('company_id', $request->company_id);
		}

		$invoices = $query->paginate(15)->withQueryString();
		$customers = Customer::select('id', 'name')->orderBy('name')->get();
		$billingCompanies = BillingCompany::query()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'is_active', 'is_default']);
		$financialYears = Invoice::query()
			->whereNotNull('financial_year')
			->distinct()
			->orderByDesc('financial_year')
			->pluck('financial_year');

		return Inertia::render('Billing/Index', [
			'invoices' => $invoices,
			'customers' => $customers,
			'billingCompanies' => $billingCompanies,
			'financialYears' => $financialYears,
			'filters' => array_merge(
				$request->only([
					'search',
					'customer_id',
					'payment_status',
					'financial_year',
					'invoice_date_from',
					'invoice_date_to',
					'category_id',
					'item_id',
					'supply_type',
					'company_id',
				]),
				['document_type' => $documentFilter]
			),
		]);
	}

	public function create(Request $request)
	{
		$customers = Customer::select(
			'id',
			'name',
			'email',
			'mobile_number',
			'address',
			'delivery_address',
			'pincode',
			'location',
			'state',
			'state_code',
			'gst_number',
			'is_gst_registered'
		)->orderBy('name')->get();

		$billingCompanies = $this->activeBillingCompaniesForForms();
		$defaultCompany = $billingCompanies->firstWhere('is_default', true) ?? $billingCompanies->first();
		$companyAddressOptions = $this->getCompanyAddressOptions($defaultCompany);

		$categories = Category::with(['items' => function ($query) {
			$query->active()->orderBy('name')->with([
				'gstMaster',
				'units',
				'stocks' => function ($stockQuery) {
					$stockQuery->orderBy('id');
				},
			]);
		}])->where('is_active', true)->orderBy('name')->get(['id', 'name', 'discount_percentage']);

		$units = Unit::active()->orderBy('name')->get(['id', 'name', 'code', 'allows_decimal']);

		if ($defaultCompany) {
			$this->gstService->useBillingCompany($defaultCompany);
		}

		return Inertia::render('Billing/Create', [
			'customers' => $customers,
			'categories' => $categories,
			'units' => $units,
			'billingCompanies' => $billingCompanies,
			'defaultCompanyId' => $defaultCompany?->id,
			'companyAddressOptions' => $companyAddressOptions,
			'companyStateCode' => $this->gstService->companyStateCode(),
			'prefillCustomerId' => $request->get('customer_id'),
		]);
	}

	public function store(Request $request)
	{
		$this->mergeJsonLineItems($request);

		if (! empty($request->input('service_items'))) {
			throw ValidationException::withMessages([
				'service_items' => 'Service line items are no longer supported on new sales invoices.',
			]);
		}

		$validated = $this->validateInvoicePayload($request, creating: true);

		$productItems = $validated['product_items'] ?? [];
		if (empty($productItems)) {
			throw ValidationException::withMessages([
				'product_items' => 'Please add at least one product item.',
			]);
		}

		$fingerprint = $this->submissionFingerprint($validated, $productItems);
		if (! Cache::add('billing:store:'.$fingerprint, 1, now()->addMinutes(2))) {
			throw ValidationException::withMessages([
				'error' => 'This invoice submission was already received. Please check your invoice list.',
			]);
		}

		$lock = Cache::lock('billing:store:lock:'.Auth::id(), 30);
		if (! $lock->get()) {
			throw ValidationException::withMessages([
				'error' => 'Another invoice is being saved. Please wait and try again.',
			]);
		}

		try {
			$customer = Customer::findOrFail($validated['customer_id']);
			$billingCompany = $this->resolveBillingCompany((int) $validated['company_id']);
			$this->gstService->useBillingCompany($billingCompany);
			$buyerLogoPath = $this->storeBuyerLogo($request);

			[$headerContext, $gstLines, $lineMeta] = $this->prepareProductGstLines(
				$productItems,
				$customer,
				$validated
			);

			$roundOff = (float) ($validated['round_off'] ?? 0);
			$document = $this->calculateGstDocument($gstLines, $headerContext['supply_type'], $roundOff);

			$productRows = $this->mapProductRows($document['lines'], $lineMeta);
			$totals = $document['totals'];

			$invoiceDiscountPercent = (float) ($validated['discount_percentage'] ?? 0);
			$invoiceDiscount = $invoiceDiscountPercent > 0
				? round($totals['grand_total'] * $invoiceDiscountPercent / 100, 2)
				: (float) ($validated['discount_amount'] ?? 0);

			$totalAmount = max(0, round($totals['grand_total'] - $invoiceDiscount, 2));
			$advancePayment = min((float) ($validated['advance_payment'] ?? 0), $totalAmount);
			$dueAmount = round($totalAmount - $advancePayment, 2);
			$paymentStatus = $this->resolvePaymentStatus($advancePayment, $totalAmount);

			$financialYear = FinancialYear::fromDate($validated['invoice_date']);
			[$selectedCompanyAddress, $selectedCompanyAddressLabel] = $this->resolveCompanyAddress($validated, null, $billingCompany);
			$companySnapshot = $billingCompany->toInvoiceSnapshot($selectedCompanyAddress, $selectedCompanyAddressLabel);

			$invoice = DB::transaction(function () use (
				$validated,
				$customer,
				$billingCompany,
				$companySnapshot,
				$headerContext,
				$totals,
				$productRows,
				$invoiceDiscount,
				$invoiceDiscountPercent,
				$totalAmount,
				$advancePayment,
				$dueAmount,
				$paymentStatus,
				$financialYear,
				$selectedCompanyAddress,
				$selectedCompanyAddressLabel,
				$buyerLogoPath,
				$roundOff
			) {
				$invoiceNumber = $this->allocateInvoiceNumber($financialYear, $billingCompany);

				$invoice = Invoice::create($this->buildInvoiceAttributes(
					invoiceNumber: $invoiceNumber,
					invoiceDate: $validated['invoice_date'],
					financialYear: $financialYear,
					customer: $customer,
					headerContext: $headerContext,
					validated: $validated,
					totals: $totals,
					invoiceDiscount: $invoiceDiscount,
					invoiceDiscountPercent: $invoiceDiscountPercent,
					totalAmount: $totalAmount,
					advancePayment: $advancePayment,
					dueAmount: $dueAmount,
					paymentStatus: $paymentStatus,
					selectedCompanyAddress: $selectedCompanyAddress,
					selectedCompanyAddressLabel: $selectedCompanyAddressLabel,
					buyerLogoPath: $buyerLogoPath,
					roundOff: $roundOff,
					updating: null,
					billingCompany: $billingCompany,
					companySnapshot: $companySnapshot
				));

				$invoice->productItems()->createMany($productRows);

				if ($advancePayment > 0) {
					$payment = Payment::create([
						'payment_number' => 'TEMP-'.uniqid(),
						'invoice_id' => $invoice->id,
						'payment_date' => $validated['invoice_date'],
						'amount' => $advancePayment,
						'payment_method' => $validated['payment_method'] ?? 'cash',
						'notes' => 'Advance payment',
						'created_by' => Auth::id(),
					]);
					$payment->update(['payment_number' => 'PAY-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT)]);
				}

				$this->applyStockMovementsForRows($invoice, $productRows, $invoiceNumber);

				return $invoice;
			});

			return redirect()->route('billing.show', $invoice->id)
				->with('success', 'Invoice created successfully.');
		} catch (ValidationException $e) {
			throw $e;
		} catch (InvalidArgumentException $e) {
			throw ValidationException::withMessages(['gst' => $e->getMessage()]);
		} catch (RuntimeException $e) {
			throw ValidationException::withMessages(['stock' => $e->getMessage()]);
		} catch (\Throwable $e) {
			Log::error('Failed to create invoice:', [
				'error' => $e->getMessage(),
				'trace' => $e->getTraceAsString(),
			]);

			return back()->withErrors(['error' => 'Failed to create invoice: '.$e->getMessage()]);
		} finally {
			optional($lock)->release();
		}
	}

	public function show(Invoice $billing)
	{
		$billing->load([
			'customer',
			'billingCompany:id,name',
			'serviceItems.service',
			'productItems.stock.item.category',
			'productItems.category',
			'creator',
			'payments.creator',
		]);

		$billing->setAttribute('invoice_discount_percent', (float) ($billing->discount_percentage ?? 0));

		return Inertia::render('Billing/Show', [
			'invoice' => $billing,
		]);
	}

	public function edit(Invoice $billing)
	{
		if ($billing->status === 'cancelled' || $billing->cancelled_at) {
			return redirect()->route('billing.show', $billing->id)
				->withErrors(['error' => 'Cancelled invoices cannot be edited.']);
		}

		if ($billing->isCreditNote()) {
			return redirect()->route('billing.show', $billing->id)
				->withErrors(['error' => 'Credit notes cannot be edited.']);
		}

		$billing->load(['customer', 'serviceItems.service', 'productItems.stock.item.category', 'productItems.category']);

		$customers = Customer::select(
			'id',
			'name',
			'email',
			'mobile_number',
			'address',
			'delivery_address',
			'pincode',
			'location',
			'state',
			'state_code',
			'gst_number',
			'is_gst_registered'
		)->orderBy('name')->get();

		$billingCompanies = $this->activeBillingCompaniesForForms($billing->company_id);
		$selectedCompany = $billingCompanies->firstWhere('id', $billing->company_id)
			?? BillingCompany::find($billing->company_id)
			?? $billingCompanies->first();
		$companyAddressOptions = $this->getCompanyAddressOptions($selectedCompany);
		$existingCategoryIds = $billing->productItems->pluck('category_id')->filter()->unique()->values();

		$categories = Category::with(['items' => function ($query) {
			$query->active()->orderBy('name')->with([
				'gstMaster',
				'units',
				'stocks' => function ($stockQuery) {
					$stockQuery->orderBy('id');
				},
			]);
		}])
			->where(function ($query) use ($existingCategoryIds) {
				$query->where('is_active', true);
				if ($existingCategoryIds->isNotEmpty()) {
					$query->orWhereIn('id', $existingCategoryIds);
				}
			})
			->orderBy('name')
			->get(['id', 'name', 'discount_percentage', 'is_active']);

		$units = Unit::active()->orderBy('name')->get(['id', 'name', 'code', 'allows_decimal']);

		if ($selectedCompany) {
			$this->gstService->useBillingCompany($selectedCompany);
		}

		return Inertia::render('Billing/Edit', [
			'invoice' => $billing,
			'customers' => $customers,
			'categories' => $categories,
			'units' => $units,
			'billingCompanies' => $billingCompanies,
			'defaultCompanyId' => $selectedCompany?->id ?? $billing->company_id,
			'companyAddressOptions' => $companyAddressOptions,
			'companyStateCode' => $this->gstService->companyStateCode(),
		]);
	}

	public function update(Request $request, Invoice $billing)
	{
		if ($billing->status === 'cancelled' || $billing->cancelled_at) {
			throw ValidationException::withMessages(['error' => 'Cancelled invoices cannot be updated.']);
		}

		$this->mergeJsonLineItems($request);

		if (! empty($request->input('service_items'))) {
			throw ValidationException::withMessages([
				'service_items' => 'Service line items cannot be added or changed on sales invoices.',
			]);
		}

		$validated = $this->validateInvoicePayload($request, creating: false);

		$productItems = $validated['product_items'] ?? [];
		if (empty($productItems)) {
			throw ValidationException::withMessages([
				'product_items' => 'Please add at least one product item.',
			]);
		}

		$buyerLogoPath = $billing->buyer_logo;
		if ($request->hasFile('buyer_logo')) {
			$buyerLogoPath = $request->file('buyer_logo')->store('invoice-logos', 'public');
		}

		$billing->load('customer');
		$customer = $billing->customer ?? Customer::findOrFail($billing->customer_id);
		$companyId = (int) ($validated['company_id'] ?? $billing->company_id);
		$billingCompany = $this->resolveBillingCompany($companyId, allowInactiveId: $billing->company_id);
		$this->gstService->useBillingCompany($billingCompany);

		try {
			[$headerContext, $gstLines, $lineMeta] = $this->prepareProductGstLines(
				$productItems,
				$customer,
				$validated,
				$billing
			);

			$roundOff = (float) ($validated['round_off'] ?? $billing->round_off ?? 0);
			$document = $this->calculateGstDocument($gstLines, $headerContext['supply_type'], $roundOff);
			$productRows = $this->mapProductRows($document['lines'], $lineMeta);
			$totals = $document['totals'];

			$invoiceDiscountPercent = (float) ($validated['discount_percentage'] ?? $billing->discount_percentage ?? 0);
			$invoiceDiscount = $invoiceDiscountPercent > 0
				? round($totals['grand_total'] * $invoiceDiscountPercent / 100, 2)
				: (float) ($validated['discount_amount'] ?? $billing->discount ?? 0);

			$totalAmount = max(0, round($totals['grand_total'] - $invoiceDiscount, 2));

			$effectiveInvoiceDate = $validated['invoice_date']
				?? optional($billing->invoice_date)->format('Y-m-d')
				?? now()->toDateString();

			$financialYear = FinancialYear::fromDate($effectiveInvoiceDate);
			[$selectedCompanyAddress, $selectedCompanyAddressLabel] = $this->resolveCompanyAddress($validated, $billing, $billingCompany);
			$companySnapshot = $billingCompany->toInvoiceSnapshot($selectedCompanyAddress, $selectedCompanyAddressLabel);

			DB::transaction(function () use (
				$billing,
				$validated,
				$customer,
				$billingCompany,
				$companySnapshot,
				$headerContext,
				$totals,
				$productRows,
				$invoiceDiscount,
				$invoiceDiscountPercent,
				$totalAmount,
				$effectiveInvoiceDate,
				$financialYear,
				$selectedCompanyAddress,
				$selectedCompanyAddressLabel,
				$buyerLogoPath,
				$roundOff
			) {
				$this->inventoryService->reverseReferenceMovements('invoice', (int) $billing->id, 'invoice update');

				$amountPaid = (float) $billing->amount_paid;
				$dueAmount = max(0, round($totalAmount - $amountPaid, 2));

				$billing->update($this->buildInvoiceAttributes(
					invoiceNumber: $billing->invoice_number,
					invoiceDate: $effectiveInvoiceDate,
					financialYear: $financialYear,
					customer: $customer,
					headerContext: $headerContext,
					validated: $validated,
					totals: $totals,
					invoiceDiscount: $invoiceDiscount,
					invoiceDiscountPercent: $invoiceDiscountPercent,
					totalAmount: $totalAmount,
					advancePayment: $amountPaid,
					dueAmount: $dueAmount,
					paymentStatus: $billing->payment_status,
					selectedCompanyAddress: $selectedCompanyAddress,
					selectedCompanyAddressLabel: $selectedCompanyAddressLabel,
					buyerLogoPath: $buyerLogoPath,
					roundOff: $roundOff,
					updating: $billing,
					billingCompany: $billingCompany,
					companySnapshot: $companySnapshot
				));

				$billing->productItems()->delete();
				$billing->productItems()->createMany($productRows);

				$billing->updatePaymentStatus();

				$this->applyStockMovementsForRows($billing, $productRows, $billing->invoice_number);
			});

			return redirect()->route('billing.show', $billing->id)
				->with('success', 'Invoice updated successfully.');
		} catch (ValidationException $e) {
			throw $e;
		} catch (InvalidArgumentException $e) {
			throw ValidationException::withMessages(['gst' => $e->getMessage()]);
		} catch (RuntimeException $e) {
			throw ValidationException::withMessages(['stock' => $e->getMessage()]);
		} catch (\Throwable $e) {
			Log::error('Failed to update invoice:', [
				'error' => $e->getMessage(),
				'trace' => $e->getTraceAsString(),
			]);

			return back()->withErrors(['error' => 'Failed to update invoice: '.$e->getMessage()]);
		}
	}

	public function cancel(Invoice $billing)
	{
		if ($billing->status === 'cancelled' || $billing->cancelled_at) {
			return back()->withErrors(['error' => 'Invoice is already cancelled.']);
		}

		try {
			DB::transaction(function () use ($billing) {
				$billing->refresh();
				if ($billing->status === 'cancelled' || $billing->cancelled_at) {
					return;
				}

				$this->inventoryService->reverseReferenceMovements('invoice', (int) $billing->id, 'invoice cancelled');

				$billing->update([
					'status' => 'cancelled',
					'cancelled_at' => now(),
					'updated_by' => Auth::id(),
				]);
			});

			return redirect()->route('billing.show', $billing->id)
				->with('success', 'Invoice cancelled and stock reversed.');
		} catch (\Throwable $e) {
			Log::error('Failed to cancel invoice:', [
				'invoice_id' => $billing->id,
				'error' => $e->getMessage(),
			]);

			return back()->withErrors(['error' => 'Failed to cancel invoice: '.$e->getMessage()]);
		}
	}

	public function createReturn(Invoice $billing)
	{
		if ($billing->isCreditNote()) {
			return redirect()->route('billing.show', $billing->id)
				->withErrors(['error' => 'Cannot return against a credit note.']);
		}

		if ($billing->status === 'cancelled' || $billing->cancelled_at) {
			return redirect()->route('billing.show', $billing->id)
				->withErrors(['error' => 'Cancelled invoices cannot be returned.']);
		}

		$billing->load(['customer', 'productItems.stock', 'productItems.item']);

		$lines = $billing->productItems->map(function (InvoiceProductItem $line) {
			$alreadyReturned = $this->returnedQuantityForLine($line->id);
			$originalQty = (float) $line->quantity;
			$returnable = max(0, round($originalQty - $alreadyReturned, 3));

			return [
				'id' => $line->id,
				'product_name' => $line->product_name,
				'unit_name' => $line->unit_name,
				'quantity' => $originalQty,
				'quantity_returned_prior' => $alreadyReturned,
				'quantity_returnable' => $returnable,
				'unit_price' => (float) $line->unit_price,
				'total' => (float) $line->total,
			];
		})->values();

		return Inertia::render('Billing/Return', [
			'invoice' => $billing,
			'lines' => $lines,
		]);
	}

	public function storeReturn(Request $request, Invoice $billing)
	{
		if ($billing->isCreditNote() || $billing->status === 'cancelled' || $billing->cancelled_at) {
			throw ValidationException::withMessages(['error' => 'Invalid invoice for sales return.']);
		}

		$validated = $request->validate([
			'credit_note_date' => 'required|date',
			'notes' => 'nullable|string|max:1000',
			'return_items' => 'required|array|min:1',
			'return_items.*.invoice_product_item_id' => 'required|exists:invoice_product_items,id',
			'return_items.*.quantity_returned' => 'required|numeric|min:0.01',
		]);

		$billing->load(['customer', 'billingCompany', 'productItems.stock.item']);
		$linesById = $billing->productItems->keyBy('id');
		$productRows = [];
		$creditLinks = [];
		$grossLines = [];
		$lineMeta = [];

		foreach ($validated['return_items'] as $index => $row) {
			$lineId = (int) $row['invoice_product_item_id'];
			$line = $linesById->get($lineId);
			if (! $line || (int) $line->invoice_id !== (int) $billing->id) {
				throw ValidationException::withMessages([
					"return_items.{$index}.invoice_product_item_id" => 'Line does not belong to this invoice.',
				]);
			}

			$qtyReturned = (float) $row['quantity_returned'];
			$prior = $this->returnedQuantityForLine($lineId);
			$max = max(0, (float) $line->quantity - $prior);
			if ($qtyReturned - $max > 0.0001) {
				throw ValidationException::withMessages([
					"return_items.{$index}.quantity_returned" => "Return quantity exceeds available (max {$max}).",
				]);
			}

			$ratio = (float) $line->quantity > 0 ? $qtyReturned / (float) $line->quantity : 0;
			$scale = fn (float $v) => round($v * $ratio, 2);

			$grossLines[] = [
				'quantity' => $qtyReturned,
				'unit_rate' => (float) $line->unit_price,
				'discount_amount' => $scale((float) $line->discount_amount),
				'discount_percentage' => (float) $line->discount_percentage,
				'gst_classification' => $line->gst_classification,
				'gst_master_id' => $line->gst_master_id,
				'gst_percentage' => $line->gst_rate,
				'cgst_percentage' => $line->cgst_rate,
				'sgst_percentage' => $line->sgst_rate,
				'igst_percentage' => $line->igst_rate,
				'gst_rate_snapshot' => true,
			];

			$lineMeta[] = [
				'source_line' => $line,
				'qty_returned' => $qtyReturned,
			];
		}

		$customer = $billing->customer;
		$headerContext = [
			'supply_type' => $billing->supply_type,
			'customer_gstin' => $billing->customer_gstin,
			'billing_address' => $billing->billing_address,
			'shipping_address' => $billing->shipping_address,
			'customer_state' => $billing->customer_state,
			'customer_state_code' => $billing->customer_state_code,
			'place_of_supply' => $billing->place_of_supply,
			'place_of_supply_code' => $billing->place_of_supply_code,
		];

		$document = $this->calculateGstDocument($grossLines, $billing->supply_type, 0);
		$totals = $document['totals'];
		$totalAmount = max(0, round((float) $totals['grand_total'], 2));

		try {
			$creditNote = DB::transaction(function () use (
				$billing,
				$customer,
				$validated,
				$headerContext,
				$document,
				$totals,
				$totalAmount,
				$lineMeta
			) {
				$financialYear = FinancialYear::fromDate($validated['credit_note_date']);
				$billingCompany = $billing->billingCompany
					?? BillingCompany::find($billing->company_id)
					?? BillingCompany::defaultCompany();
				if (! $billingCompany) {
					throw ValidationException::withMessages(['error' => 'Billing company is required for credit notes.']);
				}
				$creditNumber = $this->allocateCreditNoteNumber($financialYear, $billingCompany);
				$companySnapshot = is_array($billing->billing_company_snapshot) && $billing->billing_company_snapshot !== []
					? $billing->billing_company_snapshot
					: $billingCompany->toInvoiceSnapshot(
						$billing->selected_company_address,
						$billing->selected_company_address_label
					);

				$creditNote = Invoice::create($this->buildInvoiceAttributes(
					invoiceNumber: $creditNumber,
					invoiceDate: $validated['credit_note_date'],
					financialYear: $financialYear,
					customer: $customer,
					headerContext: $headerContext,
					validated: [
						'payment_terms' => $billing->payment_terms,
						'payment_mode' => $billing->payment_mode,
						'reference_number' => $billing->invoice_number,
						'delivery_details' => null,
						'notes' => $validated['notes'] ?? null,
						'is_gst_document' => $billing->is_gst_document,
					],
					totals: $totals,
					invoiceDiscount: 0,
					invoiceDiscountPercent: 0,
					totalAmount: $totalAmount,
					advancePayment: 0,
					dueAmount: 0,
					paymentStatus: 'paid',
					selectedCompanyAddress: $billing->selected_company_address ?? '',
					selectedCompanyAddressLabel: $billing->selected_company_address_label ?? 'Address 1',
					buyerLogoPath: $billing->buyer_logo,
					roundOff: 0,
					updating: null,
					billingCompany: $billingCompany,
					companySnapshot: $companySnapshot
				) + [
					'document_type' => 'credit_note',
					'original_invoice_id' => $billing->id,
					'return_of_invoice_id' => $billing->id,
				]);

				foreach ($document['lines'] as $calc) {
					$meta = $lineMeta[(int) ($calc['index'] ?? 0)] ?? null;
					if (! $meta) {
						continue;
					}
					/** @var InvoiceProductItem $source */
					$source = $meta['source_line'];

					$productRow = [
						'stock_id' => $source->stock_id,
						'item_id' => $source->item_id,
						'unit_id' => $source->unit_id,
						'product_name' => $source->product_name,
						'unit_name' => $source->unit_name,
						'hsn_code' => $source->hsn_code,
						'category_id' => $source->category_id,
						'gst_master_id' => $source->gst_master_id,
						'quantity' => $calc['quantity'],
						'unit_price' => $calc['unit_rate'],
						'discount_percentage' => $source->discount_percentage,
						'discount_amount' => $calc['discount_amount'],
						'gross_amount' => $calc['gross_amount'],
						'taxable_amount' => $calc['taxable_amount'],
						'gst_classification' => $calc['gst_classification'],
						'gst_rate' => $calc['gst_rate'],
						'cgst_rate' => $calc['cgst_rate'],
						'sgst_rate' => $calc['sgst_rate'],
						'igst_rate' => $calc['igst_rate'],
						'cgst_amount' => $calc['cgst_amount'],
						'sgst_amount' => $calc['sgst_amount'],
						'igst_amount' => $calc['igst_amount'],
						'total_gst' => $calc['total_gst'],
						'total' => $calc['line_total'],
					];

					$creditNote->productItems()->create($productRow);
					CreditNoteItem::create([
						'invoice_id' => $creditNote->id,
						'invoice_product_item_id' => $source->id,
						'quantity_returned' => $meta['qty_returned'],
					]);

					$stock = Stock::with('item')->find($source->stock_id);
					$unit = Unit::find($source->unit_id);
					if ($stock?->item && $unit) {
						$this->inventoryService->applyMovement(
							$stock->item,
							$unit,
							(float) $meta['qty_returned'],
							'sales_return',
							'invoice',
							(int) $creditNote->id,
							'Credit note '.$creditNumber.' sales return'
						);
					}
				}

				$billing->total = max(0, round((float) $billing->total - $totalAmount, 2));
				$billing->due_amount = max(0, round((float) $billing->total - (float) $billing->amount_paid, 2));
				$billing->updatePaymentStatus();

				return $creditNote;
			});

			return redirect()->route('billing.show', $creditNote->id)
				->with('success', 'Credit note created successfully.');
		} catch (ValidationException $e) {
			throw $e;
		} catch (\Throwable $e) {
			Log::error('Failed to store sales return', ['error' => $e->getMessage()]);

			return back()->withErrors(['error' => 'Failed to create credit note: '.$e->getMessage()]);
		}
	}

	public function downloadCreditNote(Invoice $billing)
	{
		if (! $billing->isCreditNote()) {
			return redirect()->route('billing.download', $billing->id);
		}

		return $this->download($billing);
	}

	public function download(Invoice $billing)
	{
		$copyType = request()->string('copy')->lower()->toString();
		$copyType = $copyType === 'duplicate' ? 'duplicate' : 'customer';

		$billing->load(['customer', 'productItems', 'creator', 'billingCompany']);

		$company = $billing->resolvedBillingCompanySettings();
		$companyAddress = trim((string) ($billing->selected_company_address ?: $company['company_address'] ?? ''));

		$lineItems = ($billing->productItems ?? collect())->map(function (InvoiceProductItem $item) {
			$unitLabel = trim((string) ($item->unit_name ?? ''));
			if ($unitLabel !== '' && ! str_ends_with($unitLabel, '.')) {
				$unitLabel .= '.';
			}

			return [
				'name' => $item->product_name ?: 'Product',
				'hsn_code' => $item->hsn_code ?? '',
				'quantity' => (float) $item->quantity,
				'unit_price' => (float) $item->unit_price,
				'unit' => $unitLabel,
				'discount_percentage' => (float) ($item->discount_percentage ?? 0),
				'taxable_amount' => (float) ($item->taxable_amount ?? 0),
				'total' => (float) ($item->total ?? 0),
			];
		})->values()->all();

		$gstAmount = (float) ($billing->total_gst ?? 0);
		$cgst = (float) ($billing->cgst_amount ?? 0);
		$sgst = (float) ($billing->sgst_amount ?? 0);
		$igst = (float) ($billing->igst_amount ?? 0);
		$taxableTotal = (float) ($billing->taxable_amount ?? 0);
		$invoiceDiscount = (float) ($billing->discount ?? 0);
		$roundOff = (float) ($billing->round_off ?? 0);
		$grandTotal = (float) ($billing->total ?? 0);
		$totalQuantity = collect($lineItems)->sum('quantity');

		$supplyIntra = ($billing->supply_type ?? 'intra') === 'intra';
		$showCgstSgst = $supplyIntra && ($cgst > 0 || $sgst > 0);
		$showIgst = ! $supplyIntra && $igst > 0;

		$amountInWords = IndianCurrency::toWords($grandTotal);
		$taxAmountInWords = $gstAmount > 0 ? IndianCurrency::toWords($gstAmount) : '';

		$pdf = Pdf::loadView('billing.invoice-pdf', array_merge($company, [
			'invoice' => $billing,
			'document_title' => $this->resolveDocumentTitle($billing),
			'copy_type' => $copyType,
			'is_cancelled' => $billing->status === 'cancelled' || $billing->cancelled_at,
			'lineItems' => $lineItems,
			'gst_amount' => $gstAmount,
			'cgst' => $cgst,
			'sgst' => $sgst,
			'igst' => $igst,
			'taxable_total' => $taxableTotal,
			'invoice_discount' => $invoiceDiscount,
			'round_off' => $roundOff,
			'grand_total' => $grandTotal,
			'total_quantity' => $totalQuantity,
			'show_cgst_sgst' => $showCgstSgst,
			'show_igst' => $showIgst,
			'amount_in_words' => $amountInWords,
			'tax_amount_in_words' => $taxAmountInWords,
			'hsn_summary' => $this->buildHsnSummary($billing),
			'company_address' => $companyAddress,
			'payment_mode' => $billing->payment_mode ?: ($company['payment_mode'] ?? Setting::getValue('payment_mode', '')),
			'payment_terms' => $billing->payment_terms ?? ($company['payment_terms'] ?? ''),
			'reference_number' => $billing->reference_number ?? '',
		]));

		$prefix = $billing->isCreditNote() ? 'credit-note' : 'invoice';
		$safeNumber = preg_replace('/[^\w\-]+/', '-', str_replace(['/', '\\'], '-', $billing->invoice_number));
		$filename = $prefix.'-'.$safeNumber.'-'.$copyType.'.pdf';

		return $pdf->download($filename);
	}

	public function addPayment(Request $request, Invoice $billing)
	{
		if ($billing->status === 'cancelled' || $billing->cancelled_at) {
			throw ValidationException::withMessages(['error' => 'Cannot record payments on a cancelled invoice.']);
		}

		$validated = $request->validate([
			'amount' => 'required|numeric|min:0.01',
			'payment_date' => 'required|date',
			'payment_method' => 'required|string|in:cash,card,upi,bank_transfer,cheque,other',
			'transaction_reference' => 'nullable|string|max:255',
			'notes' => 'nullable|string|max:1000',
		]);

		if ($validated['amount'] > $billing->due_amount) {
			return back()->withErrors(['amount' => 'Payment amount cannot exceed due amount of ₹'.number_format($billing->due_amount, 2)]);
		}

		DB::beginTransaction();

		try {
			$lastPayment = Payment::latest('id')->first();
			$paymentNumber = 'PAY-'.str_pad((string) (($lastPayment ? $lastPayment->id + 1 : 1)), 6, '0', STR_PAD_LEFT);

			Payment::create([
				'payment_number' => $paymentNumber,
				'invoice_id' => $billing->id,
				'payment_date' => $validated['payment_date'],
				'amount' => $validated['amount'],
				'payment_method' => $validated['payment_method'],
				'transaction_reference' => $validated['transaction_reference'] ?? null,
				'notes' => $validated['notes'] ?? null,
				'created_by' => Auth::id(),
			]);

			$billing->amount_paid += $validated['amount'];
			$billing->updatePaymentStatus();

			DB::commit();

			return back()->with('success', 'Payment of ₹'.number_format($validated['amount'], 2).' added successfully.');
		} catch (\Exception $e) {
			DB::rollBack();
			Log::error('Failed to add payment:', [
				'error' => $e->getMessage(),
				'trace' => $e->getTraceAsString(),
			]);

			return back()->withErrors(['error' => 'Failed to add payment. Please try again.']);
		}
	}

	public function downloadPaymentReceipt(Payment $payment)
	{
		$payment->load(['invoice.customer', 'creator']);

		$pdf = Pdf::loadView('billing.payment-receipt-pdf', [
			'payment' => $payment,
			'invoice' => $payment->invoice,
		]);

		$filename = 'receipt-'.$payment->payment_number.'.pdf';

		return $pdf->download($filename);
	}

	protected function validateInvoicePayload(Request $request, bool $creating): array
	{
		$rules = [
			'company_id' => ($creating ? 'required' : 'nullable').'|exists:billing_companies,id',
			'invoice_date' => ($creating ? 'required' : 'nullable').'|date',
			'selected_company_address' => 'nullable|string|max:1000',
			'selected_company_address_label' => 'nullable|string|max:100',
			'billing_address' => 'nullable|string|max:2000',
			'shipping_address' => 'nullable|string|max:2000',
			'place_of_supply' => 'nullable|string|max:100',
			'place_of_supply_code' => 'nullable|string|max:4',
			'payment_terms' => 'nullable|string|max:100',
			'payment_mode' => 'nullable|string|max:50',
			'reference_number' => 'nullable|string|max:100',
			'delivery_details' => 'nullable|string|max:2000',
			'round_off' => 'nullable|numeric',
			'discount_percentage' => 'nullable|numeric|min:0|max:100',
			'discount_amount' => 'nullable|numeric|min:0',
			'advance_payment' => 'nullable|numeric|min:0',
			'payment_method' => 'nullable|string|in:cash,card,upi,bank_transfer,cheque,other',
			'buyer_logo' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:5120',
			'notes' => 'nullable|string|max:1000',
			'is_gst_document' => 'nullable|boolean',
			'product_items' => 'required|array|min:1',
			'product_items.*.stock_id' => 'required|exists:stocks,id',
			'product_items.*.category_id' => 'required|exists:categories,id',
			'product_items.*.quantity' => 'required|numeric|min:0.01',
			'product_items.*.unit_price' => 'required|numeric|min:0',
			'product_items.*.hsn_code' => 'nullable|string|max:32',
			'product_items.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
			'product_items.*.discount_amount' => 'nullable|numeric|min:0',
		];

		if ($creating) {
			$rules['customer_id'] = 'required|exists:customers,id';
		}

		return $request->validate($rules);
	}

	protected function mergeJsonLineItems(Request $request): void
	{
		$requestData = $request->all();
		if (isset($requestData['service_items']) && is_string($requestData['service_items'])) {
			$requestData['service_items'] = json_decode($requestData['service_items'], true) ?? [];
		}
		if (isset($requestData['product_items']) && is_string($requestData['product_items'])) {
			$requestData['product_items'] = json_decode($requestData['product_items'], true) ?? [];
		}
		$request->merge($requestData);
	}

	protected function prepareProductGstLines(array $productItems, Customer $customer, array $validated, ?Invoice $existing = null): array
	{
		$partyStateName = $customer->state;
		$partyStateCode = $this->gstService->normalizeStateCode($customer->state_code, $partyStateName);

		$pos = $this->gstService->resolvePlaceOfSupply(
			$partyStateCode !== '' ? $partyStateCode : $customer->state_code,
			$partyStateName,
			$validated['place_of_supply_code'] ?? $existing?->place_of_supply_code,
			$validated['place_of_supply'] ?? $existing?->place_of_supply
		);

		$billingAddress = trim((string) ($validated['billing_address'] ?? $customer->address ?? ''));
		$shippingAddress = trim((string) ($validated['shipping_address'] ?? $customer->delivery_address ?? $customer->address ?? ''));

		$customerStateCode = trim((string) ($partyStateCode ?? ''));
		if ($customerStateCode === '') {
			$customerStateCode = $pos['place_of_supply_code'];
		}

		$headerContext = array_merge($pos, [
			'customer_gstin' => $customer->gst_number,
			'billing_address' => $billingAddress,
			'shipping_address' => $shippingAddress,
			'customer_state' => $partyStateName ?: $pos['place_of_supply'],
			'customer_state_code' => $customerStateCode,
		]);

		$categoryIds = collect($productItems)->pluck('category_id')->unique()->filter()->values();
		$categories = Category::whereIn('id', $categoryIds)->get()->keyBy('id');
		$stocks = Stock::with(['item.gstMaster', 'item.units', 'item.category'])
			->whereIn('id', collect($productItems)->pluck('stock_id')->filter()->unique()->values())
			->get()
			->keyBy('id');

		$units = Unit::query()
			->whereIn('id', $stocks->pluck('unit_id')->filter()->unique())
			->get()
			->keyBy('id');

		$gstLines = [];
		$lineMeta = [];

		foreach ($productItems as $item) {
			$stock = $stocks->get((int) $item['stock_id']);
			$submittedCategoryId = (int) ($item['category_id'] ?? 0);
			$itemModel = $stock?->item;
			$resolvedCategoryId = (int) ($itemModel->category_id ?? 0);

			if (! $stock || ! $itemModel || $submittedCategoryId !== $resolvedCategoryId) {
				throw ValidationException::withMessages([
					'product_items' => 'Selected product does not belong to the chosen category.',
				]);
			}

			$unit = $units->get((int) $stock->unit_id);
			if (! $unit && $stock->unit_id) {
				$unit = Unit::find($stock->unit_id);
			}
			if (! $unit) {
				throw ValidationException::withMessages([
					'product_items' => "Stock for {$itemModel->name} has no unit configured.",
				]);
			}

			$quantity = (float) $item['quantity'];
			$this->inventoryService->assertQuantityAllowed($unit, $quantity);
			$this->inventoryService->assertItemUnitAllowed($itemModel, $unit);

			$unitPrice = (float) $item['unit_price'];
			$grossAmount = $quantity * $unitPrice;
			$discountPercent = (float) ($item['discount_percentage'] ?? 0);
			$discountAmount = (float) ($item['discount_amount'] ?? 0);
			$category = $categories->get($resolvedCategoryId);
			$defaultCategoryDiscount = (float) ($category->discount_percentage ?? 0);
			$appliedDiscountPercent = $discountPercent > 0 ? $discountPercent : $defaultCategoryDiscount;
			if ($discountAmount <= 0 && $appliedDiscountPercent > 0) {
				$discountAmount = round($grossAmount * $appliedDiscountPercent / 100, 2);
			}

			$master = $itemModel->gstMaster;
			$gstLines[] = [
				'quantity' => $quantity,
				'unit_rate' => $unitPrice,
				'discount_amount' => $discountAmount,
				'discount_percentage' => $appliedDiscountPercent,
				'gst_classification' => $itemModel->gst_classification,
				'gst_master_id' => $itemModel->gst_master_id,
				'gst_percentage' => $itemModel->gst_percentage ?? $master?->gst_percentage,
				'cgst_percentage' => $master?->cgst_percentage,
				'sgst_percentage' => $master?->sgst_percentage,
				'igst_percentage' => $master?->igst_percentage,
			];

			$lineMeta[] = [
				'stock_id' => $stock->id,
				'item_id' => $itemModel->id,
				'unit_id' => $unit->id,
				'product_name' => $itemModel->name,
				'unit_name' => $unit->name,
				'hsn_code' => trim((string) ($item['hsn_code'] ?? $itemModel->hsn_code ?? '')),
				'category_id' => $resolvedCategoryId ?: null,
				'gst_master_id' => $itemModel->gst_master_id,
				'discount_percentage' => $appliedDiscountPercent,
				'discount_amount' => $discountAmount,
				'line_quantity' => $quantity,
				'stock' => $stock,
				'item' => $itemModel,
				'unit' => $unit,
			];
		}

		$this->assertAggregatedStockAvailable($lineMeta, $existing);

		return [$headerContext, $gstLines, $lineMeta];
	}

	protected function assertAggregatedStockAvailable(array $lineMeta, ?Invoice $existing = null): void
	{
		$newRequired = [];
		foreach ($lineMeta as $meta) {
			$stockId = (int) $meta['stock_id'];
			$newRequired[$stockId] = ($newRequired[$stockId] ?? 0) + (float) ($meta['line_quantity'] ?? 0);
		}

		$oldRequired = [];
		if ($existing) {
			$existing->loadMissing('productItems');
			foreach ($existing->productItems as $row) {
				$stockId = (int) $row->stock_id;
				$oldRequired[$stockId] = ($oldRequired[$stockId] ?? 0) + (float) $row->quantity;
			}
		}

		$stockIds = array_unique(array_merge(array_keys($newRequired), array_keys($oldRequired)));
		$stocks = Stock::whereIn('id', $stockIds)->get()->keyBy('id');
		$insufficient = [];

		foreach ($stockIds as $stockId) {
			$delta = ($newRequired[$stockId] ?? 0) - ($oldRequired[$stockId] ?? 0);
			if ($delta <= 0) {
				continue;
			}
			$stock = $stocks->get($stockId);
			if (! $stock || (float) $stock->quantity_on_hand < $delta) {
				$insufficient[] = $stock ? $stock->item_name : "Stock #{$stockId}";
			}
		}

		if (! empty($insufficient)) {
			throw ValidationException::withMessages([
				'stock' => 'Insufficient stock for: '.implode(', ', $insufficient),
			]);
		}
	}

	protected function calculateGstDocument(array $gstLines, string $supplyType, float $roundOff): array
	{
		try {
			return $this->gstService->calculateDocument($gstLines, $supplyType, $roundOff);
		} catch (InvalidArgumentException $e) {
			throw ValidationException::withMessages(['gst' => $e->getMessage()]);
		}
	}

	protected function mapProductRows(array $calculatedLines, array $lineMeta): array
	{
		$rows = [];
		foreach ($calculatedLines as $calc) {
			$index = (int) ($calc['index'] ?? 0);
			$meta = $lineMeta[$index] ?? null;
			if (! $meta) {
				continue;
			}

			$rows[] = [
				'stock_id' => $meta['stock_id'],
				'item_id' => $meta['item_id'],
				'unit_id' => $meta['unit_id'],
				'product_name' => $meta['product_name'],
				'unit_name' => $meta['unit_name'],
				'hsn_code' => $meta['hsn_code'],
				'category_id' => $meta['category_id'],
				'gst_master_id' => $meta['gst_master_id'],
				'quantity' => $calc['quantity'],
				'unit_price' => $calc['unit_rate'],
				'discount_percentage' => $meta['discount_percentage'],
				'discount_amount' => $calc['discount_amount'],
				'gross_amount' => $calc['gross_amount'],
				'taxable_amount' => $calc['taxable_amount'],
				'gst_classification' => $calc['gst_classification'],
				'gst_rate' => $calc['gst_rate'],
				'cgst_rate' => $calc['cgst_rate'],
				'sgst_rate' => $calc['sgst_rate'],
				'igst_rate' => $calc['igst_rate'],
				'cgst_amount' => $calc['cgst_amount'],
				'sgst_amount' => $calc['sgst_amount'],
				'igst_amount' => $calc['igst_amount'],
				'total_gst' => $calc['total_gst'],
				'total' => $calc['line_total'],
			];
		}

		return $rows;
	}

	protected function buildInvoiceAttributes(
		string $invoiceNumber,
		string $invoiceDate,
		string $financialYear,
		Customer $customer,
		array $headerContext,
		array $validated,
		array $totals,
		float $invoiceDiscount,
		float $invoiceDiscountPercent,
		float $totalAmount,
		float $advancePayment,
		float $dueAmount,
		string $paymentStatus,
		string $selectedCompanyAddress,
		string $selectedCompanyAddressLabel,
		?string $buyerLogoPath,
		float $roundOff,
		?Invoice $updating,
		?BillingCompany $billingCompany = null,
		?array $companySnapshot = null
	): array {
		$preTax = round((float) $totals['taxable_amount'] + (float) $totals['exempted_amount'], 2);
		$supplyType = $headerContext['supply_type'];

		$cgstPct = 0.0;
		$sgstPct = 0.0;
		$igstPct = 0.0;
		if ($supplyType === 'intra' && (float) $totals['taxable_amount'] > 0) {
			$cgstPct = round(((float) $totals['cgst_amount'] / (float) $totals['taxable_amount']) * 100, 3);
			$sgstPct = round(((float) $totals['sgst_amount'] / (float) $totals['taxable_amount']) * 100, 3);
		} elseif ($supplyType === 'inter' && (float) $totals['taxable_amount'] > 0) {
			$igstPct = round(((float) $totals['igst_amount'] / (float) $totals['taxable_amount']) * 100, 3);
		}

		$data = [
			'invoice_number' => $invoiceNumber,
			'invoice_date' => $invoiceDate,
			'financial_year' => $financialYear,
			'customer_id' => $customer->id,
			'customer_gstin' => $headerContext['customer_gstin'] ?? $customer->gst_number,
			'billing_address' => $headerContext['billing_address'],
			'shipping_address' => $headerContext['shipping_address'],
			'customer_state' => $headerContext['customer_state'],
			'customer_state_code' => $headerContext['customer_state_code'],
			'place_of_supply' => $headerContext['place_of_supply'],
			'place_of_supply_code' => $headerContext['place_of_supply_code'],
			'supply_type' => $supplyType,
			'payment_terms' => $validated['payment_terms'] ?? null,
			'payment_mode' => $validated['payment_mode'] ?? null,
			'reference_number' => $validated['reference_number'] ?? null,
			'delivery_details' => $validated['delivery_details'] ?? null,
			'selected_company_address' => $selectedCompanyAddress,
			'selected_company_address_label' => $selectedCompanyAddressLabel,
			'subtotal' => $preTax,
			'gross_subtotal' => $totals['gross_subtotal'],
			'taxable_amount' => $totals['taxable_amount'],
			'exempted_amount' => $totals['exempted_amount'],
			'gst_percentage' => $supplyType === 'inter' ? $igstPct : ($cgstPct + $sgstPct),
			'cgst_percentage' => $cgstPct,
			'sgst_percentage' => $sgstPct,
			'igst_percentage' => $igstPct,
			'cgst_amount' => $totals['cgst_amount'],
			'sgst_amount' => $totals['sgst_amount'],
			'igst_amount' => $totals['igst_amount'],
			'total_gst' => $totals['total_gst'],
			'round_off' => $roundOff,
			'discount' => $invoiceDiscount,
			'discount_percentage' => $invoiceDiscountPercent,
			'total' => $totalAmount,
			'amount_paid' => $advancePayment,
			'due_amount' => $dueAmount,
			'payment_status' => $paymentStatus,
			'status' => 'confirmed',
			'is_gst_document' => array_key_exists('is_gst_document', $validated)
				? (bool) $validated['is_gst_document']
				: true,
			'buyer_logo' => $buyerLogoPath,
			'notes' => $validated['notes'] ?? null,
		];

		if ($billingCompany) {
			$data['company_id'] = $billingCompany->id;
		}
		if ($companySnapshot !== null) {
			$data['billing_company_snapshot'] = $companySnapshot;
		}

		if ($updating) {
			$data['updated_by'] = Auth::id();
		} else {
			$data['created_by'] = Auth::id();
		}

		return $data;
	}

	protected function applyStockMovementsForRows(Invoice $invoice, array $productRows, string $invoiceNumber): void
	{
		foreach ($productRows as $row) {
			$stock = Stock::with('item')->find($row['stock_id']);
			if (! $stock || ! $stock->item) {
				continue;
			}

			$unit = Unit::find($row['unit_id']);
			if (! $unit) {
				throw ValidationException::withMessages([
					'stock' => 'Unit missing for stock movement.',
				]);
			}

			$this->inventoryService->applyMovement(
				$stock->item,
				$unit,
				-1 * (float) $row['quantity'],
				'sale',
				'invoice',
				(int) $invoice->id,
				'Invoice '.$invoiceNumber.' product sale'
			);
		}
	}

	protected function allocateInvoiceNumber(string $financialYear, BillingCompany $company): string
	{
		$format = $company->invoice_number_format ?: Setting::getValue('invoice_number_format', '{n}/{fy}');
		$sequenceStart = (int) ($company->invoice_sequence_start ?: Setting::getValue('invoice_sequence_start', '1'));

		$numbers = Invoice::query()
			->where('company_id', $company->id)
			->where('financial_year', $financialYear)
			->where(function ($q) {
				$q->whereNull('document_type')
					->orWhereIn('document_type', ['tax_invoice', 'bill_of_supply']);
			})
			->lockForUpdate()
			->pluck('invoice_number');

		$maxSequence = 0;
		foreach ($numbers as $invoiceNumber) {
			$parsed = InvoiceNumberFormatter::parseInvoiceSequence($invoiceNumber, $financialYear, $format);
			if ($parsed !== null && $parsed > $maxSequence) {
				$maxSequence = $parsed;
			}
		}

		$next = $maxSequence > 0 ? $maxSequence + 1 : $sequenceStart;

		return InvoiceNumberFormatter::formatInvoiceNumber($next, $financialYear, $format);
	}

	protected function submissionFingerprint(array $validated, array $productItems): string
	{
		$normalizedItems = collect($productItems)->map(function ($row) {
			return [
				'stock_id' => (int) ($row['stock_id'] ?? 0),
				'category_id' => (int) ($row['category_id'] ?? 0),
				'quantity' => round((float) ($row['quantity'] ?? 0), 3),
				'unit_price' => round((float) ($row['unit_price'] ?? 0), 2),
			];
		})->values()->all();

		return hash('sha256', json_encode([
			'user' => Auth::id(),
			'customer_id' => $validated['customer_id'] ?? null,
			'invoice_date' => $validated['invoice_date'] ?? null,
			'items' => $normalizedItems,
		]));
	}

	protected function resolvePaymentStatus(float $advancePayment, float $totalAmount): string
	{
		if ($advancePayment >= $totalAmount) {
			return 'paid';
		}
		if ($advancePayment > 0) {
			return 'partial';
		}

		return 'unpaid';
	}

	protected function storeBuyerLogo(Request $request): ?string
	{
		if ($request->hasFile('buyer_logo')) {
			return $request->file('buyer_logo')->store('invoice-logos', 'public');
		}

		return null;
	}

	protected function resolveCompanyAddress(array $validated, ?Invoice $billing = null, ?BillingCompany $company = null): array
	{
		$selectedCompanyAddress = trim((string) ($validated['selected_company_address'] ?? ''));
		$selectedCompanyAddressLabel = trim((string) ($validated['selected_company_address_label'] ?? ''));
		if ($selectedCompanyAddress === '') {
			$fallbackAddresses = $company
				? collect($company->address_options)->pluck('value')->all()
				: Setting::getCompanyAddresses();
			$fallback = $fallbackAddresses[0] ?? ($company?->composedAddress() ?: Setting::getValue('company_address', ''));
			$selectedCompanyAddress = trim((string) ($billing->selected_company_address ?? $fallback));
		}
		if ($selectedCompanyAddressLabel === '') {
			$selectedCompanyAddressLabel = trim((string) ($billing->selected_company_address_label ?? 'Address 1'));
		}

		return [$selectedCompanyAddress, $selectedCompanyAddressLabel];
	}

	protected function hasPersistedGstTotals(Invoice $billing): bool
	{
		return (float) ($billing->total_gst ?? 0) > 0
			|| (float) ($billing->cgst_amount ?? 0) > 0
			|| (float) ($billing->sgst_amount ?? 0) > 0
			|| (float) ($billing->igst_amount ?? 0) > 0;
	}

	private function getCompanyAddressOptions(?BillingCompany $company = null): array
	{
		if ($company) {
			$addresses = collect($company->address_options)->pluck('value')->all();
			if ($addresses === []) {
				$composed = $company->composedAddress();
				$addresses = $composed !== '' ? [$composed] : [];
			}
		} else {
			$addresses = Setting::getCompanyAddresses();
			if (empty($addresses)) {
				$addresses = [Setting::getValue('company_address', '')];
			}
		}

		return collect($addresses)
			->values()
			->map(function ($address, $index) {
				$normalized = trim((string) $address);

				return [
					'label' => 'Address '.($index + 1),
					'value' => $normalized,
					'display' => 'Address '.($index + 1).': '.$normalized,
				];
			})
			->filter(function ($entry) {
				return $entry['value'] !== '';
			})
			->values()
			->toArray();
	}

	protected function activeBillingCompaniesForForms(?int $includeId = null)
	{
		return BillingCompany::query()
			->where(function ($q) use ($includeId) {
				$q->where('is_active', true);
				if ($includeId) {
					$q->orWhere('id', $includeId);
				}
			})
			->orderByDesc('is_default')
			->orderBy('name')
			->get();
	}

	protected function resolveBillingCompany(int $companyId, int|string|null $allowInactiveId = null): BillingCompany
	{
		$company = BillingCompany::findOrFail($companyId);

		if (! $company->is_active && (int) $allowInactiveId !== (int) $company->id) {
			throw ValidationException::withMessages([
				'company_id' => 'Selected billing company is inactive.',
			]);
		}

		return $company;
	}

	protected function returnedQuantityForLine(int $invoiceProductItemId): float
	{
		return (float) CreditNoteItem::query()
			->where('invoice_product_item_id', $invoiceProductItemId)
			->whereHas('creditNote', function ($q) {
				$q->where('document_type', 'credit_note')
					->where(function ($inner) {
						$inner->whereNull('status')->orWhere('status', '!=', 'cancelled');
					});
			})
			->sum('quantity_returned');
	}

	protected function allocateCreditNoteNumber(string $financialYear, BillingCompany $company): string
	{
		$sequenceStart = (int) ($company->invoice_sequence_start ?: Setting::getValue('invoice_sequence_start', '1'));

		$numbers = Invoice::query()
			->where('company_id', $company->id)
			->where('document_type', 'credit_note')
			->where('financial_year', $financialYear)
			->lockForUpdate()
			->pluck('invoice_number');

		$maxSequence = 0;
		foreach ($numbers as $invoiceNumber) {
			$parsed = InvoiceNumberFormatter::parseCreditNoteSequence($invoiceNumber, $financialYear);
			if ($parsed !== null && $parsed > $maxSequence) {
				$maxSequence = $parsed;
			}
		}

		$next = $maxSequence > 0 ? $maxSequence + 1 : $sequenceStart;

		return InvoiceNumberFormatter::formatCreditNoteNumber($next, $financialYear);
	}

	protected function resolveDocumentTitle(Invoice $billing): string
	{
		if ($billing->isCreditNote()) {
			return 'CREDIT NOTE';
		}

		if ($billing->document_type === 'bill_of_supply' || ! $billing->is_gst_document) {
			return 'BILL OF SUPPLY';
		}

		$billing->loadMissing('productItems');
		$hasTaxableSupply = $billing->productItems->contains(function (InvoiceProductItem $line) {
			$classification = strtolower((string) ($line->gst_classification ?? 'taxable'));

			return $classification === 'taxable' && (float) ($line->gst_rate ?? 0) > 0;
		});

		if (! $hasTaxableSupply && (float) ($billing->taxable_amount ?? 0) <= 0) {
			return 'BILL OF SUPPLY';
		}

		return 'TAX INVOICE';
	}

	/**
	 * @return array<int, array<string, float|string>>
	 */
	protected function buildHsnSummary(Invoice $billing): array
	{
		$groups = [];
		$isInter = ($billing->supply_type ?? 'intra') === 'inter';

		foreach ($billing->productItems ?? [] as $item) {
			$hsn = (string) ($item->hsn_code ?? '');
			$rateKey = $isInter
				? (string) (float) ($item->igst_rate ?? 0)
				: (string) ((float) ($item->cgst_rate ?? 0) + (float) ($item->sgst_rate ?? 0));
			$key = $hsn.'|'.$rateKey;

			if (! isset($groups[$key])) {
				$groups[$key] = [
					'hsn_code' => $hsn,
					'taxable_value' => 0.0,
					'cgst_rate' => (float) ($item->cgst_rate ?? 0),
					'cgst_amount' => 0.0,
					'sgst_rate' => (float) ($item->sgst_rate ?? 0),
					'sgst_amount' => 0.0,
					'igst_rate' => (float) ($item->igst_rate ?? 0),
					'igst_amount' => 0.0,
					'total_tax' => 0.0,
				];
			}

			$groups[$key]['taxable_value'] += (float) ($item->taxable_amount ?? 0);
			$groups[$key]['cgst_amount'] += (float) ($item->cgst_amount ?? 0);
			$groups[$key]['sgst_amount'] += (float) ($item->sgst_amount ?? 0);
			$groups[$key]['igst_amount'] += (float) ($item->igst_amount ?? 0);
			$groups[$key]['total_tax'] += (float) ($item->total_gst ?? 0);
		}

		return array_values($groups);
	}
}