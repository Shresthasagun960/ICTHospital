<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorSlot;
use App\Models\Patient;
use App\Services\Notifications\AppointmentNotifier;
use App\Support\AuditLog;
use App\Support\DoctorSchedule;
use App\Support\HospitalSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AppointmentBookingService
{
    public function __construct(private AppointmentNotifier $notifier)
    {
    }

    public function assertNoClash($doctorId, Carbon $start, Carbon $end, $ignoreId = null): void
    {
        $clash = Appointment::query()
            ->lockForUpdate()
            ->where('doctor', $doctorId)
            ->whereNotIn('status', Appointment::INACTIVE_STATUSES)
            ->when($ignoreId, fn ($q) => $q->where('id', '<>', $ignoreId))
            ->where('s_time', '<', $end->toDateTimeString())
            ->where('e_time', '>', $start->toDateTimeString())
            ->first();

        if (! $clash) {
            return;
        }

        $patient = Patient::find($clash->patient);

        throw ValidationException::withMessages([
            'start' => sprintf(
                'That doctor is already booked %s with %s.',
                $clash->time_slot,
                $patient ? $patient->name : 'another patient'
            ),
        ]);
    }

    public function bookableDoctors()
    {
        $ids = DoctorSlot::where('active', true)->distinct()->pluck('doctor_id');

        return Doctor::whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'department', 'profile', 'img_url']);
    }

    public function isBookable(int $doctorId): bool
    {
        return DoctorSlot::where('doctor_id', $doctorId)->where('active', true)->exists();
    }

    public function availableSlots(int $doctorId, string $date, ?int $ignoreAppointmentId = null): array
    {
        $day = Carbon::parse($date)->startOfDay();
        if (! $this->dateWithinWindow($day) || ! $this->isBookable($doctorId)) {
            return [];
        }

        $earliest = now()->addHours(HospitalSettings::int('booking.min_hours_notice'));

        return array_values(array_filter(
            DoctorSchedule::freeSlots($doctorId, $day->toDateString()),
            fn ($slot) => Carbon::parse($day->toDateString() . ' ' . $slot['start'])->gte($earliest)
        ));
    }

    public function bookForPatient(Patient $patient, int $doctorId, string $date, string $time): Appointment
    {
        if (! HospitalSettings::bool('booking.enabled')) {
            throw ValidationException::withMessages(['slot' => 'Online booking is currently switched off. Please call the hospital.']);
        }

        $appointment = DB::transaction(function () use ($patient, $doctorId, $date, $time) {
            Doctor::whereKey($doctorId)->lockForUpdate()->firstOrFail();
            Patient::whereKey($patient->id)->lockForUpdate()->first();

            [$start, $end] = $this->resolveSlot($doctorId, $date, $time);

            $this->assertPatientMayBook($patient, $doctorId, $start, $end);
            $this->assertNoClash($doctorId, $start, $end);
            DoctorSchedule::assertBookable($doctorId, $start, $end);

            return Appointment::create([
                'patient' => $patient->id,
                'doctor' => $doctorId,
                'date' => $start->toDateString(),
                'time_slot' => $start->format('H:i') . ' - ' . $end->format('H:i'),
                's_time' => $start->toDateTimeString(),
                'e_time' => $end->toDateTimeString(),
                's_time_key' => $start->format('YmdHi'),
                'status' => 'scheduled',
                'remarks' => 'Booked online by the patient',
                'add_date' => now()->toDateString(),
                'registration_time' => now()->toDateTimeString(),
                'user' => '',
                'request' => 'portal',
                'mode' => 'in_person',
                'source' => 'portal',
                'booking_reference' => $this->newReference(),
            ]);
        });

        AuditLog::record('self-booking', 'Patient booked appointment ' . $appointment->booking_reference, $appointment, ['patient_id' => $patient->id]);
        $this->notifier->queueEvent($appointment, 'confirmation');

        return $appointment;
    }

    public function cancelByPatient(Appointment $appointment, Patient $patient, ?string $reason = null): Appointment
    {
        $this->assertOwnedAndActive($appointment, $patient);

        $limit = HospitalSettings::int('booking.cancel_hours_before');
        if ($appointment->startsAt()->lt(now()->addHours($limit))) {
            throw ValidationException::withMessages([
                'appointment' => "Online cancellation closes {$limit} hour(s) before the appointment. Please call the hospital.",
            ]);
        }

        DB::transaction(function () use ($appointment, $reason) {
            $locked = Appointment::whereKey($appointment->id)->lockForUpdate()->first();
            if ($locked->status !== 'scheduled') {
                throw ValidationException::withMessages(['appointment' => 'This appointment can no longer be cancelled.']);
            }
            $locked->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => $reason ? Str::limit($reason, 250) : 'Cancelled by the patient online',
            ]);
        });

        $appointment->refresh();
        AuditLog::record('self-booking', 'Patient cancelled appointment ' . $appointment->booking_reference, $appointment, ['patient_id' => $patient->id]);
        $this->notifier->queueEvent($appointment, 'cancellation');

        return $appointment;
    }

    public function rescheduleByPatient(Appointment $appointment, Patient $patient, string $date, string $time): Appointment
    {
        $this->assertOwnedAndActive($appointment, $patient);

        $limit = HospitalSettings::int('booking.reschedule_hours_before');
        if ($appointment->startsAt()->lt(now()->addHours($limit))) {
            throw ValidationException::withMessages([
                'slot' => "Online rescheduling closes {$limit} hour(s) before the appointment. Please call the hospital.",
            ]);
        }

        $max = HospitalSettings::int('booking.max_reschedules');
        if ((int) $appointment->reschedule_count >= $max) {
            throw ValidationException::withMessages([
                'slot' => "This appointment has already been moved {$max} time(s). Please call the hospital to change it again.",
            ]);
        }

        DB::transaction(function () use ($appointment, $patient, $date, $time) {
            $doctorId = (int) $appointment->doctor;
            Doctor::whereKey($doctorId)->lockForUpdate()->firstOrFail();
            $locked = Appointment::whereKey($appointment->id)->lockForUpdate()->first();
            if ($locked->status !== 'scheduled') {
                throw ValidationException::withMessages(['slot' => 'This appointment can no longer be changed.']);
            }

            [$start, $end] = $this->resolveSlot($doctorId, $date, $time);
            $this->assertPatientMayBook($patient, $doctorId, $start, $end, $locked->id);
            $this->assertNoClash($doctorId, $start, $end, $locked->id);
            DoctorSchedule::assertBookable($doctorId, $start, $end);

            $locked->update([
                'date' => $start->toDateString(),
                'time_slot' => $start->format('H:i') . ' - ' . $end->format('H:i'),
                's_time' => $start->toDateTimeString(),
                'e_time' => $end->toDateTimeString(),
                's_time_key' => $start->format('YmdHi'),
                'reschedule_count' => (int) $locked->reschedule_count + 1,
            ]);
        });

        $appointment->refresh();
        AuditLog::record('self-booking', 'Patient rescheduled appointment ' . $appointment->booking_reference, $appointment, ['patient_id' => $patient->id]);
        $this->notifier->queueEvent($appointment, 'reschedule');

        return $appointment;
    }

    public function canCancel(Appointment $appointment): bool
    {
        return $appointment->status === 'scheduled'
            && $appointment->startsAt()
            && $appointment->startsAt()->gte(now()->addHours(HospitalSettings::int('booking.cancel_hours_before')));
    }

    public function canReschedule(Appointment $appointment): bool
    {
        return $appointment->status === 'scheduled'
            && $appointment->startsAt()
            && (int) $appointment->reschedule_count < HospitalSettings::int('booking.max_reschedules')
            && $appointment->startsAt()->gte(now()->addHours(HospitalSettings::int('booking.reschedule_hours_before')));
    }

    public function newReference(): string
    {
        return Appointment::newReference();
    }

    private function resolveSlot(int $doctorId, string $date, string $time): array
    {
        if (! preg_match('/^\d{2}:\d{2}$/', $time)) {
            throw ValidationException::withMessages(['slot' => 'Choose one of the available times.']);
        }

        $slot = collect($this->availableSlots($doctorId, $date))->firstWhere('start', $time);
        if (! $slot) {
            throw ValidationException::withMessages([
                'slot' => 'That time is no longer available. Please pick another slot.',
            ]);
        }

        $start = Carbon::parse(Carbon::parse($date)->toDateString() . ' ' . $time);

        return [$start, $start->copy()->addMinutes((int) $slot['minutes'])];
    }

    private function dateWithinWindow(Carbon $day): bool
    {
        $last = now()->startOfDay()->addDays(HospitalSettings::int('booking.max_days_ahead'));

        return $day->gte(now()->startOfDay()) && $day->lte($last);
    }

    private function assertPatientMayBook(Patient $patient, int $doctorId, Carbon $start, Carbon $end, ?int $ignoreId = null): void
    {
        $active = Appointment::query()
            ->where('patient', $patient->id)
            ->where('status', 'scheduled')
            ->when($ignoreId, fn ($q) => $q->where('id', '<>', $ignoreId));

        if ((clone $active)->where('doctor', $doctorId)->whereDate('date', $start->toDateString())->exists()) {
            throw ValidationException::withMessages([
                'slot' => 'You already have an appointment with this doctor on that day.',
            ]);
        }

        if ((clone $active)->where('s_time', '<', $end->toDateTimeString())->where('e_time', '>', $start->toDateTimeString())->exists()) {
            throw ValidationException::withMessages([
                'slot' => 'You already have another appointment at that time.',
            ]);
        }

        $max = HospitalSettings::int('booking.max_active_bookings');
        if (! $ignoreId && (clone $active)->where('s_time', '>=', now()->toDateTimeString())->count() >= $max) {
            throw ValidationException::withMessages([
                'slot' => "You can hold at most {$max} upcoming online booking(s). Cancel one or call the hospital.",
            ]);
        }
    }

    private function assertOwnedAndActive(Appointment $appointment, Patient $patient): void
    {
        if ((int) $appointment->patient !== (int) $patient->id) {
            abort(404);
        }

        if ($appointment->status !== 'scheduled' || ! $appointment->startsAt() || $appointment->startsAt()->lte(now())) {
            throw ValidationException::withMessages(['appointment' => 'Only upcoming scheduled appointments can be changed.']);
        }
    }
}
