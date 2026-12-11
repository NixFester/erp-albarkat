<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->boolean('is_stored')->default(false)->after('user_id');
        });

        // Set is_stored to true for all existing non-cash payments
        // We can do this with a raw query or Eloquent update
        try {
            \Illuminate\Support\Facades\DB::table('invoice_payments')
                ->where('payment_method_id', '!=', 1) // 1 is Cash in seeder
                ->update(['is_stored' => true]);
        } catch (\Throwable $e) {
            // Ignore error if run in a different order
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->dropColumn('is_stored');
        });
    }
};
