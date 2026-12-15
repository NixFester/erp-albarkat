<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_transfer_payments', function (Blueprint $table): void {
            $table->text('link')->nullable()->change();
        });

        if (! Schema::hasColumn('product_transfer_payments', 'payment_method_id')) {
            Schema::table('product_transfer_payments', function (Blueprint $table): void {
                $table->foreignId('payment_method_id')
                    ->nullable()
                    ->after('product_transfer_id')
                    ->constrained('payment_methods')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('product_transfer_payments', 'amount')) {
            Schema::table('product_transfer_payments', function (Blueprint $table): void {
                $table->decimal('amount', 15, 2)->nullable()->after('payment_method_id');
            });
        }

        if (! Schema::hasColumn('product_transfer_payments', 'notes')) {
            Schema::table('product_transfer_payments', function (Blueprint $table): void {
                $table->string('notes', 500)->nullable()->after('link');
            });
        }
    }

    public function down(): void
    {
        Schema::table('product_transfer_payments', function (Blueprint $table): void {
            if (Schema::hasColumn('product_transfer_payments', 'notes')) {
                $table->dropColumn('notes');
            }
            if (Schema::hasColumn('product_transfer_payments', 'amount')) {
                $table->dropColumn('amount');
            }
            if (Schema::hasColumn('product_transfer_payments', 'payment_method_id')) {
                $table->dropConstrainedForeignId('payment_method_id');
            }
        });
    }
};
