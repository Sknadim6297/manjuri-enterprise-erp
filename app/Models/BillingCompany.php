<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class BillingCompany extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'is_gst_registered',
        'gstin',
        'pan',
        'address',
        'address_2',
        'addresses',
        'village',
        'post_office',
        'district',
        'pin',
        'state',
        'state_code',
        'phone_1',
        'phone_2',
        'phone_3',
        'email',
        'declaration',
        'jurisdiction',
        'authorised_signatory_label',
        'logo_path',
        'use_text_branding',
        'invoice_number_format',
        'invoice_sequence_start',
        'payment_terms',
        'payment_mode',
        'godown',
        'transport',
        'bank',
        'account_no',
        'ifsc',
        'branch',
        'account_type',
        'is_active',
        'is_default',
    ];

    protected $casts = [
        'is_gst_registered' => 'boolean',
        'use_text_branding' => 'boolean',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'addresses' => 'array',
        'invoice_sequence_start' => 'integer',
    ];

    protected $appends = [
        'logo_url',
        'address_options',
    ];

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'company_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getLogoUrlAttribute(): string
    {
        return Setting::normalizeAssetUrl($this->logo_path);
    }

    public function getAddressOptionsAttribute(): array
    {
        $addresses = is_array($this->addresses) ? $this->addresses : [];
        if ($addresses === []) {
            foreach ([$this->address, $this->address_2] as $line) {
                $line = trim((string) $line);
                if ($line !== '') {
                    $addresses[] = $line;
                }
            }
        }

        return collect($addresses)
            ->map(fn ($address, $index) => [
                'label' => 'Address '.($index + 1),
                'value' => $address,
            ])
            ->values()
            ->all();
    }

    public function composedAddress(): string
    {
        $stored = trim((string) ($this->address ?? ''));
        if ($stored !== '') {
            return $stored;
        }

        $segments = [];
        if (trim((string) $this->village) !== '') {
            $v = trim($this->village);
            $segments[] = str_starts_with(strtolower($v), 'village ') ? $v : 'Village '.$v;
        }
        if (trim((string) $this->post_office) !== '') {
            $p = trim($this->post_office);
            $segments[] = str_starts_with(strtolower($p), 'p.o.') ? $p : 'P.O. '.$p;
        }
        if (trim((string) $this->district) !== '') {
            $d = trim($this->district);
            $segments[] = str_starts_with(strtolower($d), 'dist.') ? $d : 'Dist. '.$d;
        }
        if (trim((string) $this->pin) !== '') {
            $pin = trim($this->pin);
            $segments[] = str_starts_with(strtoupper($pin), 'PIN') ? $pin : 'PIN '.$pin;
        }

        return implode(', ', $segments);
    }

    public function stateCodeResolved(): string
    {
        $explicit = trim((string) ($this->state_code ?? ''));
        if ($explicit !== '') {
            return str_pad(preg_replace('/\D/', '', $explicit) ?: $explicit, 2, '0', STR_PAD_LEFT);
        }

        $gstin = strtoupper(trim((string) ($this->gstin ?? '')));
        if (strlen($gstin) >= 2) {
            return substr($gstin, 0, 2);
        }

        return '';
    }

    /**
     * Snapshot used on finalized invoices (immutable historical copy).
     */
    public function toInvoiceSnapshot(?string $selectedAddress = null, ?string $selectedLabel = null): array
    {
        $addresses = collect($this->address_options)->pluck('value')->all();
        $primary = $selectedAddress ?: ($addresses[0] ?? $this->composedAddress());

        return [
            'id' => $this->id,
            'company_name' => $this->name,
            'is_gst_registered' => (bool) $this->is_gst_registered,
            'company_gstin' => $this->gstin ?? '',
            'company_pan' => $this->pan ?? '',
            'company_address' => $primary,
            'company_address_2' => $addresses[1] ?? ($this->address_2 ?? ''),
            'company_addresses' => $addresses,
            'selected_company_address' => $primary,
            'selected_company_address_label' => $selectedLabel ?: 'Address 1',
            'company_village' => $this->village ?? '',
            'company_post_office' => $this->post_office ?? '',
            'company_district' => $this->district ?? '',
            'company_pin' => $this->pin ?? '',
            'company_state' => $this->state ?? '',
            'company_state_code' => $this->stateCodeResolved(),
            'company_phone_1' => $this->phone_1 ?? '',
            'company_phone_2' => $this->phone_2 ?? '',
            'company_phone_3' => $this->phone_3 ?? '',
            'company_email' => $this->email ?? '',
            'company_declaration' => $this->declaration ?? '',
            'company_jurisdiction' => $this->jurisdiction ?? '',
            'authorised_signatory_label' => $this->authorised_signatory_label ?: 'Authorised Signatory',
            'company_logo' => $this->logo_url,
            'use_text_branding' => (bool) $this->use_text_branding,
            'invoice_number_format' => $this->invoice_number_format ?: '{n}/{fy}',
            'invoice_sequence_start' => (int) ($this->invoice_sequence_start ?: 1),
            'payment_terms' => $this->payment_terms ?? '',
            'payment_mode' => $this->payment_mode ?? '',
            'godown' => $this->godown ?? '',
            'transport' => $this->transport ?? '',
            'bank' => $this->bank ?? '',
            'account_no' => $this->account_no ?? '',
            'ifsc' => $this->ifsc ?? '',
            'branch' => $this->branch ?? '',
            'account_type' => $this->account_type ?? '',
        ];
    }

    /**
     * PDF / display settings shape (compatible with Setting::getCompanySettings keys).
     */
    public function toCompanySettingsArray(): array
    {
        return $this->toInvoiceSnapshot();
    }

    public static function defaultCompany(): ?self
    {
        return static::query()->where('is_default', true)->where('is_active', true)->first()
            ?? static::query()->where('is_active', true)->orderBy('id')->first()
            ?? static::query()->orderBy('id')->first();
    }

    public function makeDefault(): void
    {
        DB::transaction(function () {
            static::query()->where('is_default', true)->update(['is_default' => false]);
            $this->forceFill(['is_default' => true, 'is_active' => true])->save();
            Setting::setValue('default_billing_company_id', (string) $this->id);
        });
    }

    public function syncAddressFields(): void
    {
        $composed = $this->composedAddress();
        if ($composed !== '' && trim((string) $this->address) === '') {
            $this->address = $composed;
        }

        $addresses = is_array($this->addresses) ? $this->addresses : [];
        if ($addresses === [] && trim((string) $this->address) !== '') {
            $addresses = [trim((string) $this->address)];
            if (trim((string) $this->address_2) !== '') {
                $addresses[] = trim((string) $this->address_2);
            }
            $this->addresses = $addresses;
        }
    }
}
