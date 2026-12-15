<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Additive GST Master rates + normalize alphabetic state codes (e.g. WB -> 19).
 * Does not alter historical invoice/purchase tax snapshots.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $standard = [
            ['tax_name' => 'GST 5%', 'classification' => 'taxable', 'gst' => 5, 'half' => 2.5],
            ['tax_name' => 'GST 12%', 'classification' => 'taxable', 'gst' => 12, 'half' => 6],
            ['tax_name' => 'GST 18%', 'classification' => 'taxable', 'gst' => 18, 'half' => 9],
            ['tax_name' => 'GST 28%', 'classification' => 'taxable', 'gst' => 28, 'half' => 14],
        ];

        foreach ($standard as $row) {
            $exists = DB::table('gst_masters')
                ->where('tax_name', $row['tax_name'])
                ->where('classification', $row['classification'])
                ->exists();

            if ($exists) {
                DB::table('gst_masters')
                    ->where('tax_name', $row['tax_name'])
                    ->where('classification', $row['classification'])
                    ->update([
                        'gst_percentage' => $row['gst'],
                        'cgst_percentage' => $row['half'],
                        'sgst_percentage' => $row['half'],
                        'igst_percentage' => $row['gst'],
                        'is_active' => true,
                        'updated_at' => $now,
                    ]);
                continue;
            }

            DB::table('gst_masters')->insert([
                'tax_name' => $row['tax_name'],
                'classification' => $row['classification'],
                'gst_percentage' => $row['gst'],
                'cgst_percentage' => $row['half'],
                'sgst_percentage' => $row['half'],
                'igst_percentage' => $row['gst'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Deactivate incomplete placeholder templates (0% taxable) so they are not selected by mistake.
        DB::table('gst_masters')
            ->whereIn('tax_name', [
                'Taxable (configure rate)',
                'Non-Exempted (configure rate)',
            ])
            ->where('gst_percentage', 0)
            ->update([
                'is_active' => false,
                'updated_at' => $now,
            ]);

        // Normalize common alphabetic state codes on parties / company settings (not invoice history).
        $aliases = [
            'WB' => '19', 'MH' => '27', 'DL' => '07', 'KA' => '29', 'TN' => '33',
            'GJ' => '24', 'RJ' => '08', 'UP' => '09', 'MP' => '23', 'HR' => '06',
            'PB' => '03', 'KL' => '32', 'OR' => '21', 'OD' => '21', 'AS' => '18',
            'BR' => '10', 'JH' => '20', 'CG' => '22', 'TS' => '36', 'TG' => '36',
            'AP' => '37', 'UK' => '05', 'UA' => '05', 'HP' => '02', 'GA' => '30',
        ];

        foreach ($aliases as $from => $to) {
            if (DB::getSchemaBuilder()->hasTable('vendors')) {
                DB::table('vendors')->whereRaw('UPPER(TRIM(state_code)) = ?', [$from])->update(['state_code' => $to]);
            }
            if (DB::getSchemaBuilder()->hasTable('customers')) {
                DB::table('customers')->whereRaw('UPPER(TRIM(state_code)) = ?', [$from])->update(['state_code' => $to]);
            }
            if (DB::getSchemaBuilder()->hasTable('billing_companies')) {
                DB::table('billing_companies')->whereRaw('UPPER(TRIM(state_code)) = ?', [$from])->update(['state_code' => $to]);
            }
            if (DB::getSchemaBuilder()->hasTable('settings')) {
                DB::table('settings')->where('key', 'company_state_code')->whereRaw('UPPER(TRIM(value)) = ?', [$from])->update(['value' => $to]);
            }
        }
    }

    public function down(): void
    {
        // Keep seeded masters; only reactivate placeholders.
        DB::table('gst_masters')
            ->whereIn('tax_name', [
                'Taxable (configure rate)',
                'Non-Exempted (configure rate)',
            ])
            ->update(['is_active' => true, 'updated_at' => now()]);
    }
};
