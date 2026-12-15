<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Stock;
use App\Models\Setting;
use App\Models\Unit;
use App\Services\GstCalculationService;
use App\Services\InventoryService;
use App\Support\FinancialYear;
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
		$query = Invoice::with('customer')
			->select(
				'id',
				'invoice_number',
				'invoice_date',
				'financial_year',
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

		$invoices = $query->paginate(15)->withQueryString();
		$customers = Customer::select('id', 'name')->orderBy('name')->get();
		$financialYears = Invoice::query()
			->whereNotNull('financial_year')
			->distinct()
			->orderByDesc('financial_year')
			->pluck('financial_year');

		return Inertia::render('Billing/Index', [
			'invoices' => $invoices,
			'customers' => $customers,
			'financialYears' => $financialYears,
			'filters' => $request->only([
				'search',
				'customer_id',
				'payment_status',
				'financial_year',
				'invoice_date_from',
				'invoice_date_to',
				'category_id',
				'item_id',
				'supply_type',
			]),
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

		$companyAddressOptions = $this->getCompanyAddressOptions();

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

		return Inertia::render('Billing/Create', [
			'customers' => $customers,
			'categories' => $categories,
			'units' => $units,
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
			[$selectedCompanyAddress, $selectedCompanyAddressLabel] = $this->resolveCompanyAddress($validated);

			$invoice = DB::transaction(function () use (
				$validated,
				$customer,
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
				$invoiceNumber = $this->allocateInvoiceNumber($financialYear);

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
					updating: null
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

		$billing->load(['customer', 'serviceItems.service', 'productItems.stock.item.category', 'productItems.category']);

		$companyAddressOptions = $this->getCompanyAddressOptions();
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

		return Inertia::render('Billing/Edit', [
			'invoice' => $billing,
			'categories' => $categories,
			'units' => $units,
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
			[$selectedCompanyAddress, $selectedCompanyAddressLabel] = $this->resolveCompanyAddress($validated, $billing);

			DB::transaction(function () use (
				$billing,
				$validated,
				$customer,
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
					updating: $billing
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

	public function download(Invoice $billing)
	{
		$copyType = request()->string('copy')->lower()->toString();
		$copyType = $copyType === 'duplicate' ? 'duplicate' : 'customer';

		$billing->load(['customer', 'serviceItems.service', 'productItems.stock.item.category', 'productItems.category', 'creator', 'payments']);

		$invoiceDiscountPercent = (float) ($billing->discount_percentage ?? 0);

		$lineItems = array_merge(
			($billing->serviceItems ?? collect())->map(function ($item) {
				return [
					'type' => 'Service',
					'name' => $item->service->name ?? 'Service',
					'description' => $item->service->description ?? '-',
					'unit' => '-',
					'hsn_code' => $item->service->hsn_code ?? '-',
					'quantity' => $item->quantity,
					'unit_price' => $item->unit_price,
					'discount' => $item->discount ?? null,
					'total' => $item->total,
				];
			})->toArray(),
			($billing->productItems ?? collect())->map(function ($item) {
				return [
					'type' => 'Product',
					'name' => $item->product_name ?: ($item->stock->item_name ?? 'Product'),
					'category' => $item->category->name ?? $item->stock->item->category->name ?? '-',
					'description' => $item->stock->item_description ?? $item->stock->item->description ?? '-',
					'unit' => $item->unit_name ?: ($item->stock->unit ?? '-'),
					'hsn_code' => $item->hsn_code ?: ($item->stock->item->hsn_code ?? '-'),
					'quantity' => $item->quantity,
					'unit_price' => $item->unit_price,
					'discount_percentage' => $item->discount_percentage ?? 0,
					'discount_amount' => $item->discount_amount ?? 0,
					'taxable_amount' => $item->taxable_amount ?? null,
					'total_gst' => $item->total_gst ?? null,
					'total' => $item->total,
				];
			})->toArray()
		);

		if ($this->hasPersistedGstTotals($billing)) {
			$gstAmount = (float) $billing->total_gst;
			$cgst = (float) $billing->cgst_amount;
			$sgst = (float) $billing->sgst_amount;
			$igst = (float) ($billing->igst_amount ?? 0);
		} else {
			$cgstPercentage = (float) ($billing->cgst_percentage ?? 0);
			$sgstPercentage = (float) ($billing->sgst_percentage ?? 0);
			$gstPercentage = $cgstPercentage + $sgstPercentage;
			$gstAmount = round((float) ($billing->subtotal ?? 0) * $gstPercentage / 100, 2);
			$cgst = round((float) ($billing->subtotal ?? 0) * $cgstPercentage / 100, 2);
			$sgst = round((float) ($billing->subtotal ?? 0) * $sgstPercentage / 100, 2);
			$igst = 0.0;
		}

		$deliveryCharges = $billing->delivery_charges ?? 0;
		$preTaxSubtotal = (float) ($billing->gross_subtotal ?? $billing->subtotal ?? 0);
		$grossTotal = round($preTaxSubtotal + $deliveryCharges, 2);
		$netValue = round(($billing->total ?? 0) + $deliveryCharges, 2);
		$amountInWords = $this->convertAmountToWords($netValue);

		$pdf = Pdf::loadView('billing.invoice-pdf', [
			'invoice' => $billing,
			'copy_type' => $copyType,
			'lineItems' => $lineItems,
			'gst_amount' => $gstAmount,
			'cgst' => $cgst,
			'sgst' => $sgst,
			'igst' => $igst,
			'delivery_charges' => $deliveryCharges,
			'gross_total' => $grossTotal,
			'net_value' => $netValue,
			'amount_in_words' => $amountInWords,
			'invoice_discount_percent' => $invoiceDiscountPercent,
			'buyer_logo' => $billing->buyer_logo ?? null,
			'invoice_logo' => Setting::getValue('invoice_logo', ''),
			'company_name' => Setting::getValue('company_name', 'MANJURI ENTERPRISE'),
			'company_address' => $billing->selected_company_address ?: Setting::getValue('company_address', ''),
			'company_address_2' => '',
			'company_phone_1' => Setting::getValue('company_phone_1', ''),
			'company_phone_2' => Setting::getValue('company_phone_2', ''),
			'company_phone_3' => Setting::getValue('company_phone_3', ''),
			'company_email' => Setting::getValue('company_email', ''),
			'company_gstin' => Setting::getValue('company_gstin', ''),
			'payment_tc' => $billing->payment_terms ?: Setting::getValue('payment_terms_conditions', 'Billing date: From 5 days between payment. Late payment charges apply as below: After 7 days — 1% Debit Note. After 14 days — 2% Debit Note. After 20 days — 2.5% Debit Note. After 24 days — 2.7% Debit Note. After 30 days — 3% Debit Note. After 2 months — 4% Debit Note. After 3 months — 4.5% Debit Note. Interest @18% p.a. if not paid within 5 days. Any dispute regarding quality/quantity must be raised within 5 days of supply. No claim afterward.'),
			'payment_mode' => $billing->payment_mode ?: Setting::getValue('payment_mode', 'CREDIT'),
			'godown' => Setting::getValue('godown', ''),
			'transport' => Setting::getValue('transport', ''),
			'bank' => Setting::getValue('bank', ''),
			'account_no' => Setting::getValue('account_no', ''),
			'ifsc' => Setting::getValue('ifsc', ''),
			'branch' => Setting::getValue('branch', ''),
			'account_type' => Setting::getValue('account_type', ''),
			'invoice_certification_text' => Setting::getValue('invoice_certification_text', ''),
		]);

		$filename = 'invoice-'.$billing->invoice_number.'-'.$copyType.'.pdf';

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
		$partyStateCode = $customer->state_code;
		$partyStateName = $customer->state;

		$pos = $this->gstService->resolvePlaceOfSupply(
			$partyStateCode,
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
		?Invoice $updating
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

	protected function allocateInvoiceNumber(string $financialYear): string
	{
		$prefix = 'INV/'.$financialYear.'/';

		$last = Invoice::query()
			->where('financial_year', $financialYear)
			->where('invoice_number', 'like', $prefix.'%')
			->lockForUpdate()
			->orderByDesc('id')
			->first();

		$sequence = 0;
		if ($last && str_starts_with($last->invoice_number, $prefix)) {
			$suffix = substr($last->invoice_number, strlen($prefix));
			$sequence = (int) preg_replace('/\D/', '', $suffix);
		}

		return $prefix.str_pad((string) ($sequence + 1), 4, '0', STR_PAD_LEFT);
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

	protected function resolveCompanyAddress(array $validated, ?Invoice $billing = null): array
	{
		$selectedCompanyAddress = trim((string) ($validated['selected_company_address'] ?? ''));
		$selectedCompanyAddressLabel = trim((string) ($validated['selected_company_address_label'] ?? ''));
		if ($selectedCompanyAddress === '') {
			$selectedCompanyAddress = trim((string) ($billing->selected_company_address ?? (Setting::getCompanyAddresses()[0] ?? Setting::getValue('company_address', ''))));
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

	private function getCompanyAddressOptions(): array
	{
		$addresses = Setting::getCompanyAddresses();
		if (empty($addresses)) {
			$addresses = [Setting::getValue('company_address', '')];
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

	private function convertAmountToWords(float $amount): string
	{
		try {
			$formatter = new \NumberFormatter('en_IN', \NumberFormatter::SPELLOUT);
			$whole = (int) floor($amount);
			$fraction = (int) round(($amount - $whole) * 100);

			$words = ucfirst($formatter->format($whole)).' Rupees';
			if ($fraction > 0) {
				$words .= ' and '.ucfirst($formatter->format($fraction)).' Paise';
			}
			$words .= ' only.';

			return $words;
		} catch (\Throwable $e) {
			return number_format($amount, 2).' Rupees only';
		}
	}
}