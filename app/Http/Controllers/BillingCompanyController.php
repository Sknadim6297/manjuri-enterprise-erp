<?php

namespace App\Http\Controllers;

use App\Models\BillingCompany;
use App\Support\GstinRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class BillingCompanyController extends Controller
{
    public function index(Request $request)
    {
        $query = BillingCompany::query()->orderByDesc('is_default')->orderBy('name');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('gstin', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        return Inertia::render('BillingCompanies/Index', [
            'companies' => $query->paginate(15)->withQueryString(),
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    public function create()
    {
        return Inertia::render('BillingCompanies/Create');
    }

    public function store(Request $request)
    {
        $validated = $this->validateCompany($request);
        $validated = $this->normalizeValidated($request, $validated);

        $company = BillingCompany::create($validated);
        $company->syncAddressFields();
        $company->save();

        if (! empty($validated['is_default'])) {
            $company->makeDefault();
        }

        return redirect()->route('billing-companies.index')
            ->with('success', 'Billing company created successfully.');
    }

    public function show(BillingCompany $billing_company)
    {
        return Inertia::render('BillingCompanies/Show', [
            'company' => $billing_company->loadCount('invoices'),
        ]);
    }

    public function edit(BillingCompany $billing_company)
    {
        return Inertia::render('BillingCompanies/Edit', [
            'company' => $billing_company,
        ]);
    }

    public function update(Request $request, BillingCompany $billing_company)
    {
        $validated = $this->validateCompany($request, $billing_company);
        $validated = $this->normalizeValidated($request, $validated, $billing_company);

        $billing_company->fill($validated);
        $billing_company->syncAddressFields();
        $billing_company->save();

        if (! empty($validated['is_default'])) {
            $billing_company->makeDefault();
        }

        return redirect()->route('billing-companies.index')
            ->with('success', 'Billing company updated successfully.');
    }

    public function destroy(BillingCompany $billing_company)
    {
        if ($billing_company->invoices()->exists()) {
            return back()->with('error', 'Cannot delete a company that is used on invoices. Mark it inactive instead.');
        }

        if ($billing_company->is_default) {
            return back()->with('error', 'Cannot delete the default company. Set another default first.');
        }

        if ($billing_company->logo_path) {
            Storage::disk('public')->delete(str_replace(['/storage/', 'storage/'], '', $billing_company->logo_path));
        }

        $billing_company->delete();

        return redirect()->route('billing-companies.index')
            ->with('success', 'Billing company deleted.');
    }

    public function toggleStatus(BillingCompany $billing_company)
    {
        if ($billing_company->is_default && $billing_company->is_active) {
            return back()->with('error', 'Default company cannot be deactivated.');
        }

        $billing_company->update(['is_active' => ! $billing_company->is_active]);

        return back()->with('success', 'Company status updated.');
    }

    public function makeDefault(BillingCompany $billing_company)
    {
        if (! $billing_company->is_active) {
            return back()->with('error', 'Activate the company before making it default.');
        }

        $billing_company->makeDefault();

        return back()->with('success', 'Default billing company updated.');
    }

    private function validateCompany(Request $request, ?BillingCompany $company = null): array
    {
        $request->merge([
            'gstin' => GstinRules::normalize($request->input('gstin')),
        ]);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'is_gst_registered' => ['boolean'],
            'gstin' => [
                Rule::requiredIf(fn () => $request->boolean('is_gst_registered')),
                'nullable',
                'string',
                'size:15',
                'regex:'.GstinRules::PATTERN,
            ],
            'pan' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:2000'],
            'address_2' => ['nullable', 'string', 'max:2000'],
            'addresses' => ['nullable', 'array'],
            'addresses.*' => ['nullable', 'string', 'max:2000'],
            'village' => ['nullable', 'string', 'max:255'],
            'post_office' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:255'],
            'pin' => ['nullable', 'string', 'max:20'],
            'state' => ['nullable', 'string', 'max:100'],
            'state_code' => ['nullable', 'string', 'max:4'],
            'phone_1' => ['nullable', 'string', 'max:30'],
            'phone_2' => ['nullable', 'string', 'max:30'],
            'phone_3' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'declaration' => ['nullable', 'string'],
            'jurisdiction' => ['nullable', 'string', 'max:255'],
            'authorised_signatory_label' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,svg,webp', 'max:5120'],
            'use_text_branding' => ['boolean'],
            'invoice_number_format' => ['nullable', 'string', 'max:100'],
            'invoice_sequence_start' => ['nullable', 'integer', 'min:1'],
            'payment_terms' => ['nullable', 'string'],
            'payment_mode' => ['nullable', 'string', 'max:100'],
            'godown' => ['nullable', 'string', 'max:100'],
            'transport' => ['nullable', 'string', 'max:100'],
            'bank' => ['nullable', 'string', 'max:255'],
            'account_no' => ['nullable', 'string', 'max:100'],
            'ifsc' => ['nullable', 'string', 'max:50'],
            'branch' => ['nullable', 'string', 'max:255'],
            'account_type' => ['nullable', 'string', 'max:100'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
        ], [
            'gstin.required' => 'GSTIN is required when GST Registered is checked.',
            'gstin.size' => 'GSTIN must be exactly 15 characters.',
            'gstin.regex' => 'Enter a valid 15-character GSTIN (e.g. 22AAAAA0000A1Z5).',
        ]);
    }

    private function normalizeValidated(Request $request, array $validated, ?BillingCompany $existing = null): array
    {
        $validated['is_gst_registered'] = $request->boolean('is_gst_registered');
        $validated['use_text_branding'] = $request->boolean('use_text_branding', true);
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['is_default'] = $request->boolean('is_default');
        $validated['invoice_number_format'] = $validated['invoice_number_format'] ?? '{n}/{fy}';
        $validated['invoice_sequence_start'] = (int) ($validated['invoice_sequence_start'] ?? 1);

        if (! $validated['is_gst_registered']) {
            $validated['gstin'] = null;
        } elseif (! empty($validated['gstin']) && empty($validated['state_code'])) {
            $validated['state_code'] = substr(strtoupper((string) $validated['gstin']), 0, 2);
        }

        $normalizedState = \App\Support\IndianStates::normalize(
            $validated['state_code'] ?? null,
            $validated['state'] ?? null
        );
        if ($normalizedState !== '') {
            $validated['state_code'] = $normalizedState;
        }

        if (! empty($validated['addresses']) && is_array($validated['addresses'])) {
            $validated['addresses'] = array_values(array_filter(array_map(
                fn ($a) => trim((string) $a),
                $validated['addresses']
            )));
            if (! empty($validated['addresses'][0]) && empty($validated['address'])) {
                $validated['address'] = $validated['addresses'][0];
            }
            if (! empty($validated['addresses'][1]) && empty($validated['address_2'])) {
                $validated['address_2'] = $validated['addresses'][1];
            }
        }

        if ($request->hasFile('logo')) {
            if ($existing?->logo_path) {
                Storage::disk('public')->delete(str_replace(['/storage/', 'storage/'], '', $existing->logo_path));
            }
            $path = $request->file('logo')->store('company-logos', 'public');
            $validated['logo_path'] = $path;
            $validated['use_text_branding'] = false;
        }

        unset($validated['logo']);

        return $validated;
    }
}
