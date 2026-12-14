<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->decimal('catalog_price', 15, 2)->nullable()->after('price');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->date('transaction_date')->nullable()->after('notes');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->date('transaction_date')->nullable();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('pending_payments', function (Blueprint $table) {
            $table->date('transaction_date')->nullable();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('product_transfers', function (Blueprint $table) {
            $table->date('transaction_date')->nullable();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->foreignId('stored_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('stored_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });

        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stored_by');
            $table->dropColumn('stored_at');
        });

        Schema::table('product_transfers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropSoftDeletes();
            $table->dropColumn('transaction_date');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropSoftDeletes();
        });

        Schema::table('pending_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropSoftDeletes();
            $table->dropColumn('transaction_date');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropSoftDeletes();
            $table->dropColumn('transaction_date');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('transaction_date');
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropColumn('catalog_price');
        });
    }
};
