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
        Schema::create('donors', function (Blueprint $table) {
            $table->id();
            $table->string('unique_id')->unique(); // A1, A2, B1, etc.
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone');
            $table->text('address')->nullable();
            $table->string('pan')->nullable();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->json('causes')->nullable(); // Store causes with amounts
            $table->integer('donation_count')->default(0);
            $table->timestamp('first_donation_at')->nullable();
            $table->timestamp('last_donation_at')->nullable();
            $table->timestamps();
            
            // Add indexes for better performance
            $table->index('unique_id');
            $table->index('email');
            $table->index('name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('donors');
    }
};