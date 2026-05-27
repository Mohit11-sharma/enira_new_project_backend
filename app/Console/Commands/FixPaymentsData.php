<?php
// filepath: app/Console/Commands/FixPaymentsData.php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Payment;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

class FixPaymentsData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'payments:fix 
                            {--dry-run : Run without making changes}
                            {--force : Skip confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fix payment data after migration to match new enum values';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $dryRun = $this->option('dry-run');
        $force = $this->option('force');

        $this->info('===========================================');
        $this->info('Payment Data Fix Utility');
        $this->info('===========================================');
        $this->newLine();

        if ($dryRun) {
            $this->warn('🔍 DRY RUN MODE - No changes will be made');
            $this->newLine();
        }

        // Check if payments table exists
        if (!DB::getSchemaBuilder()->hasTable('payments')) {
            $this->error('❌ Payments table does not exist!');
            return Command::FAILURE;
        }

        // Get stats
        $totalPayments = Payment::count();
        $this->info("📊 Total payments in database: {$totalPayments}");
        $this->newLine();

        if ($totalPayments === 0) {
            $this->info('✅ No payments to fix.');
            return Command::SUCCESS;
        }

        // Show current payment method distribution
        $this->info('Current Payment Method Distribution:');
        $distribution = DB::table('payments')
            ->select('payment_method', DB::raw('count(*) as count'))
            ->groupBy('payment_method')
            ->get();

        $table = [];
        foreach ($distribution as $row) {
            $table[] = [$row->payment_method, $row->count];
        }
        $this->table(['Payment Method', 'Count'], $table);
        $this->newLine();

        // Confirm before proceeding
        if (!$force && !$dryRun) {
            if (!$this->confirm('Do you want to proceed with fixing payment data?')) {
                $this->info('Operation cancelled.');
                return Command::SUCCESS;
            }
            $this->newLine();
        }

        $fixedCount = 0;
        $errorCount = 0;

        // Fix COD payments
        $this->info('🔧 Fixing COD payments...');
        $codCount = $this->fixCODPayments($dryRun);
        $fixedCount += $codCount;
        $this->info("   Fixed {$codCount} COD payments");
        $this->newLine();

        // Fix Razorpay payments
        $this->info('🔧 Fixing Razorpay payments...');
        $razorpayCount = $this->fixRazorpayPayments($dryRun);
        $fixedCount += $razorpayCount;
        $this->info("   Fixed {$razorpayCount} Razorpay payments");
        $this->newLine();

        // Fix orphaned payments
        $this->info('🔧 Checking for invalid payment methods...');
        $invalidCount = $this->checkInvalidPayments();
        if ($invalidCount > 0) {
            $this->warn("   Found {$invalidCount} payments with invalid payment methods");
            $this->warn("   Please review these manually");
        } else {
            $this->info("   No invalid payments found ✅");
        }
        $this->newLine();

        // Sync order payment statuses
        $this->info('🔧 Syncing order payment statuses...');
        $syncedCount = $this->syncOrderPaymentStatuses($dryRun);
        $this->info("   Synced {$syncedCount} orders");
        $this->newLine();

        // Show final stats
        $this->info('===========================================');
        $this->info('Summary');
        $this->info('===========================================');
        $this->info("✅ Total payments fixed: {$fixedCount}");
        $this->info("⚠️  Payments with errors: {$errorCount}");
        $this->info("🔄 Orders synced: {$syncedCount}");
        
        if ($dryRun) {
            $this->newLine();
            $this->warn('🔍 This was a DRY RUN - no changes were made');
            $this->info('Run without --dry-run to apply changes');
        }

        return Command::SUCCESS;
    }

    /**
     * Fix COD payments
     */
    private function fixCODPayments(bool $dryRun): int
    {
        $query = DB::table('payments')
            ->where(function($q) {
                $q->where('gateway', 'cod')
                  ->orWhere('gateway_response', 'LIKE', '%Cash on Delivery%')
                  ->orWhere('gateway_response', 'LIKE', '%COD%');
            });

        $count = $query->count();

        if (!$dryRun && $count > 0) {
            $query->update([
                'payment_method' => 'cod',
                'gateway' => 'cod',
                'updated_at' => now()
            ]);
        }

        return $count;
    }

    /**
     * Fix Razorpay payments
     */
    private function fixRazorpayPayments(bool $dryRun): int
    {
        $query = DB::table('payments')
            ->where(function($q) {
                $q->where('gateway_order_id', 'LIKE', 'order_%')
                  ->orWhere('gateway_payment_id', 'LIKE', 'pay_%')
                  ->orWhere('gateway', 'razorpay');
            });

        $count = $query->count();

        if (!$dryRun && $count > 0) {
            $query->update([
                'payment_method' => 'razorpay',
                'gateway' => 'razorpay',
                'updated_at' => now()
            ]);
        }

        return $count;
    }

    /**
     * Check for invalid payment methods
     */
    private function checkInvalidPayments(): int
    {
        $validMethods = ['razorpay', 'easybuzz', 'card', 'upi', 'netbanking', 'wallet', 'cod'];
        
        $invalidPayments = DB::table('payments')
            ->whereNotIn('payment_method', $validMethods)
            ->get();

        if ($invalidPayments->count() > 0) {
            $this->newLine();
            $this->warn('   Invalid payments found:');
            $table = [];
            foreach ($invalidPayments as $payment) {
                $table[] = [
                    $payment->id,
                    $payment->payment_id,
                    $payment->payment_method,
                    $payment->gateway
                ];
            }
            $this->table(['ID', 'Payment ID', 'Method', 'Gateway'], $table);
        }

        return $invalidPayments->count();
    }

    /**
     * Sync order payment statuses with payment records
     */
    private function syncOrderPaymentStatuses(bool $dryRun): int
    {
        // Find orders where payment status doesn't match payment record
        $query = DB::table('orders as o')
            ->join('payments as p', 'o.id', '=', 'p.order_id')
            ->where(function($q) {
                $q->where('o.payment_status', '!=', 'paid')
                  ->where('p.status', '=', 'completed');
            })
            ->orWhere(function($q) {
                $q->where('o.payment_status', '=', 'paid')
                  ->where('p.status', '!=', 'completed');
            });

        $count = $query->count();

        if (!$dryRun && $count > 0) {
            // Update orders based on payment status
            DB::table('orders as o')
                ->join('payments as p', 'o.id', '=', 'p.order_id')
                ->where('p.status', '=', 'completed')
                ->update([
                    'o.payment_status' => 'paid',
                    'o.paid_at' => DB::raw('COALESCE(o.paid_at, p.paid_at)'),
                    'o.updated_at' => now()
                ]);
        }

        return $count;
    }
}