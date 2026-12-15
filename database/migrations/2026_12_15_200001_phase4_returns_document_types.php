<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('invoices', 'document_type')) {
                $table->string('document_type', 32)->default('tax_invoice')->after('invoice_number');
            }
            if (! Schema::hasColumn('invoices', 'original_invoice_id')) {
                $table->unsignedBigInteger('original_invoice_id')->nullable()->after('customer_id');
                $table->foreign('original_invoice_id')->references('id')->on('invoices')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoices', 'return_of_invoice_id')) {
                $table->unsignedBigInteger('return_of_invoice_id')->nullable()->after('original_invoice_id');
                $table->foreign('return_of_invoice_id')->references('id')->on('invoices')->nullOnDelete();
            }
        });

        if (! Schema::hasTable('credit_note_items')) {
            Schema::create('credit_note_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('invoice_id');
                $table->unsignedBigInteger('invoice_product_item_id');
                $table->decimal('quantity_returned', 12, 3);
                $table->timestamps();

                $table->foreign('invoice_id')->references('id')->on('invoices')->cascadeOnDelete();
                $table->foreign('invoice_product_item_id')->references('id')->on('invoice_product_items')->cascadeOnDelete();
                $table->index(['invoice_product_item_id']);
            });
        }

        Schema::table('purchase_bills', function (Blueprint $table) {
            if (! Schema::hasColumn('purchase_bills', 'document_type')) {
                $table->string('document_type', 32)->default('tax_invoice')->after('po_number');
            }
            if (! Schema::hasColumn('purchase_bills', 'original_purchase_bill_id')) {
                $table->unsignedBigInteger('original_purchase_bill_id')->nullable()->after('vendor_id');
                $table->foreign('original_purchase_bill_id')->references('id')->on('purchase_bills')->nullOnDelete();
            }
            if (! Schema::hasColumn('purchase_bills', 'return_of_purchase_bill_id')) {
                $table->unsignedBigInteger('return_of_purchase_bill_id')->nullable()->after('original_purchase_bill_id');
                $table->foreign('return_of_purchase_bill_id')->references('id')->on('purchase_bills')->nullOnDelete();
            }
        });

        if (! Schema::hasTable('purchase_return_items')) {
            Schema::create('purchase_return_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('purchase_bill_id');
                $table->unsignedBigInteger('purchase_bill_item_id');
                $table->decimal('quantity_returned', 12, 3);
                $table->timestamps();

                $table->foreign('purchase_bill_id')->references('id')->on('purchase_bills')->cascadeOnDelete();
                $table->foreign('purchase_bill_item_id')->references('id')->on('purchase_bill_items')->cascadeOnDelete();
                $table->index(['purchase_bill_item_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_items');
        Schema::dropIfExists('credit_note_items');

        Schema::table('purchase_bills', function (Blueprint $table) {
            if (Schema::hasColumn('purchase_bills', 'return_of_purchase_bill_id')) {
                $table->dropForeign(['return_of_purchase_bill_id']);
                $table->dropColumn('return_of_purchase_bill_id');
            }
            if (Schema::hasColumn('purchase_bills', 'original_purchase_bill_id')) {
                $table->dropForeign(['original_purchase_bill_id']);
                $table->dropColumn('original_purchase_bill_id');
            }
            if (Schema::hasColumn('purchase_bills', 'document_type')) {
                $table->dropColumn('document_type');
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            if (Schema::hasColumn('invoices', 'return_of_invoice_id')) {
                $table->dropForeign(['return_of_invoice_id']);
                $table->dropColumn('return_of_invoice_id');
            }
            if (Schema::hasColumn('invoices', 'original_invoice_id')) {
                $table->dropForeign(['original_invoice_id']);
                $table->dropColumn('original_invoice_id');
            }
            if (Schema::hasColumn('invoices', 'document_type')) {
                $table->dropColumn('document_type');
            }
        });
    }
};