<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('product_transfers', function (Blueprint $table) {
            $table->string('destination_type')->default('store')->after('type'); // 'store' or 'customer'
            $table->string('customer_name')->nullable()->after('to_store_id');
            $table->string('customer_phone')->nullable()->after('customer_name');
            $table->text('customer_address')->nullable()->after('customer_phone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_transfers', function (Blueprint $table) {
            $table->dropColumn([
                'destination_type',
                'customer_name',
                'customer_phone',
                'customer_address'
            ]);
        });
    }
};
