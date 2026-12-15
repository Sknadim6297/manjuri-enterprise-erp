<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_bills', function (Blueprint $table) {
            $table->decimal('tax', 12, 2)->default(0)->change();
            $table->decimal('subtotal', 12, 2)->change();
            $table->decimal('total', 12, 2)->change();
            $table->decimal('discount', 12, 2)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_bills', function (Blueprint $table) {
            $table->decimal('tax', 5, 2)->default(0)->change();
            $table->decimal('subtotal', 10, 2)->change();
            $table->decimal('total', 10, 2)->change();
            $table->decimal('discount', 10, 2)->default(0)->change();
        });
    }
};
