<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->unsignedBigInteger('description_lookup_id')->nullable()->after('user_id');
            $table->foreign('description_lookup_id')->references('id')->on('finance_lookups')->onDelete('set null');
        });

        Schema::table('pending_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('description_lookup_id')->nullable()->after('invoice_id');
            $table->foreign('description_lookup_id')->references('id')->on('finance_lookups')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['description_lookup_id']);
            $table->dropColumn('description_lookup_id');
        });

        Schema::table('pending_payments', function (Blueprint $table) {
            $table->dropForeign(['description_lookup_id']);
            $table->dropColumn('description_lookup_id');
        });
    }
};
