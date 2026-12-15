<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            if (!Schema::hasColumn('items', 'primary_unit_id')) {
                $table->foreignId('primary_unit_id')->nullable()->after('unit_type')->constrained('units')->nullOnDelete();
            }
            if (!Schema::hasColumn('items', 'secondary_unit_id')) {
                $table->foreignId('secondary_unit_id')->nullable()->after('primary_unit_id')->constrained('units')->nullOnDelete();
            }
            if (!Schema::hasColumn('items', 'conversion_factor')) {
                $table->decimal('conversion_factor', 12, 4)->nullable()->after('secondary_unit_id');
            }
            if (!Schema::hasColumn('items', 'gst_master_id')) {
                $table->foreignId('gst_master_id')->nullable()->after('gst_percentage')->constrained('gst_masters')->nullOnDelete();
            }
            if (!Schema::hasColumn('items', 'gst_classification')) {
                $table->string('gst_classification', 32)->nullable()->after('gst_master_id');
            }
            if (!Schema::hasColumn('items', 'purchase_rate')) {
                $table->decimal('purchase_rate', 12, 2)->nullable()->after('default_unit_price');
            }
            if (!Schema::hasColumn('items', 'selling_rate')) {
                $table->decimal('selling_rate', 12, 2)->nullable()->after('purchase_rate');
            }
            if (!Schema::hasColumn('items', 'opening_stock')) {
                $table->decimal('opening_stock', 12, 2)->default(0)->after('selling_rate');
            }
            if (!Schema::hasColumn('items', 'minimum_stock')) {
                $table->decimal('minimum_stock', 12, 2)->default(0)->after('opening_stock');
            }
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $columns = [
                'primary_unit_id',
                'secondary_unit_id',
                'conversion_factor',
                'gst_master_id',
                'gst_classification',
                'purchase_rate',
                'selling_rate',
                'opening_stock',
                'minimum_stock',
            ];

            foreach (['primary_unit_id', 'secondary_unit_id', 'gst_master_id'] as $fk) {
                if (Schema::hasColumn('items', $fk)) {
                    $table->dropForeign([$fk]);
                }
            }

            $existing = array_values(array_filter($columns, fn ($col) => Schema::hasColumn('items', $col)));
            if (!empty($existing)) {
                $table->dropColumn($existing);
            }
        });
    }
};
