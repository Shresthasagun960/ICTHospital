<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacyAlert extends Model
{
    protected $table = 'pharmacy_alert';

    public const TYPES = [
        'expired' => 'Expired stock',
        'expiring' => 'Expiring soon',
        'low_stock' => 'Low stock',
    ];

    protected $fillable = [
        'type', 'medicine_id', 'medicine_batch_id', 'active_key', 'message', 'quantity', 'threshold',
        'expires_on', 'status', 'first_detected_at', 'last_detected_at', 'acknowledged_by',
        'acknowledged_at', 'acknowledgement_note', 'resolved_at',
    ];

    protected $casts = [
        'expires_on' => 'date',
        'first_detected_at' => 'datetime',
        'last_detected_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class, 'medicine_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MedicineBatch::class, 'medicine_batch_id');
    }

    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', ['open', 'acknowledged']);
    }

    public function levelClass(): string
    {
        return ['expired' => 'danger', 'expiring' => 'warning', 'low_stock' => 'info'][$this->type] ?? 'default';
    }
}
