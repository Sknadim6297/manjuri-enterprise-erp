<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            ['name' => 'Packet', 'code' => 'PKT', 'allows_decimal' => false],
            ['name' => 'KG', 'code' => 'KG', 'allows_decimal' => true],
            ['name' => 'Peti', 'code' => 'PETI', 'allows_decimal' => false],
        ];

        foreach ($units as $unit) {
            Unit::updateOrCreate(
                ['name' => $unit['name']],
                [
                    'code' => $unit['code'],
                    'allows_decimal' => $unit['allows_decimal'],
                    'is_active' => true,
                ]
            );
        }

        $map = [
            'Feed' => ['Packet', 'KG'],
            'Fish' => ['KG', 'Peti'],
            'Badam' => ['KG'],
        ];

        foreach ($map as $categoryName => $unitNames) {
            $category = Category::where('name', $categoryName)->first();
            if (!$category) {
                continue;
            }

            $unitIds = Unit::whereIn('name', $unitNames)->pluck('id')->all();
            $category->units()->sync($unitIds);
        }
    }
}
