<?php

namespace Database\Seeders;

use App\Models\GstMaster;
use Illuminate\Database\Seeder;

class GstMasterSeeder extends Seeder
{
    /**
     * Seed GST classifications + standard taxable rate slabs.
     * Placeholder 0% "configure rate" templates are seeded inactive.
     */
    public function run(): void
    {
        $zeroRated = [
            ['tax_name' => 'Exempted', 'classification' => 'exempted', 'active' => true],
            ['tax_name' => 'Exempt', 'classification' => 'exempt', 'active' => true],
            ['tax_name' => 'Nil Rated', 'classification' => 'nil_rated', 'active' => true],
            ['tax_name' => 'Non-GST', 'classification' => 'non_gst', 'active' => true],
            ['tax_name' => 'Non-Exempted (configure rate)', 'classification' => 'non_exempted', 'active' => false],
            ['tax_name' => 'Taxable (configure rate)', 'classification' => 'taxable', 'active' => false],
        ];

        foreach ($zeroRated as $row) {
            GstMaster::updateOrCreate(
                [
                    'tax_name' => $row['tax_name'],
                    'classification' => $row['classification'],
                ],
                [
                    'gst_percentage' => 0,
                    'cgst_percentage' => 0,
                    'sgst_percentage' => 0,
                    'igst_percentage' => 0,
                    'is_active' => $row['active'],
                ]
            );
        }

        foreach ([5 => 2.5, 12 => 6, 18 => 9, 28 => 14] as $gst => $half) {
            GstMaster::updateOrCreate(
                [
                    'tax_name' => "GST {$gst}%",
                    'classification' => 'taxable',
                ],
                [
                    'gst_percentage' => $gst,
                    'cgst_percentage' => $half,
                    'sgst_percentage' => $half,
                    'igst_percentage' => $gst,
                    'is_active' => true,
                ]
            );
        }
    }
}
