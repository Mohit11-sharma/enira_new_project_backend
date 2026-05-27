<?php
// filepath: database/migrations/2024_01_01_000010_create_payments_table.php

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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_id')->unique(); // Our internal payment ID
            $table->foreignId('order_id')->nullable()->constrained('orders')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3)->default('INR');
            $table->enum('status', ['pending', 'processing', 'completed', 'failed', 'cancelled', 'refunded'])->default('pending');
            
            // FIXED: Updated payment_method enum to include razorpay and cod
            $table->enum('payment_method', ['razorpay', 'easybuzz', 'card', 'upi', 'netbanking', 'wallet', 'cod'])->default('razorpay');
            
            // Gateway specific fields - FIXED: Changed default to razorpay
            $table->string('gateway')->default('razorpay');
            $table->string('gateway_payment_id')->nullable(); // Razorpay/EasyBuzz payment ID
            $table->string('gateway_order_id')->nullable(); // Razorpay/EasyBuzz order ID
            $table->string('transaction_id')->nullable(); // Bank transaction ID
            $table->text('gateway_response')->nullable(); // Full gateway response
            
            // Payment details
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_reason')->nullable();
            
            // Refund information
            $table->decimal('refunded_amount', 10, 2)->default(0);
            $table->timestamp('refunded_at')->nullable();
            $table->string('refund_id')->nullable();
            $table->text('refund_reason')->nullable();
            
            $table->timestamps();
            
            $table->index(['order_id', 'status']);
            $table->index(['user_id', 'status']);
            $table->index(['gateway_payment_id']);
            $table->index(['payment_id']);
            $table->index(['status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
