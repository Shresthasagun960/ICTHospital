<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientFeedback extends Model
{
    protected $table = 'patient_feedback';

    public const ASPECTS = [
        'doctor_rating' => 'Doctor experience',
        'staff_rating' => 'Staff behaviour',
        'waiting_rating' => 'Waiting time',
    ];

    public const STATUSES = ['new' => 'New', 'reviewed' => 'Reviewed'];

    protected $fillable = [
        'appointment_id', 'patient_id', 'doctor_id', 'department', 'branch_id',
        'overall_rating', 'doctor_rating', 'staff_rating', 'waiting_rating', 'comments',
        'status', 'needs_attention', 'is_hidden', 'moderation_note', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = [
        'overall_rating' => 'integer',
        'doctor_rating' => 'integer',
        'staff_rating' => 'integer',
        'waiting_rating' => 'integer',
        'needs_attention' => 'boolean',
        'is_hidden' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
