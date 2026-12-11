<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('finance_lookups', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // 'expense', 'utang', 'piutang'
            $table->string('name');
            $table->timestamps();
            $table->unique(['type', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_lookups');
    }
};
