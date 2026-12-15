<?php

namespace Database\Seeders;

use App\Models\GstMaster;
use Illuminate\Database\Seeder;

class GstMasterSeeder extends Seeder
{
    /**
     * Seed GST classification templates only.
     * Rates default to 0 — administrators must configure actual taxable rates.
     * Do not invent Feed/Fish/Badam GST percentages or HSN codes.
     */
    public function run(): void
    {
        $rows = [
            [
                'tax_name' => 'Exempted',
                'classification' => 'exempted',
            ],
            [
                'tax_name' => 'Non-Exempted (configure rate)',
                'classification' => 'non_exempted',
            ],
            [
                'tax_name' => 'Taxable (configure rate)',
                'classification' => 'taxable',
            ],
            [
                'tax_name' => 'Exempt',
                'classification' => 'exempt',
            ],
            [
                'tax_name' => 'Nil Rated',
                'classification' => 'nil_rated',
            ],
            [
                'tax_name' => 'Non-GST',
                'classification' => 'non_gst',
            ],
        ];

        foreach ($rows as $row) {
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
                    'is_active' => true,
                ]
            );
        }
    }
}
