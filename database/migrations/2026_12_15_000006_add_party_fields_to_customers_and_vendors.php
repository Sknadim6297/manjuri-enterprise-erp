<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'state')) {
                $table->string('state')->nullable()->after('location');
            }
            if (!Schema::hasColumn('customers', 'state_code')) {
                $table->string('state_code', 4)->nullable()->after('state');
            }
            if (!Schema::hasColumn('customers', 'is_gst_registered')) {
                $table->boolean('is_gst_registered')->default(false)->after('gst_number');
            }
            if (!Schema::hasColumn('customers', 'opening_balance')) {
                $table->decimal('opening_balance', 12, 2)->default(0)->after('is_gst_registered');
            }
        });

        Schema::table('vendors', function (Blueprint $table) {
            if (!Schema::hasColumn('vendors', 'email')) {
                $table->string('email')->nullable()->after('name');
            }
            if (!Schema::hasColumn('vendors', 'state')) {
                $table->string('state')->nullable()->after('location');
            }
            if (!Schema::hasColumn('vendors', 'state_code')) {
                $table->string('state_code', 4)->nullable()->after('state');
            }
            if (!Schema::hasColumn('vendors', 'shipping_address')) {
                $table->text('shipping_address')->nullable()->after('address');
            }
            if (!Schema::hasColumn('vendors', 'is_gst_registered')) {
                $table->boolean('is_gst_registered')->default(false)->after('gst_number');
            }
            if (!Schema::hasColumn('vendors', 'opening_balance')) {
                $table->decimal('opening_balance', 12, 2)->default(0)->after('is_gst_registered');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            foreach (['state', 'state_code', 'is_gst_registered', 'opening_balance'] as $col) {
                if (Schema::hasColumn('customers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('vendors', function (Blueprint $table) {
            foreach (['email', 'state', 'state_code', 'shipping_address', 'is_gst_registered', 'opening_balance'] as $col) {
                if (Schema::hasColumn('vendors', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
