<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('subscriptions') || Schema::hasColumn('subscriptions', 'donor_id')) {
            return;
        }

        Schema::table('subscriptions', function (Blueprint $table) {
            
            $table->foreignId('donor_id')->nullable()->after('id')->constrained('donors')->onDelete('cascade');
        });
    }

    public function down()
    {
        if (! Schema::hasTable('subscriptions') || ! Schema::hasColumn('subscriptions', 'donor_id')) {
            return;
        }

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropForeign(['donor_id']);
            $table->dropColumn('donor_id');
        });
    }
};
