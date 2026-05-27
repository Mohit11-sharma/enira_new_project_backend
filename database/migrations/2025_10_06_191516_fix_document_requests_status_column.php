<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // Reflected in the create_document_requests_table migration for SQLite compatibility.
    }

    public function down()
    {
        // No-op: changing columns on SQLite requires DBAL in Laravel 10.
    }
};
