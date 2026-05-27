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
        // Reflected in the create_payments_table migration for SQLite compatibility.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No-op: changing columns on SQLite requires DBAL in Laravel 10.
    }
};
