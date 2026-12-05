<?php

namespace App\Console\Commands;

use App\Services\PharmacyAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class PharmacyAlertScan extends Command
{
    protected $signature = 'hospital:pharmacy-alerts';

    protected $description = 'Scan medicine stock and batches for low-stock, expiring and expired alerts';

    public function handle(PharmacyAlerts $alerts)
    {
        if (! Schema::hasTable('pharmacy_alert') || ! Schema::hasTable('medicine_batch')) {
            $this->warn('Skipped: pharmacy alert tables are missing. Run php artisan migrate.');

            return self::SUCCESS;
        }

        $stats = $alerts->scan();
        $counts = $alerts->counts();

        $this->info(sprintf('Alerts raised: %d, refreshed: %d, resolved: %d.', $stats['raised'], $stats['updated'], $stats['resolved']));
        $this->line(sprintf('Active now: %d expired, %d expiring soon, %d low stock.', $counts['expired'], $counts['expiring'], $counts['low_stock']));

        return self::SUCCESS;
    }
}
