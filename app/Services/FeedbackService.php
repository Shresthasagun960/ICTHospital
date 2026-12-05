<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientFeedback;
use App\Support\AuditLog;
use App\Support\HospitalSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FeedbackService
{
    public function eligibilityProblem(Appointment $appointment, ?Patient $patient): ?string
    {
        if (! HospitalSettings::bool('feedback.enabled')) {
            return 'Feedback is not being collected at the moment.';
        }
        if (! $patient || (int) $appointment->patient !== (int) $patient->id) {
            return 'This appointment does not belong to you.';
        }
        if ($appointment->status !== 'completed') {
            return 'Feedback can be given once the visit has been completed.';
        }
        $visit = $appointment->startsAt() ?: ($appointment->date ? \Carbon\Carbon::parse($appointment->date) : null);
        $window = HospitalSettings::int('feedback.window_days');
        if ($visit && $visit->lt(now()->subDays($window))) {
            return "Feedback can only be given within {$window} days of the visit.";
        }
        if (PatientFeedback::where('appointment_id', $appointment->id)->exists()) {
            return 'You have already given feedback for this visit.';
        }

        return null;
    }

    public function isEligible(Appointment $appointment, ?Patient $patient): bool
    {
        return $this->eligibilityProblem($appointment, $patient) === null;
    }

    public function submit(Appointment $appointment, Patient $patient, array $data): PatientFeedback
    {
        $feedback = DB::transaction(function () use ($appointment, $patient, $data) {
            $locked = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if ($problem = $this->eligibilityProblem($locked, $patient)) {
                throw ValidationException::withMessages(['overall_rating' => $problem]);
            }

            $doctor = Doctor::find($locked->doctor);
            $overall = (int) $data['overall_rating'];

            try {
                return PatientFeedback::create([
                    'appointment_id' => $locked->id,
                    'patient_id' => $patient->id,
                    'doctor_id' => $doctor?->id,
                    'department' => $doctor?->department ?: null,
                    'branch_id' => $locked->branch_id,
                    'overall_rating' => $overall,
                    'doctor_rating' => $data['doctor_rating'] ?? null,
                    'staff_rating' => $data['staff_rating'] ?? null,
                    'waiting_rating' => $data['waiting_rating'] ?? null,
                    'comments' => isset($data['comments']) ? trim(strip_tags($data['comments'])) : null,
                    'status' => 'new',
                    'needs_attention' => $this->needsAttention($overall, $data),
                ]);
            } catch (UniqueConstraintViolationException $e) {
                throw ValidationException::withMessages(['overall_rating' => 'You have already given feedback for this visit.']);
            }
        });

        AuditLog::record('feedback', 'Patient submitted feedback for appointment #' . $appointment->id, $feedback);

        return $feedback;
    }

    public function review(PatientFeedback $feedback, array $data): PatientFeedback
    {
        $feedback->update([
            'status' => 'reviewed',
            'is_hidden' => (bool) ($data['is_hidden'] ?? false),
            'moderation_note' => $data['moderation_note'] ?? null,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        AuditLog::record('feedback', 'Reviewed feedback #' . $feedback->id . ($feedback->is_hidden ? ' (hidden from reports)' : ''), $feedback);

        return $feedback;
    }

    private function needsAttention(int $overall, array $data): bool
    {
        $threshold = HospitalSettings::int('feedback.attention_threshold');
        if ($overall <= $threshold) {
            return true;
        }
        foreach (array_keys(PatientFeedback::ASPECTS) as $aspect) {
            if (isset($data[$aspect]) && $data[$aspect] !== null && (int) $data[$aspect] <= $threshold - 1) {
                return true;
            }
        }

        return false;
    }
}
