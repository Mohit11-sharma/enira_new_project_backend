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
        $this->addColumnIfMissing('razorpay_order_id', fn (Blueprint $table) => $table->string('razorpay_order_id')->nullable()->unique());
        $this->addColumnIfMissing('razorpay_payment_id', fn (Blueprint $table) => $table->string('razorpay_payment_id')->nullable()->unique());
        $this->addColumnIfMissing('razorpay_subscription_id', fn (Blueprint $table) => $table->string('razorpay_subscription_id')->nullable());
        $this->addColumnIfMissing('payment_status', fn (Blueprint $table) => $table->enum('payment_status', ['pending', 'initiated', 'completed', 'failed', 'refunded'])->default('pending'));
        $this->addColumnIfMissing('payment_method', fn (Blueprint $table) => $table->string('payment_method')->nullable());
        $this->addColumnIfMissing('cause', fn (Blueprint $table) => $table->string('cause')->nullable());
        $this->addColumnIfMissing('cause_code', fn (Blueprint $table) => $table->string('cause_code')->nullable());
        $this->addColumnIfMissing('email', fn (Blueprint $table) => $table->string('email')->nullable());
        $this->addColumnIfMissing('frequency', fn (Blueprint $table) => $table->string('frequency')->default('one-time'));
        $this->addColumnIfMissing('want_80g', fn (Blueprint $table) => $table->boolean('want_80g')->default(false));
        $this->addColumnIfMissing('paid_at', fn (Blueprint $table) => $table->timestamp('paid_at')->nullable());
        $this->addColumnIfMissing('subscription_id', fn (Blueprint $table) => $table->string('subscription_id')->nullable()->comment('Foreign key to subscriptions table'));

        $this->addIndexIfPossible('razorpay_subscription_id');
        $this->addIndexIfPossible('payment_status');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->dropColumn([
                'razorpay_order_id',
                'razorpay_payment_id',
                'razorpay_subscription_id',
                'payment_status',
                'payment_method',
                'cause',
                'cause_code',
                'email',
                'frequency',
                'want_80g',
                'paid_at',
                'subscription_id'
            ]);
        });
    }

    private function addColumnIfMissing(string $column, callable $definition): void
    {
        if (Schema::hasColumn('donations', $column)) {
            return;
        }

        Schema::table('donations', function (Blueprint $table) use ($definition) {
            $definition($table);
        });
    }

    private function addIndexIfPossible(string $column): void
    {
        try {
            Schema::table('donations', function (Blueprint $table) use ($column) {
                $table->index($column);
            });
        } catch (\Throwable $e) {
            // Existing imported databases may already have these indexes.
        }
    }
};
