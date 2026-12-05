<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicineBatch extends Model
{
    protected $table = 'medicine_batch';

    protected $fillable = [
        'medicine_id', 'batch_no', 'manufactured_on', 'expires_on', 'quantity_received',
        'quantity_available', 'cost_price', 'supplier', 'received_on', 'received_by',
    ];

    protected $casts = [
        'manufactured_on' => 'date',
        'expires_on' => 'date',
        'received_on' => 'date',
        'quantity_received' => 'integer',
        'quantity_available' => 'integer',
        'cost_price' => 'decimal:2',
    ];

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class, 'medicine_id');
    }

    public function isExpired(?Carbon $today = null): bool
    {
        $today = ($today ?: now())->copy()->startOfDay();

        return $this->expires_on !== null && $this->expires_on->lt($today);
    }

    public function expiryStatus(?int $warningDays = null): string
    {
        if ($this->expires_on === null) {
            return 'no-expiry';
        }
        if ($this->isExpired()) {
            return 'expired';
        }
        $warningDays = $warningDays ?? \App\Support\HospitalSettings::int('pharmacy.expiry_warning_days');

        return $this->expires_on->lte(now()->startOfDay()->addDays($warningDays)) ? 'expiring' : 'ok';
    }

    public function scopeDispensable($query)
    {
        return $query->where('quantity_available', '>', 0)
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', now()->toDateString()));
    }
}
