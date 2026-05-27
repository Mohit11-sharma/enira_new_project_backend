<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('donations', 'cause')) {
            return;
        }

        Schema::table('donations', function (Blueprint $table) {
            $table->string('cause')->nullable()->after('address');
        });
    }

    public function down()
    {
        if (! Schema::hasColumn('donations', 'cause')) {
            return;
        }

        Schema::table('donations', function (Blueprint $table) {
            $table->dropColumn('cause');
        });
    }
};
