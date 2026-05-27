<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        // Check if table already exists
        if (!Schema::hasTable('coupon_usages')) {
            Schema::create('coupon_usages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('coupon_id');
                $table->unsignedBigInteger('user_id');
                $table->decimal('order_amount', 10, 2);
                $table->decimal('discount_amount', 10, 2);
                $table->json('order_details')->nullable();
                $table->timestamps();

                $table->foreign('coupon_id')->references('id')->on('coupons')->onDelete('cascade');
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->index(['coupon_id', 'user_id']);
            });
        } else {
            // Table exists, check and add missing foreign keys
            Schema::table('coupon_usages', function (Blueprint $table) {
                // Check if foreign keys exist by querying information_schema
                $couponFkExists = DB::select("
                    SELECT COUNT(*) as count 
                    FROM information_schema.KEY_COLUMN_USAGE 
                    WHERE TABLE_SCHEMA = ? 
                    AND TABLE_NAME = 'coupon_usages' 
                    AND COLUMN_NAME = 'coupon_id' 
                    AND REFERENCED_TABLE_NAME = 'coupons'
                ", [env('DB_DATABASE')]);

                $userFkExists = DB::select("
                    SELECT COUNT(*) as count 
                    FROM information_schema.KEY_COLUMN_USAGE 
                    WHERE TABLE_SCHEMA = ? 
                    AND TABLE_NAME = 'coupon_usages' 
                    AND COLUMN_NAME = 'user_id' 
                    AND REFERENCED_TABLE_NAME = 'users'
                ", [env('DB_DATABASE')]);

                // Add foreign keys only if they don't exist
                if ($couponFkExists[0]->count == 0) {
                    try {
                        $table->foreign('coupon_id')->references('id')->on('coupons')->onDelete('cascade');
                    } catch (Exception $e) {
                        // Foreign key might already exist with different name
                    }
                }

                if ($userFkExists[0]->count == 0) {
                    try {
                        $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                    } catch (Exception $e) {
                        // Foreign key might already exist with different name
                    }
                }

                // Add index (will be ignored if already exists)
                try {
                    $table->index(['coupon_id', 'user_id']);
                } catch (Exception $e) {
                    // Index might already exist
                }
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('coupon_usages');
    }
};