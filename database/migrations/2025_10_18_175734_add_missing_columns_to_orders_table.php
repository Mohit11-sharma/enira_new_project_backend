<?php
// Run: php artisan make:migration add_missing_columns_to_orders_table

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
        Schema::table('orders', function (Blueprint $table) {
            // Add cod_amount column if it doesn't exist
            if (!Schema::hasColumn('orders', 'cod_amount')) {
                $table->decimal('cod_amount', 10, 2)->default(0)->after('discount_amount');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'cod_amount')) {
                $table->dropColumn('cod_amount');
            }
        });
    }
};