<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('product_transfers', 'payment_status')) {
            Schema::table('product_transfers', function (Blueprint $table): void {
                $table->string('payment_status', 20)->nullable()->after('supplier_name');
            });
        }

        if (! Schema::hasColumn('pending_payments', 'product_transfer_id')) {
            Schema::table('pending_payments', function (Blueprint $table): void {
                $table->foreignId('product_transfer_id')
                    ->nullable()
                    ->after('invoice_id')
                    ->constrained('product_transfers')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pending_payments', 'product_transfer_id')) {
            Schema::table('pending_payments', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('product_transfer_id');
            });
        }

        if (Schema::hasColumn('product_transfers', 'payment_status')) {
            Schema::table('product_transfers', function (Blueprint $table): void {
                $table->dropColumn('payment_status');
            });
        }
    }
};
