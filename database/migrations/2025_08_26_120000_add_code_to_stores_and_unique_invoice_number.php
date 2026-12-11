<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            if (!Schema::hasColumn('stores', 'code')) {
                $table->string('code', 16)->nullable()->after('name');
            }
        });

        // Add unique index/constraint on invoice_number only if it doesn't already exist
        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            // Check both constraints and indexes to be safe
            $constraintExists = DB::selectOne(
                "SELECT 1 FROM information_schema.table_constraints tc\n                 WHERE tc.table_name = 'invoices'\n                 AND tc.constraint_type = 'UNIQUE'\n                 AND tc.constraint_name = 'invoices_invoice_number_unique'"
            );
            $indexExists = DB::selectOne(
                "SELECT 1 FROM pg_indexes\n                 WHERE schemaname = ANY (current_schemas(false))\n                 AND indexname = 'invoices_invoice_number_unique'"
            );

            if (!$constraintExists && !$indexExists) {
                // Ensure the column exists before adding the constraint
                if (Schema::hasColumn('invoices', 'invoice_number')) {
                    // Add as a named unique constraint to match Laravel's default naming
                    DB::statement('ALTER TABLE "invoices" ADD CONSTRAINT "invoices_invoice_number_unique" UNIQUE ("invoice_number")');
                }
            }
        } elseif ($driver === 'mysql') {
            // MySQL stores unique as an index; check information_schema.statistics
            $indexExists = DB::selectOne(
                "SELECT 1 FROM information_schema.statistics\n                 WHERE table_schema = DATABASE()\n                 AND table_name = 'invoices'\n                 AND index_name = 'invoices_invoice_number_unique'\n                 LIMIT 1"
            );
            if (!$indexExists) {
                Schema::table('invoices', function (Blueprint $table) {
                    $table->unique('invoice_number', 'invoices_invoice_number_unique');
                });
            }
        } else {
            // Fallback for other drivers: best-effort guarded creation
            try {
                Schema::table('invoices', function (Blueprint $table) {
                    $table->unique('invoice_number', 'invoices_invoice_number_unique');
                });
            } catch (\Throwable $e) {
                // ignore if already exists
            }
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            // Drop the named unique constraint safely
            DB::statement('ALTER TABLE "invoices" DROP CONSTRAINT IF EXISTS "invoices_invoice_number_unique"');
        } elseif ($driver === 'mysql') {
            // MySQL: drop the unique index by name if present
            try {
                Schema::table('invoices', function (Blueprint $table) {
                    $table->dropUnique('invoices_invoice_number_unique');
                });
            } catch (\Throwable $e) {
                // ignore
            }
        } else {
            // Fallback best-effort
            try {
                Schema::table('invoices', function (Blueprint $table) {
                    $table->dropUnique('invoices_invoice_number_unique');
                });
            } catch (\Throwable $e) {
                // ignore
            }
        }
        Schema::table('stores', function (Blueprint $table) {
            if (Schema::hasColumn('stores', 'code')) {
                $table->dropColumn('code');
            }
        });
    }
};
