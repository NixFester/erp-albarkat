<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Optional supplier name for incoming transfers (pembelian barang).
        Schema::table('product_transfers', function (Blueprint $table) {
            $table->string('supplier_name')->nullable();
        });

        // A transfer-in can have several payments (termin), each just a link to an
        // invoice/receipt kept outside this system.
        Schema::create('product_transfer_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_transfer_id')->constrained()->cascadeOnDelete();
            $table->text('link');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_transfer_payments');

        Schema::table('product_transfers', function (Blueprint $table) {
            $table->dropColumn('supplier_name');
        });
    }
};
