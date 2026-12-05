<?php

namespace App\Services;

use App\Models\InvoicePayment;
use App\Models\Patient;
use App\Models\PatientDeposit;
use App\Models\PatientDepositTransaction;
use App\Models\Payment;
use App\Support\AuditLog;
use App\Support\Branch;
use App\Support\PaymentModes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DepositLedger
{
    public function balance(int $patientId): float
    {
        $row = PatientDeposit::where('patient_id', $patientId)
            ->selectRaw('COALESCE(SUM(amount),0) - COALESCE(SUM(applied_amount),0) - COALESCE(SUM(refunded_amount),0) AS remaining')
            ->first();

        return round((float) ($row->remaining ?? 0), 2);
    }

    public function totals(int $patientId): array
    {
        $row = PatientDeposit::where('patient_id', $patientId)
            ->selectRaw('COALESCE(SUM(amount),0) AS deposited, COALESCE(SUM(applied_amount),0) AS applied, COALESCE(SUM(refunded_amount),0) AS refunded')
            ->first();

        $deposited = round((float) $row->deposited, 2);
        $applied = round((float) $row->applied, 2);
        $refunded = round((float) $row->refunded, 2);

        return compact('deposited', 'applied', 'refunded') + ['balance' => round($deposited - $applied - $refunded, 2)];
    }

    public function record(Patient $patient, array $data): PatientDeposit
    {
        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'A deposit must be more than zero.']);
        }

        $deposit = DB::transaction(function () use ($patient, $data, $amount) {
            Patient::whereKey($patient->id)->lockForUpdate()->first();
            $receivedAt = isset($data['received_at']) ? \Carbon\Carbon::parse($data['received_at']) : now();
            $reference = $this->reference('DEP');

            $deposit = PatientDeposit::create([
                'patient' => $patient->id,
                'payment_id' => '',
                'date' => $receivedAt->toDateString(),
                'deposited_amount' => number_format($amount, 2, '.', ''),
                'amount_received_id' => '',
                'deposit_type' => $data['method'],
                'gateway' => '',
                'user' => (string) (auth()->id() ?? ''),
                'reference' => $reference,
                'patient_id' => $patient->id,
                'amount' => $amount,
                'applied_amount' => 0,
                'refunded_amount' => 0,
                'method' => $data['method'],
                'transaction_reference' => $data['transaction_reference'] ?? null,
                'received_at' => $receivedAt,
                'notes' => $data['notes'] ?? null,
                'received_by' => auth()->id(),
            ]);

            $this->transaction($deposit, 'deposit', $amount, $reference, $data['method'], $data['notes'] ?? null);

            return $deposit;
        });

        AuditLog::record('deposits', 'Recorded deposit ' . $deposit->reference . ' of ' . number_format($amount, 2), $deposit, ['patient_id' => $patient->id]);

        return $deposit;
    }

    public function applyToInvoice(Payment $invoice, float $amount): InvoicePayment
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount to apply.']);
        }

        $payment = DB::transaction(function () use ($invoice, $amount) {
            $locked = Payment::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $current = $locked->fresh('payments');
            $owed = $current->balance();

            if ($amount > $owed + 0.004) {
                throw ValidationException::withMessages(['amount' => sprintf('Only %s is outstanding on this invoice.', number_format(max(0, $owed), 2))]);
            }

            $deposits = PatientDeposit::where('patient_id', (int) $locked->patient)
                ->whereRaw('amount - applied_amount - refunded_amount > 0.004')
                ->orderBy('received_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $available = round($deposits->sum(fn ($d) => $d->remaining()), 2);
            if ($amount > $available + 0.004) {
                throw ValidationException::withMessages(['amount' => sprintf('The patient has only %s of deposit available.', number_format($available, 2))]);
            }

            $payment = $locked->payments()->create([
                'amount' => number_format($amount, 2, '.', ''),
                'method' => PaymentModes::DEPOSIT,
                'reference' => null,
                'paid_at' => now()->toDateTimeString(),
                'received_by' => auth()->id(),
            ]);

            $left = $amount;
            $used = [];
            foreach ($deposits as $deposit) {
                if ($left <= 0.004) {
                    break;
                }
                $take = round(min($left, $deposit->remaining()), 2);
                $deposit->update(['applied_amount' => round((float) $deposit->applied_amount + $take, 2)]);
                $this->transaction($deposit, 'application', $take, $this->reference('APL'), PaymentModes::DEPOSIT, 'Applied to invoice #' . $locked->id, $locked->id, $payment->id);
                $used[] = $deposit->reference;
                $left = round($left - $take, 2);
            }

            $payment->update(['reference' => mb_substr(implode(', ', $used), 0, 120)]);

            $fresh = $locked->fresh('payments');
            $locked->update([
                'amount_received' => number_format($fresh->paid(), 2, '.', ''),
                'status' => $fresh->settlement(),
            ]);

            return $payment;
        });

        AuditLog::record('deposits', 'Applied ' . number_format($amount, 2) . ' of deposit to invoice #' . $invoice->id, $invoice, ['invoice_payment_id' => $payment->id]);

        return $payment;
    }

    public function refund(PatientDeposit $deposit, float $amount, string $method, string $reason): PatientDepositTransaction
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount to refund.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A refund needs a reason.']);
        }

        $entry = DB::transaction(function () use ($deposit, $amount, $method, $reason) {
            $locked = PatientDeposit::whereKey($deposit->id)->lockForUpdate()->firstOrFail();
            $remaining = $locked->remaining();

            if ($amount > $remaining + 0.004) {
                throw ValidationException::withMessages(['amount' => sprintf('Only %s of this deposit is unused and can be refunded.', number_format($remaining, 2))]);
            }

            $locked->update(['refunded_amount' => round((float) $locked->refunded_amount + $amount, 2)]);

            return $this->transaction($locked, 'refund', $amount, $this->reference('RFD'), $method, $reason);
        });

        AuditLog::record('deposits', 'Refunded ' . number_format($amount, 2) . ' from deposit ' . $deposit->reference, $deposit, ['reason' => $reason, 'method' => $method]);

        return $entry;
    }

    private function transaction(PatientDeposit $deposit, string $type, float $amount, string $reference, ?string $method, ?string $reason, ?int $paymentId = null, ?int $invoicePaymentId = null): PatientDepositTransaction
    {
        return PatientDepositTransaction::create([
            'patient_deposit_id' => $deposit->id,
            'patient_id' => $deposit->patient_id,
            'type' => $type,
            'amount' => $amount,
            'balance_after' => $this->balance((int) $deposit->patient_id),
            'payment_id' => $paymentId,
            'invoice_payment_id' => $invoicePaymentId,
            'reference' => $reference,
            'method' => $method,
            'reason' => $reason ? mb_substr($reason, 0, 500) : null,
            'user_id' => auth()->id(),
            'branch_id' => Branch::current(),
            'created_at' => now(),
        ]);
    }

    private function reference(string $prefix): string
    {
        do {
            $reference = $prefix . '-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
        } while (PatientDeposit::where('reference', $reference)->exists() || PatientDepositTransaction::where('reference', $reference)->exists());

        return $reference;
    }
}
