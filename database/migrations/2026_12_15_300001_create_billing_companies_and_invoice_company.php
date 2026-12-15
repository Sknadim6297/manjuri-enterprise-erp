<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_gst_registered')->default(false);
            $table->string('gstin', 15)->nullable();
            $table->string('pan', 20)->nullable();
            $table->text('address')->nullable();
            $table->string('address_2')->nullable();
            $table->json('addresses')->nullable();
            $table->string('village')->nullable();
            $table->string('post_office')->nullable();
            $table->string('district')->nullable();
            $table->string('pin', 20)->nullable();
            $table->string('state')->nullable();
            $table->string('state_code', 4)->nullable();
            $table->string('phone_1', 30)->nullable();
            $table->string('phone_2', 30)->nullable();
            $table->string('phone_3', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('declaration')->nullable();
            $table->string('jurisdiction')->nullable();
            $table->string('authorised_signatory_label')->nullable();
            $table->string('logo_path')->nullable();
            $table->boolean('use_text_branding')->default(true);
            $table->string('invoice_number_format')->default('{n}/{fy}');
            $table->unsignedInteger('invoice_sequence_start')->default(1);
            $table->text('payment_terms')->nullable();
            $table->string('payment_mode')->nullable();
            $table->string('godown')->nullable();
            $table->string('transport')->nullable();
            $table->string('bank')->nullable();
            $table->string('account_no')->nullable();
            $table->string('ifsc')->nullable();
            $table->string('branch')->nullable();
            $table->string('account_type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained('billing_companies')->nullOnDelete();
            $table->json('billing_company_snapshot')->nullable()->after('selected_company_address_label');
        });

        // Replace global FY+number unique with per-company uniqueness.
        Schema::table('invoices', function (Blueprint $table) {
            try {
                $table->dropUnique('invoices_fy_number_unique');
            } catch (\Throwable $e) {
                // Index may not exist on some environments.
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->unique(['company_id', 'financial_year', 'invoice_number'], 'invoices_company_fy_number_unique');
        });

        $this->seedDefaultCompanyFromSettings();
        $this->backfillInvoices();
        $this->seedPermissionAndMenu();
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            try {
                $table->dropUnique('invoices_company_fy_number_unique');
            } catch (\Throwable $e) {
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn('billing_company_snapshot');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->unique(['financial_year', 'invoice_number'], 'invoices_fy_number_unique');
        });

        Schema::dropIfExists('billing_companies');
    }

    private function setting(string $key, $default = '')
    {
        $row = DB::table('settings')->where('key', $key)->first();

        return $row ? $row->value : $default;
    }

    private function seedDefaultCompanyFromSettings(): void
    {
        if (DB::table('billing_companies')->exists()) {
            return;
        }

        $addressesRaw = $this->setting('company_addresses', '');
        $addresses = [];
        if ($addressesRaw) {
            $decoded = json_decode($addressesRaw, true);
            if (is_array($decoded)) {
                $addresses = array_values(array_filter(array_map('trim', $decoded)));
            }
        }
        if ($addresses === []) {
            foreach (['company_address', 'company_address_2'] as $key) {
                $v = trim((string) $this->setting($key, ''));
                if ($v !== '') {
                    $addresses[] = $v;
                }
            }
        }

        $gstin = strtoupper(trim((string) $this->setting('company_gstin', '')));
        $isGst = $gstin !== '';

        $id = DB::table('billing_companies')->insertGetId([
            'name' => $this->setting('company_name', 'MANJURI ENTERPRISE') ?: 'MANJURI ENTERPRISE',
            'is_gst_registered' => $isGst,
            'gstin' => $gstin !== '' ? $gstin : null,
            'pan' => $this->setting('company_pan', '') ?: null,
            'address' => $addresses[0] ?? ($this->setting('company_address', '') ?: null),
            'address_2' => $addresses[1] ?? ($this->setting('company_address_2', '') ?: null),
            'addresses' => $addresses !== [] ? json_encode($addresses) : null,
            'village' => $this->setting('company_village', '') ?: null,
            'post_office' => $this->setting('company_post_office', '') ?: null,
            'district' => $this->setting('company_district', '') ?: null,
            'pin' => $this->setting('company_pin', '') ?: null,
            'state' => $this->setting('company_state', '') ?: null,
            'state_code' => $this->setting('company_state_code', '') ?: null,
            'phone_1' => $this->setting('company_phone_1', '') ?: null,
            'phone_2' => $this->setting('company_phone_2', '') ?: null,
            'phone_3' => $this->setting('company_phone_3', '') ?: null,
            'email' => $this->setting('company_email', '') ?: null,
            'declaration' => $this->setting(
                'company_declaration',
                'We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.'
            ),
            'jurisdiction' => $this->setting('company_jurisdiction', '') ?: null,
            'authorised_signatory_label' => $this->setting('authorised_signatory_label', 'Authorised Signatory'),
            'logo_path' => $this->setting('company_logo', '') ?: null,
            'use_text_branding' => filter_var($this->setting('use_text_branding', 'true'), FILTER_VALIDATE_BOOLEAN),
            'invoice_number_format' => $this->setting('invoice_number_format', '{n}/{fy}') ?: '{n}/{fy}',
            'invoice_sequence_start' => (int) $this->setting('invoice_sequence_start', '1') ?: 1,
            'payment_terms' => $this->setting('payment_terms_conditions', '') ?: null,
            'payment_mode' => $this->setting('payment_mode', '') ?: null,
            'godown' => $this->setting('godown', '') ?: null,
            'transport' => $this->setting('transport', '') ?: null,
            'bank' => $this->setting('bank', '') ?: null,
            'account_no' => $this->setting('account_no', '') ?: null,
            'ifsc' => $this->setting('ifsc', '') ?: null,
            'branch' => $this->setting('branch', '') ?: null,
            'account_type' => $this->setting('account_type', '') ?: null,
            'is_active' => true,
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Keep a pointer in settings for compatibility (non-destructive).
        DB::table('settings')->updateOrInsert(
            ['key' => 'default_billing_company_id'],
            ['value' => (string) $id, 'description' => 'Default billing company id', 'updated_at' => now(), 'created_at' => now()]
        );
    }

    private function backfillInvoices(): void
    {
        $company = DB::table('billing_companies')->where('is_default', true)->first()
            ?? DB::table('billing_companies')->orderBy('id')->first();

        if (! $company) {
            return;
        }

        $snapshot = json_encode($this->companyRowToSnapshot((array) $company));

        DB::table('invoices')
            ->whereNull('company_id')
            ->update([
                'company_id' => $company->id,
                'billing_company_snapshot' => $snapshot,
            ]);
    }

    private function companyRowToSnapshot(array $company): array
    {
        $addresses = [];
        if (! empty($company['addresses'])) {
            $decoded = is_string($company['addresses'])
                ? json_decode($company['addresses'], true)
                : $company['addresses'];
            if (is_array($decoded)) {
                $addresses = $decoded;
            }
        }

        return [
            'id' => $company['id'] ?? null,
            'company_name' => $company['name'] ?? '',
            'is_gst_registered' => (bool) ($company['is_gst_registered'] ?? false),
            'company_gstin' => $company['gstin'] ?? '',
            'company_pan' => $company['pan'] ?? '',
            'company_address' => $company['address'] ?? ($addresses[0] ?? ''),
            'company_address_2' => $company['address_2'] ?? ($addresses[1] ?? ''),
            'company_addresses' => $addresses,
            'company_village' => $company['village'] ?? '',
            'company_post_office' => $company['post_office'] ?? '',
            'company_district' => $company['district'] ?? '',
            'company_pin' => $company['pin'] ?? '',
            'company_state' => $company['state'] ?? '',
            'company_state_code' => $company['state_code'] ?? '',
            'company_phone_1' => $company['phone_1'] ?? '',
            'company_phone_2' => $company['phone_2'] ?? '',
            'company_phone_3' => $company['phone_3'] ?? '',
            'company_email' => $company['email'] ?? '',
            'company_declaration' => $company['declaration'] ?? '',
            'company_jurisdiction' => $company['jurisdiction'] ?? '',
            'authorised_signatory_label' => $company['authorised_signatory_label'] ?? 'Authorised Signatory',
            'company_logo' => $company['logo_path'] ?? '',
            'use_text_branding' => (bool) ($company['use_text_branding'] ?? true),
            'invoice_number_format' => $company['invoice_number_format'] ?? '{n}/{fy}',
            'invoice_sequence_start' => (int) ($company['invoice_sequence_start'] ?? 1),
            'payment_terms' => $company['payment_terms'] ?? '',
            'payment_mode' => $company['payment_mode'] ?? '',
            'godown' => $company['godown'] ?? '',
            'transport' => $company['transport'] ?? '',
            'bank' => $company['bank'] ?? '',
            'account_no' => $company['account_no'] ?? '',
            'ifsc' => $company['ifsc'] ?? '',
            'branch' => $company['branch'] ?? '',
            'account_type' => $company['account_type'] ?? '',
        ];
    }

    private function seedPermissionAndMenu(): void
    {
        $now = now();

        $permissionId = DB::table('permissions')->where('name', 'billing_companies')->value('id');
        if (! $permissionId) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => 'billing_companies',
                'display_name' => 'Billing Companies',
                'description' => 'Manage billing company master',
                'icon' => null,
                'route_name' => 'billing-companies.index',
                'sort_order' => 35,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $menuId = DB::table('menus')->where('name', 'billing_companies')->value('id');
        if (! $menuId) {
            $menuId = DB::table('menus')->insertGetId([
                'name' => 'billing_companies',
                'display_name' => 'Companies',
                'description' => 'Billing company master for sales invoices',
                'route_name' => 'billing-companies.index',
                'href' => '/billing-companies',
                'sort_order' => 3,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $userIds = DB::table('users')->pluck('id');
        foreach ($userIds as $userId) {
            $hasPerm = DB::table('user_permissions')
                ->where('user_id', $userId)
                ->where('permission_id', $permissionId)
                ->exists();
            if (! $hasPerm) {
                DB::table('user_permissions')->insert([
                    'user_id' => $userId,
                    'permission_id' => $permissionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $hasMenu = DB::table('user_menu_permissions')
                ->where('user_id', $userId)
                ->where('menu_id', $menuId)
                ->exists();
            if (! $hasMenu) {
                DB::table('user_menu_permissions')->insert([
                    'user_id' => $userId,
                    'menu_id' => $menuId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
};
