<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('product_variant_sizes', 'unit')) {
            Schema::table('product_variant_sizes', function (Blueprint $table): void {
                $table->string('unit', 20)->default('Pcs')->after('size');
            });
        }

        Schema::table('product_variant_sizes', function (Blueprint $table): void {
            $table->decimal('price', 12, 2)->nullable()->default(null)->change();
        });

        if (! Schema::hasColumn('invoice_items', 'unit')) {
            Schema::table('invoice_items', function (Blueprint $table): void {
                $table->string('unit', 20)->default('Pcs')->after('qty');
            });
        }

        if (! Schema::hasColumn('product_transfer_items', 'unit')) {
            Schema::table('product_transfer_items', function (Blueprint $table): void {
                $table->string('unit', 20)->default('Pcs')->after('qty');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_transfer_items', 'unit')) {
            Schema::table('product_transfer_items', function (Blueprint $table): void {
                $table->dropColumn('unit');
            });
        }

        if (Schema::hasColumn('invoice_items', 'unit')) {
            Schema::table('invoice_items', function (Blueprint $table): void {
                $table->dropColumn('unit');
            });
        }

        if (Schema::hasColumn('product_variant_sizes', 'unit')) {
            Schema::table('product_variant_sizes', function (Blueprint $table): void {
                $table->dropColumn('unit');
            });
        }
    }
};
