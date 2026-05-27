<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('original_price', 10, 2)->nullable()->after('price');
            $table->decimal('discount_percentage', 5, 2)->nullable()->after('original_price');
            $table->datetime('discount_starts_at')->nullable()->after('discount_percentage');
            $table->datetime('discount_ends_at')->nullable()->after('discount_starts_at');
            $table->boolean('is_on_sale')->default(false)->after('discount_ends_at');
        });
    }

    public function down()
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'original_price',
                'discount_percentage', 
                'discount_starts_at',
                'discount_ends_at',
                'is_on_sale'
            ]);
        });
    }
};