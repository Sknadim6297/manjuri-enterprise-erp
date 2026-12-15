<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Feed', 'description' => 'Feed products (Packet / KG)'],
            ['name' => 'Fish', 'description' => 'Fish products (KG / Peti)'],
            ['name' => 'Badam', 'description' => 'Badam products (KG)'],
        ];

        foreach ($categories as $category) {
            Category::updateOrCreate(
                ['name' => $category['name']],
                [
                    'description' => $category['description'],
                    'discount_percentage' => 0,
                    'is_active' => true,
                ]
            );
        }
    }
}
