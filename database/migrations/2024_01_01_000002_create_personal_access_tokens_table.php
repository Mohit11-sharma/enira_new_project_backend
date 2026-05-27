<?php
// filepath: c:\Users\Sunny\Desktop\ngo\server\database\migrations\2024_01_01_000002_create_personal_access_tokens_table.php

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
        if (Schema::hasTable('personal_access_tokens')) {
            return;
        }

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable'); // This already creates index on tokenable_type, tokenable_id
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            
            // Only add indexes that don't already exist
            // morphs() already creates: personal_access_tokens_tokenable_type_tokenable_id_index
            $table->index('last_used_at');
            $table->index('expires_at');
            $table->index('name'); // Useful for filtering tokens by name
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The Sanctum package migration owns this table in local installs.
    }
};
