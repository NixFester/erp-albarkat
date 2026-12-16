<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('product_transfer_items', 'unit_price')) {
            Schema::table('product_transfer_items', function (Blueprint $table) {
                $table->decimal('unit_price', 15, 2)->nullable()->after('unit');
            });
        }

        if (! Schema::hasColumn('expenses', 'product_transfer_id')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->unsignedBigInteger('product_transfer_id')->nullable()->after('user_id');
                $table->index('product_transfer_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('expenses', 'product_transfer_id')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->dropIndex(['product_transfer_id']);
                $table->dropColumn('product_transfer_id');
            });
        }

        if (Schema::hasColumn('product_transfer_items', 'unit_price')) {
            Schema::table('product_transfer_items', function (Blueprint $table) {
                $table->dropColumn('unit_price');
            });
        }
    }
};
