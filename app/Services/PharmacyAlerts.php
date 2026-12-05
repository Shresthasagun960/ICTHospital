<?php

namespace App\Services;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\PharmacyAlert;
use App\Support\AuditLog;
use App\Support\HospitalSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PharmacyAlerts
{
    private array $stats = ['raised' => 0, 'updated' => 0, 'resolved' => 0];

    public function scan(): array
    {
        $this->stats = ['raised' => 0, 'updated' => 0, 'resolved' => 0];

        if (! Schema::hasTable('pharmacy_alert')) {
            return $this->stats;
        }

        Medicine::query()->orderBy('id')->chunkById(200, function ($medicines) {
            foreach ($medicines as $medicine) {
                $this->evaluate($medicine);
            }
        });

        PharmacyAlert::active()->whereDoesntHave('medicine')->get()->each(fn ($a) => $this->close($a));

        return $this->stats;
    }

    public function refreshMedicine($medicineId): void
    {
        if (! Schema::hasTable('pharmacy_alert')) {
            return;
        }

        if ($medicine = Medicine::find($medicineId)) {
            $this->evaluate($medicine);
        }
    }

    public function evaluate(Medicine $medicine): void
    {
        $usable = $medicine->usableQuantity();
        $threshold = (int) $medicine->reorder_level;

        if ($threshold > 0 && $usable <= $threshold) {
            $this->raise('low_stock', $medicine, null, sprintf(
                '%s is at %d usable unit(s), at or below the minimum of %d.',
                $medicine->name, $usable, $threshold
            ), $usable, $threshold, null);
        } else {
            $this->resolve('low_stock', $medicine->id, null);
        }

        $warningDays = HospitalSettings::int('pharmacy.expiry_warning_days');

        foreach (MedicineBatch::where('medicine_id', $medicine->id)->get() as $batch) {
            $status = (int) $batch->quantity_available > 0 ? $batch->expiryStatus($warningDays) : 'empty';

            if ($status === 'expired') {
                $this->resolve('expiring', $medicine->id, $batch->id);
                $this->raise('expired', $medicine, $batch, sprintf(
                    '%s batch %s expired on %s with %d unit(s) still in stock.',
                    $medicine->name, $batch->batch_no, $batch->expires_on->toDateString(), $batch->quantity_available
                ), (int) $batch->quantity_available, null, $batch->expires_on);
            } elseif ($status === 'expiring') {
                $this->resolve('expired', $medicine->id, $batch->id);
                $days = (int) now()->startOfDay()->diffInDays($batch->expires_on);
                $this->raise('expiring', $medicine, $batch, sprintf(
                    '%s batch %s expires on %s (in %d day(s)) with %d unit(s) in stock.',
                    $medicine->name, $batch->batch_no, $batch->expires_on->toDateString(), $days, $batch->quantity_available
                ), (int) $batch->quantity_available, null, $batch->expires_on);
            } else {
                $this->resolve('expiring', $medicine->id, $batch->id);
                $this->resolve('expired', $medicine->id, $batch->id);
            }
        }
    }

    public function acknowledge(PharmacyAlert $alert, ?string $note = null): PharmacyAlert
    {
        if ($alert->status === 'open') {
            $alert->update([
                'status' => 'acknowledged',
                'acknowledged_by' => auth()->id(),
                'acknowledged_at' => now(),
                'acknowledgement_note' => $note ? mb_substr($note, 0, 255) : null,
            ]);
            AuditLog::record('pharmacy', 'Acknowledged pharmacy alert: ' . $alert->message, $alert);
        }

        return $alert;
    }

    public function counts(): array
    {
        $counts = array_fill_keys(array_keys(PharmacyAlert::TYPES), 0);

        if (! Schema::hasTable('pharmacy_alert')) {
            return $counts;
        }

        foreach (PharmacyAlert::active()->selectRaw('type, COUNT(*) as n')->groupBy('type')->pluck('n', 'type') as $type => $n) {
            $counts[$type] = (int) $n;
        }

        return $counts;
    }

    private function key(string $type, int $medicineId, ?int $batchId): string
    {
        return $type . ':' . $medicineId . ':' . ($batchId ?: 0);
    }

    private function raise(string $type, Medicine $medicine, ?MedicineBatch $batch, string $message, ?int $quantity, ?int $threshold, $expiresOn): void
    {
        $key = $this->key($type, $medicine->id, $batch?->id);
        $values = [
            'message' => mb_substr($message, 0, 255),
            'quantity' => $quantity,
            'threshold' => $threshold,
            'expires_on' => $expiresOn,
            'last_detected_at' => now(),
        ];

        DB::transaction(function () use ($key, $type, $medicine, $batch, $values) {
            $existing = PharmacyAlert::where('active_key', $key)->lockForUpdate()->first();
            if ($existing) {
                $existing->update($values);
                $this->stats['updated']++;

                return;
            }

            try {
                PharmacyAlert::create($values + [
                    'type' => $type,
                    'medicine_id' => $medicine->id,
                    'medicine_batch_id' => $batch?->id,
                    'active_key' => $key,
                    'status' => 'open',
                    'first_detected_at' => now(),
                ]);
                $this->stats['raised']++;
            } catch (UniqueConstraintViolationException $e) {
                PharmacyAlert::where('active_key', $key)->update($values);
                $this->stats['updated']++;
            }
        });
    }

    private function resolve(string $type, int $medicineId, ?int $batchId): void
    {
        $alert = PharmacyAlert::where('active_key', $this->key($type, $medicineId, $batchId))->first();
        if ($alert) {
            $this->close($alert);
        }
    }

    private function close(PharmacyAlert $alert): void
    {
        $alert->update(['status' => 'resolved', 'resolved_at' => now(), 'active_key' => null]);
        $this->stats['resolved']++;
    }
}
