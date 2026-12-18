<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_adjustments', function (Blueprint $table) {
            if (! Schema::hasColumn('stock_adjustments', 'previous_quantity')) {
                $table->decimal('previous_quantity', 12, 3)->nullable();
            }
            if (! Schema::hasColumn('stock_adjustments', 'new_quantity')) {
                $table->decimal('new_quantity', 12, 3)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('stock_adjustments', function (Blueprint $table) {
            if (Schema::hasColumn('stock_adjustments', 'previous_quantity')) {
                $table->dropColumn('previous_quantity');
            }
            if (Schema::hasColumn('stock_adjustments', 'new_quantity')) {
                $table->dropColumn('new_quantity');
            }
        });
    }
};