<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('invoices', 'financial_year')) {
                $table->string('financial_year', 9)->nullable()->after('invoice_date')->index();
            }
            if (! Schema::hasColumn('invoices', 'customer_gstin')) {
                $table->string('customer_gstin', 20)->nullable()->after('customer_id');
            }
            if (! Schema::hasColumn('invoices', 'billing_address')) {
                $table->text('billing_address')->nullable();
            }
            if (! Schema::hasColumn('invoices', 'shipping_address')) {
                $table->text('shipping_address')->nullable();
            }
            if (! Schema::hasColumn('invoices', 'customer_state')) {
                $table->string('customer_state', 100)->nullable();
            }
            if (! Schema::hasColumn('invoices', 'customer_state_code')) {
                $table->string('customer_state_code', 4)->nullable();
            }
            if (! Schema::hasColumn('invoices', 'place_of_supply')) {
                $table->string('place_of_supply', 100)->nullable();
            }
            if (! Schema::hasColumn('invoices', 'place_of_supply_code')) {
                $table->string('place_of_supply_code', 4)->nullable();
            }
            if (! Schema::hasColumn('invoices', 'supply_type')) {
                $table->string('supply_type', 10)->nullable(); // intra|inter
            }
            if (! Schema::hasColumn('invoices', 'payment_terms')) {
                $table->string('payment_terms', 100)->nullable();
            }
            if (! Schema::hasColumn('invoices', 'payment_mode')) {
                $table->string('payment_mode', 50)->nullable();
            }
            if (! Schema::hasColumn('invoices', 'reference_number')) {
                $table->string('reference_number', 100)->nullable();
            }
            if (! Schema::hasColumn('invoices', 'delivery_details')) {
                $table->text('delivery_details')->nullable();
            }
            if (! Schema::hasColumn('invoices', 'igst_percentage')) {
                $table->decimal('igst_percentage', 8, 3)->default(0);
            }
            if (! Schema::hasColumn('invoices', 'cgst_amount')) {
                $table->decimal('cgst_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoices', 'sgst_amount')) {
                $table->decimal('sgst_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoices', 'igst_amount')) {
                $table->decimal('igst_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoices', 'total_gst')) {
                $table->decimal('total_gst', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoices', 'taxable_amount')) {
                $table->decimal('taxable_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoices', 'exempted_amount')) {
                $table->decimal('exempted_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoices', 'gross_subtotal')) {
                $table->decimal('gross_subtotal', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoices', 'round_off')) {
                $table->decimal('round_off', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoices', 'status')) {
                $table->string('status', 20)->default('confirmed')->index();
            }
            if (! Schema::hasColumn('invoices', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable();
            }
            if (! Schema::hasColumn('invoices', 'is_gst_document')) {
                $table->boolean('is_gst_document')->default(true);
            }
        });

        // FY-wise unique invoice numbers (soft uniqueness via composite unique when possible)
        Schema::table('invoices', function (Blueprint $table) {
            try {
                $table->unique(['financial_year', 'invoice_number'], 'invoices_fy_number_unique');
            } catch (\Throwable $e) {
                // Index may already exist or invoice_number still globally unique — keep additive.
            }
        });

        Schema::table('invoice_product_items', function (Blueprint $table) {
            if (! Schema::hasColumn('invoice_product_items', 'item_id')) {
                $table->unsignedBigInteger('item_id')->nullable()->after('stock_id');
            }
            if (! Schema::hasColumn('invoice_product_items', 'unit_id')) {
                $table->unsignedBigInteger('unit_id')->nullable()->after('item_id');
            }
            if (! Schema::hasColumn('invoice_product_items', 'product_name')) {
                $table->string('product_name')->nullable();
            }
            if (! Schema::hasColumn('invoice_product_items', 'unit_name')) {
                $table->string('unit_name', 50)->nullable();
            }
            if (! Schema::hasColumn('invoice_product_items', 'gst_classification')) {
                $table->string('gst_classification', 30)->nullable();
            }
            if (! Schema::hasColumn('invoice_product_items', 'gst_rate')) {
                $table->decimal('gst_rate', 8, 3)->default(0);
            }
            if (! Schema::hasColumn('invoice_product_items', 'cgst_rate')) {
                $table->decimal('cgst_rate', 8, 3)->default(0);
            }
            if (! Schema::hasColumn('invoice_product_items', 'sgst_rate')) {
                $table->decimal('sgst_rate', 8, 3)->default(0);
            }
            if (! Schema::hasColumn('invoice_product_items', 'igst_rate')) {
                $table->decimal('igst_rate', 8, 3)->default(0);
            }
            if (! Schema::hasColumn('invoice_product_items', 'gross_amount')) {
                $table->decimal('gross_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoice_product_items', 'taxable_amount')) {
                $table->decimal('taxable_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoice_product_items', 'cgst_amount')) {
                $table->decimal('cgst_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoice_product_items', 'sgst_amount')) {
                $table->decimal('sgst_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoice_product_items', 'igst_amount')) {
                $table->decimal('igst_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoice_product_items', 'total_gst')) {
                $table->decimal('total_gst', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('invoice_product_items', 'gst_master_id')) {
                $table->unsignedBigInteger('gst_master_id')->nullable();
            }
        });

        Schema::table('purchase_bills', function (Blueprint $table) {
            if (! Schema::hasColumn('purchase_bills', 'supplier_invoice_number')) {
                $table->string('supplier_invoice_number', 100)->nullable()->after('po_number');
            }
            if (! Schema::hasColumn('purchase_bills', 'supplier_invoice_date')) {
                $table->date('supplier_invoice_date')->nullable();
            }
            if (! Schema::hasColumn('purchase_bills', 'vendor_gstin')) {
                $table->string('vendor_gstin', 20)->nullable();
            }
            if (! Schema::hasColumn('purchase_bills', 'vendor_state')) {
                $table->string('vendor_state', 100)->nullable();
            }
            if (! Schema::hasColumn('purchase_bills', 'vendor_state_code')) {
                $table->string('vendor_state_code', 4)->nullable();
            }
            if (! Schema::hasColumn('purchase_bills', 'place_of_supply')) {
                $table->string('place_of_supply', 100)->nullable();
            }
            if (! Schema::hasColumn('purchase_bills', 'place_of_supply_code')) {
                $table->string('place_of_supply_code', 4)->nullable();
            }
            if (! Schema::hasColumn('purchase_bills', 'supply_type')) {
                $table->string('supply_type', 10)->nullable();
            }
            if (! Schema::hasColumn('purchase_bills', 'taxable_amount')) {
                $table->decimal('taxable_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('purchase_bills', 'exempted_amount')) {
                $table->decimal('exempted_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('purchase_bills', 'gross_subtotal')) {
                $table->decimal('gross_subtotal', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('purchase_bills', 'total_gst')) {
                $table->decimal('total_gst', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('purchase_bills', 'supplier_tax_mismatch')) {
                $table->boolean('supplier_tax_mismatch')->default(false);
            }
            if (! Schema::hasColumn('purchase_bills', 'itc_eligible')) {
                $table->boolean('itc_eligible')->default(false);
            }
            if (! Schema::hasColumn('purchase_bills', 'is_gst_document')) {
                $table->boolean('is_gst_document')->default(true);
            }
            if (! Schema::hasColumn('purchase_bills', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable();
            }
        });

        try {
            Schema::table('purchase_bills', function (Blueprint $table) {
                $table->unique(['vendor_id', 'supplier_invoice_number'], 'purchase_vendor_supplier_invoice_unique');
            });
        } catch (\Throwable $e) {
            // nullable duplicates / existing index — additive best-effort
        }

        Schema::table('purchase_bill_items', function (Blueprint $table) {
            if (! Schema::hasColumn('purchase_bill_items', 'unit_id')) {
                $table->unsignedBigInteger('unit_id')->nullable()->after('item_id');
            }
            if (! Schema::hasColumn('purchase_bill_items', 'category_id')) {
                $table->unsignedBigInteger('category_id')->nullable();
            }
            if (! Schema::hasColumn('purchase_bill_items', 'product_name')) {
                $table->string('product_name')->nullable();
            }
            if (! Schema::hasColumn('purchase_bill_items', 'unit_name')) {
                $table->string('unit_name', 50)->nullable();
            }
            if (! Schema::hasColumn('purchase_bill_items', 'gst_classification')) {
                $table->string('gst_classification', 30)->nullable();
            }
            if (! Schema::hasColumn('purchase_bill_items', 'gst_rate')) {
                $table->decimal('gst_rate', 8, 3)->default(0);
            }
            if (! Schema::hasColumn('purchase_bill_items', 'cgst_rate')) {
                $table->decimal('cgst_rate', 8, 3)->default(0);
            }
            if (! Schema::hasColumn('purchase_bill_items', 'sgst_rate')) {
                $table->decimal('sgst_rate', 8, 3)->default(0);
            }
            if (! Schema::hasColumn('purchase_bill_items', 'igst_rate')) {
                $table->decimal('igst_rate', 8, 3)->default(0);
            }
            if (! Schema::hasColumn('purchase_bill_items', 'gross_amount')) {
                $table->decimal('gross_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('purchase_bill_items', 'discount_amount')) {
                $table->decimal('discount_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('purchase_bill_items', 'taxable_amount')) {
                $table->decimal('taxable_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('purchase_bill_items', 'cgst_amount')) {
                $table->decimal('cgst_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('purchase_bill_items', 'sgst_amount')) {
                $table->decimal('sgst_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('purchase_bill_items', 'igst_amount')) {
                $table->decimal('igst_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('purchase_bill_items', 'total_gst')) {
                $table->decimal('total_gst', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('purchase_bill_items', 'gst_master_id')) {
                $table->unsignedBigInteger('gst_master_id')->nullable();
            }
        });

        Schema::table('stocks', function (Blueprint $table) {
            if (! Schema::hasColumn('stocks', 'unit_id')) {
                $table->unsignedBigInteger('unit_id')->nullable()->after('item_id')->index();
            }
            if (! Schema::hasColumn('stocks', 'opening_stock')) {
                $table->decimal('opening_stock', 12, 3)->default(0);
            }
            if (! Schema::hasColumn('stocks', 'total_in')) {
                $table->decimal('total_in', 12, 3)->default(0);
            }
            if (! Schema::hasColumn('stocks', 'total_out')) {
                $table->decimal('total_out', 12, 3)->default(0);
            }
        });

        try {
            Schema::table('stocks', function (Blueprint $table) {
                $table->unique(['item_id', 'unit_id'], 'stocks_item_unit_unique');
            });
        } catch (\Throwable $e) {
            // may fail if duplicates exist
        }

        Schema::table('stock_movements', function (Blueprint $table) {
            if (! Schema::hasColumn('stock_movements', 'unit_id')) {
                $table->unsignedBigInteger('unit_id')->nullable()->after('stock_id');
            }
            if (! Schema::hasColumn('stock_movements', 'unit_name')) {
                $table->string('unit_name', 50)->nullable();
            }
            if (! Schema::hasColumn('stock_movements', 'direction')) {
                $table->string('direction', 10)->nullable(); // in|out
            }
            if (! Schema::hasColumn('stock_movements', 'conversion_factor_snapshot')) {
                $table->decimal('conversion_factor_snapshot', 12, 4)->nullable();
            }
        });

        if (! Schema::hasTable('stock_adjustments')) {
            Schema::create('stock_adjustments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stock_id')->constrained('stocks')->cascadeOnDelete();
                $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
                $table->unsignedBigInteger('unit_id')->nullable();
                $table->decimal('quantity', 12, 3);
                $table->string('direction', 10); // in|out
                $table->date('adjustment_date');
                $table->string('reason');
                $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');
    }
};
