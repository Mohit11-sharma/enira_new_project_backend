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
        try {
            Schema::table('donors', function (Blueprint $table) {
                $table->dropUnique(['email']);
            });
        } catch (\Throwable $e) {
            // Existing databases may already have this unique key removed.
        }

        try {
            Schema::table('donors', function (Blueprint $table) {
                $table->index('email');
            });
        } catch (\Throwable $e) {
            // Existing databases may already have this normal index.
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        try {
            Schema::table('donors', function (Blueprint $table) {
                $table->dropIndex(['email']);
            });
        } catch (\Throwable $e) {
            // Existing databases may not have this normal index.
        }

        try {
            Schema::table('donors', function (Blueprint $table) {
                $table->unique('email');
            });
        } catch (\Throwable $e) {
            // Existing databases may already have this unique key.
        }
    }
};
