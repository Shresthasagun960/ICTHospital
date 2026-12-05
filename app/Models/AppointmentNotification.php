<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentNotification extends Model
{
    protected $table = 'appointment_notification';

    public const TYPES = [
        'reminder' => 'Reminder',
        'confirmation' => 'Booking confirmation',
        'cancellation' => 'Cancellation notice',
        'reschedule' => 'Reschedule notice',
    ];

    public const STATUSES = [
        'pending' => 'Pending',
        'sending' => 'Sending',
        'sent' => 'Sent',
        'logged' => 'Logged only (no transport)',
        'failed' => 'Failed',
        'skipped' => 'Skipped (no contact)',
        'cancelled' => 'Cancelled (appointment changed)',
    ];

    protected $fillable = [
        'appointment_id', 'patient_id', 'type', 'offset_minutes', 'channel', 'appointment_start',
        'recipient', 'message', 'status', 'attempts', 'last_error', 'provider_reference',
        'next_attempt_at', 'sent_at',
    ];

    protected $casts = [
        'appointment_start' => 'datetime',
        'next_attempt_at' => 'datetime',
        'sent_at' => 'datetime',
        'attempts' => 'integer',
        'offset_minutes' => 'integer',
    ];

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function typeLabel(): string
    {
        if ($this->type === 'reminder') {
            return self::offsetLabel($this->offset_minutes) . ' reminder';
        }

        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    public function statusClass(): string
    {
        return [
            'sent' => 'success',
            'logged' => 'info',
            'failed' => 'danger',
            'pending' => 'warning',
            'sending' => 'warning',
            'skipped' => 'default',
            'cancelled' => 'default',
        ][$this->status] ?? 'default';
    }

    public static function offsetLabel(int $minutes): string
    {
        if ($minutes % 1440 === 0) {
            $days = intdiv($minutes, 1440);

            return $days === 1 ? '24-hour' : $days . '-day';
        }
        if ($minutes % 60 === 0) {
            return intdiv($minutes, 60) . '-hour';
        }

        return $minutes . '-minute';
    }
}
