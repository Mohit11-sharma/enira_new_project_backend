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
        // Add indexes only when the matching columns exist. Some local databases
        // were created before all donation/payment columns were introduced.
        $this->addIndexIfPossible('donations', ['donor_id'], 'donations_donor_id_index');
        $this->addIndexIfPossible('donations', ['subscription_id'], 'donations_subscription_id_index');
        $this->addIndexIfPossible('donations', ['email', 'phone'], 'donations_email_phone_index');
        $this->addIndexIfPossible('donations', ['cause_code'], 'donations_cause_code_index');
        $this->addIndexIfPossible('donations', ['frequency'], 'donations_frequency_index');
        $this->addIndexIfPossible('donations', ['payment_status', 'created_at'], 'donations_payment_status_created_at_index');
        $this->addIndexIfPossible('donations', ['paid_at'], 'donations_paid_at_index');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->dropIndexIfExists('donations', 'donations_donor_id_index');
        $this->dropIndexIfExists('donations', 'donations_subscription_id_index');
        $this->dropIndexIfExists('donations', 'donations_email_phone_index');
        $this->dropIndexIfExists('donations', 'donations_cause_code_index');
        $this->dropIndexIfExists('donations', 'donations_frequency_index');
        $this->dropIndexIfExists('donations', 'donations_payment_status_created_at_index');
        $this->dropIndexIfExists('donations', 'donations_paid_at_index');
    }

    private function addIndexIfPossible(string $tableName, array $columns, string $indexName): void
    {
        foreach ($columns as $column) {
            if (! Schema::hasColumn($tableName, $column)) {
                return;
            }
        }

        if (Schema::hasIndex($tableName, $indexName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {
            $table->index($columns, $indexName);
        });
    }

    private function dropIndexIfExists(string $tableName, string $indexName): void
    {
        if (! Schema::hasIndex($tableName, $indexName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($indexName) {
            $table->dropIndex($indexName);
        });
    }
};
