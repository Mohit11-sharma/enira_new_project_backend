<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('document_requests', function (Blueprint $table) {
            // Only add if column doesn't exist
            if (!Schema::hasColumn('document_requests', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('status');
            }
            
            if (!Schema::hasColumn('document_requests', 'approved_by')) {
                $table->unsignedBigInteger('approved_by')->nullable()->after('approved_at');
            }
        });
    }

    public function down()
    {
        Schema::table('document_requests', function (Blueprint $table) {
            if (Schema::hasColumn('document_requests', 'approved_at')) {
                $table->dropColumn('approved_at');
            }
            
            if (Schema::hasColumn('document_requests', 'approved_by')) {
                $table->dropColumn('approved_by');
            }
        });
    }
};