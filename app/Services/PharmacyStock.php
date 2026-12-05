<?php

namespace App\Services;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\PharmacySaleItem;
use App\Models\PharmacySaleItemBatch;
use App\Models\StockMovement;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PharmacyStock
{
    public function openingBatch(Medicine $medicine): MedicineBatch
    {
        return DB::transaction(function () use ($medicine) {
            $quantity = (int) $medicine->quantity;
            $batch = MedicineBatch::create([
                'medicine_id' => $medicine->id,
                'batch_no' => $this->uniqueBatchNo($medicine->id, 'OPENING'),
                'expires_on' => $this->parseDate($medicine->e_date),
                'quantity_received' => $quantity,
                'quantity_available' => $quantity,
                'received_on' => now()->toDateString(),
                'received_by' => auth()->id(),
            ]);

            $this->movement($medicine->id, $batch->id, 'opening', $quantity, $quantity, null, null, 'Opening stock entered with the medicine');

            return $batch;
        });
    }

    public function receive(Medicine $medicine, array $data): MedicineBatch
    {
        return DB::transaction(function () use ($medicine, $data) {
            $locked = Medicine::whereKey($medicine->id)->lockForUpdate()->firstOrFail();
            $quantity = (int) $data['quantity'];

            if (MedicineBatch::where('medicine_id', $locked->id)->where('batch_no', $data['batch_no'])->exists()) {
                throw ValidationException::withMessages(['batch_no' => 'Batch ' . $data['batch_no'] . ' is already recorded for ' . $locked->name . '.']);
            }

            $batch = MedicineBatch::create([
                'medicine_id' => $locked->id,
                'batch_no' => $data['batch_no'],
                'manufactured_on' => $data['manufactured_on'] ?? null,
                'expires_on' => $data['expires_on'],
                'quantity_received' => $quantity,
                'quantity_available' => $quantity,
                'cost_price' => $data['cost_price'] ?? null,
                'supplier' => $data['supplier'] ?? null,
                'received_on' => $data['received_on'] ?? now()->toDateString(),
                'received_by' => auth()->id(),
            ]);

            $balance = (int) $locked->quantity + $quantity;
            $locked->update(['quantity' => $balance]);
            $this->syncLegacyExpiry($locked);
            $this->movement($locked->id, $batch->id, 'receipt', $quantity, $balance, 'medicine_batch', $batch->id, $data['reason'] ?? 'Stock received');

            return $batch;
        });
    }

    public function dispensableQuantity(int $medicineId): int
    {
        return (int) MedicineBatch::where('medicine_id', $medicineId)->dispensable()->sum('quantity_available');
    }

    public function expiredQuantity(int $medicineId): int
    {
        return (int) MedicineBatch::where('medicine_id', $medicineId)
            ->where('quantity_available', '>', 0)
            ->whereNotNull('expires_on')
            ->where('expires_on', '<', now()->toDateString())
            ->sum('quantity_available');
    }

    public function assertDispensable(Medicine $lockedMedicine, int $quantity): void
    {
        $usable = $this->dispensableQuantity($lockedMedicine->id);

        if ($quantity <= $usable) {
            return;
        }

        $expired = $this->expiredQuantity($lockedMedicine->id);
        $message = sprintf('Only %d of %s can be dispensed, and the sale asks for %d.', $usable, $lockedMedicine->name, $quantity);
        if ($expired > 0) {
            $message .= sprintf(' %d more unit(s) are expired and cannot be sold.', $expired);
        }

        throw ValidationException::withMessages(['items' => $message]);
    }

    public function dispense(PharmacySaleItem $item, Medicine $lockedMedicine, int $quantity): array
    {
        $this->assertDispensable($lockedMedicine, $quantity);

        $batches = MedicineBatch::where('medicine_id', $lockedMedicine->id)
            ->dispensable()
            ->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_on')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $remaining = $quantity;
        $balance = (int) $lockedMedicine->quantity;
        $allocations = [];

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }
            $take = min($remaining, (int) $batch->quantity_available);
            if ($take <= 0) {
                continue;
            }

            $batch->decrement('quantity_available', $take);
            PharmacySaleItemBatch::create([
                'pharmacy_sale_item_id' => $item->id,
                'medicine_batch_id' => $batch->id,
                'quantity' => $take,
            ]);

            $balance -= $take;
            $this->movement($lockedMedicine->id, $batch->id, 'dispense', -$take, $balance, 'pharmacy_sale_item', $item->id, 'Dispensed on sale #' . $item->pharmacy_payment_id);
            $allocations[] = ['batch' => $batch->batch_no, 'quantity' => $take];
            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw ValidationException::withMessages(['items' => 'Stock for ' . $lockedMedicine->name . ' changed while dispensing. Please try again.']);
        }

        $lockedMedicine->update(['quantity' => $balance]);

        return $allocations;
    }

    public function returnSaleItem(PharmacySaleItem $item): void
    {
        if (! $item->medicine_id) {
            return;
        }

        $medicine = Medicine::whereKey($item->medicine_id)->lockForUpdate()->first();
        if (! $medicine) {
            return;
        }

        $allocations = PharmacySaleItemBatch::where('pharmacy_sale_item_id', $item->id)->get();
        $balance = (int) $medicine->quantity;

        if ($allocations->isEmpty()) {
            $batch = MedicineBatch::firstOrCreate(
                ['medicine_id' => $medicine->id, 'batch_no' => 'RETURNED'],
                ['quantity_received' => 0, 'quantity_available' => 0, 'received_on' => now()->toDateString()]
            );
            $batch->increment('quantity_available', (int) $item->quantity);
            $balance += (int) $item->quantity;
            $this->movement($medicine->id, $batch->id, 'return', (int) $item->quantity, $balance, 'pharmacy_sale_item', $item->id, 'Returned from a sale recorded before batch tracking');
        } else {
            foreach ($allocations as $allocation) {
                MedicineBatch::whereKey($allocation->medicine_batch_id)->lockForUpdate()->first()?->increment('quantity_available', $allocation->quantity);
                $balance += $allocation->quantity;
                $this->movement($medicine->id, $allocation->medicine_batch_id, 'return', $allocation->quantity, $balance, 'pharmacy_sale_item', $item->id, 'Sale #' . $item->pharmacy_payment_id . ' reversed');
            }
            PharmacySaleItemBatch::where('pharmacy_sale_item_id', $item->id)->delete();
        }

        $medicine->update(['quantity' => $balance]);
    }

    public function adjust(MedicineBatch $batch, int $newQuantity, string $type, string $reason): StockMovement
    {
        if (! in_array($type, ['adjustment', 'wastage'], true)) {
            throw ValidationException::withMessages(['type' => 'Unknown adjustment type.']);
        }

        return DB::transaction(function () use ($batch, $newQuantity, $type, $reason) {
            $medicine = Medicine::whereKey($batch->medicine_id)->lockForUpdate()->firstOrFail();
            $locked = MedicineBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($newQuantity < 0) {
                throw ValidationException::withMessages(['quantity' => 'Stock cannot go below zero.']);
            }
            if ($type === 'wastage' && $newQuantity > (int) $locked->quantity_available) {
                throw ValidationException::withMessages(['quantity' => 'A write-off can only reduce stock.']);
            }

            $delta = $newQuantity - (int) $locked->quantity_available;
            if ($delta === 0) {
                throw ValidationException::withMessages(['quantity' => 'The new quantity is the same as the current quantity.']);
            }

            $balance = (int) $medicine->quantity + $delta;
            if ($balance < 0) {
                throw ValidationException::withMessages(['quantity' => 'Stock cannot go below zero.']);
            }

            $locked->update(['quantity_available' => $newQuantity]);
            $medicine->update(['quantity' => $balance]);

            return $this->movement($medicine->id, $locked->id, $type, $delta, $balance, 'medicine_batch', $locked->id, $reason);
        });
    }

    public function syncLegacyExpiry(Medicine $medicine): void
    {
        $next = MedicineBatch::where('medicine_id', $medicine->id)
            ->dispensable()
            ->whereNotNull('expires_on')
            ->orderBy('expires_on')
            ->value('expires_on');

        if ($next) {
            $medicine->update(['e_date' => Carbon::parse($next)->toDateString()]);
        }
    }

    private function movement(int $medicineId, ?int $batchId, string $type, int $quantity, int $balance, ?string $refType, ?int $refId, ?string $reason): StockMovement
    {
        return StockMovement::create([
            'medicine_id' => $medicineId,
            'medicine_batch_id' => $batchId,
            'type' => $type,
            'quantity' => $quantity,
            'balance_after' => $balance,
            'reference_type' => $refType,
            'reference_id' => $refId,
            'reason' => $reason ? mb_substr($reason, 0, 255) : null,
            'user_id' => auth()->id(),
            'created_at' => now(),
        ]);
    }

    private function uniqueBatchNo(int $medicineId, string $base): string
    {
        $candidate = $base;
        $n = 1;
        while (MedicineBatch::where('medicine_id', $medicineId)->where('batch_no', $candidate)->exists()) {
            $candidate = $base . '-' . (++$n);
        }

        return $candidate;
    }

    private function parseDate($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
