<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientDepositTransaction extends Model
{
    protected $table = 'patient_deposit_transaction';

    public $timestamps = false;

    public const TYPES = [
        'deposit' => 'Deposit received',
        'application' => 'Applied to invoice',
        'refund' => 'Refunded',
    ];

    protected $fillable = [
        'patient_deposit_id', 'patient_id', 'type', 'amount', 'balance_after', 'payment_id',
        'invoice_payment_id', 'reference', 'method', 'reason', 'user_id', 'branch_id', 'created_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'created_at' => 'datetime',
    ];

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(PatientDeposit::class, 'patient_deposit_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }
}
