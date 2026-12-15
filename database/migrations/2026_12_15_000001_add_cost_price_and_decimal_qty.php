<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('product_variant_sizes', 'cost_price')) {
            Schema::table('product_variant_sizes', function (Blueprint $table): void {
                $table->decimal('cost_price', 12, 2)->nullable()->after('price');
            });
        }

        if (! Schema::hasColumn('invoice_items', 'cost_price')) {
            Schema::table('invoice_items', function (Blueprint $table): void {
                $table->decimal('cost_price', 12, 2)->nullable()->after('catalog_price');
            });
        }

        Schema::table('invoice_items', function (Blueprint $table): void {
            $table->decimal('qty', 10, 2)->change();
        });

        Schema::table('inventories', function (Blueprint $table): void {
            $table->decimal('qty', 10, 2)->default(0)->change();
        });

        Schema::table('product_transfer_items', function (Blueprint $table): void {
            $table->decimal('qty', 10, 2)->change();
            if (Schema::hasColumn('product_transfer_items', 'returned_qty')) {
                $table->decimal('returned_qty', 10, 2)->default(0)->change();
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_transfer_items', function (Blueprint $table): void {
            $table->integer('qty')->change();
            if (Schema::hasColumn('product_transfer_items', 'returned_qty')) {
                $table->integer('returned_qty')->default(0)->change();
            }
        });

        Schema::table('inventories', function (Blueprint $table): void {
            $table->integer('qty')->default(0)->change();
        });

        Schema::table('invoice_items', function (Blueprint $table): void {
            $table->integer('qty')->change();
            if (Schema::hasColumn('invoice_items', 'cost_price')) {
                $table->dropColumn('cost_price');
            }
        });

        if (Schema::hasColumn('product_variant_sizes', 'cost_price')) {
            Schema::table('product_variant_sizes', function (Blueprint $table): void {
                $table->dropColumn('cost_price');
            });
        }
    }
};
