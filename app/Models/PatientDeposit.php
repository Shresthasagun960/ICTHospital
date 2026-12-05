<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PatientDeposit extends Model
{
    use HasFactory;

    protected $table = 'patient_deposit';

    protected $fillable = [
        'patient',
        'payment_id',
        'date',
        'deposited_amount',
        'amount_received_id',
        'deposit_type',
        'gateway',
        'user',
        'reference',
        'patient_id',
        'amount',
        'applied_amount',
        'refunded_amount',
        'method',
        'transaction_reference',
        'received_at',
        'notes',
        'branch_id',
        'received_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'applied_amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'received_at' => 'datetime',
    ];

    public function patientRecord(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PatientDepositTransaction::class, 'patient_deposit_id');
    }

    public function remaining(): float
    {
        return round((float) $this->amount - (float) $this->applied_amount - (float) $this->refunded_amount, 2);
    }

    public function state(): string
    {
        $remaining = $this->remaining();
        if ($remaining <= 0.004) {
            return (float) $this->refunded_amount > 0 && (float) $this->applied_amount <= 0 ? 'refunded' : 'used';
        }

        return $remaining < (float) $this->amount ? 'partly used' : 'available';
    }

    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->branch_id) && \Illuminate\Support\Facades\Schema::hasColumn($model->getTable(), 'branch_id')) {
                $model->branch_id = \App\Support\Branch::current();
            }
        });
    }
}
