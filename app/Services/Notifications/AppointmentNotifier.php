<?php

namespace App\Services\Notifications;

use App\Jobs\SendAppointmentNotification;
use App\Models\Appointment;
use App\Models\AppointmentNotification;
use App\Models\Doctor;
use App\Models\Institute;
use App\Models\Patient;
use App\Support\HospitalSettings;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AppointmentNotifier
{
    private array $gateways;

    public function __construct(IctcoreSmsGateway $sms, MailGateway $mail)
    {
        $this->gateways = [$sms->channel() => $sms, $mail->channel() => $mail];
    }

    public function useGateway(NotificationGateway $gateway): void
    {
        $this->gateways[$gateway->channel()] = $gateway;
    }

    public function gateways(): array
    {
        return $this->gateways;
    }

    public function channels(): array
    {
        return array_values(array_intersect(HospitalSettings::list('reminders.channels'), array_keys($this->gateways)));
    }

    public function offsets(): array
    {
        $offsets = array_unique(array_filter(array_map('intval', HospitalSettings::list('reminders.offsets')), fn ($m) => $m > 0));
        sort($offsets);

        return array_values($offsets);
    }

    public function queueEvent(Appointment $appointment, string $type): array
    {
        if (! Schema::hasTable('appointment_notification')) {
            return [];
        }

        try {
            if ($type === 'cancellation' || $type === 'reschedule') {
                $this->cancelStale($appointment, $type === 'cancellation' ? 'Appointment cancelled' : 'Appointment rescheduled');
            }

            $setting = $type === 'confirmation' ? 'reminders.confirmations' : 'reminders.cancellations';
            if (! HospitalSettings::bool($setting) || ! $appointment->startsAt()) {
                return [];
            }

            if ($type !== 'cancellation' && $appointment->status !== 'scheduled') {
                return [];
            }

            $created = [];
            foreach ($this->channels() as $channel) {
                if ($log = $this->createLog($appointment, $type, 0, $channel)) {
                    $created[] = $log;
                    $this->dispatch($log);
                }
            }

            return $created;
        } catch (\Throwable $e) {
            Log::error('Appointment notification could not be queued: ' . $e->getMessage());

            return [];
        }
    }

    public function dueReminders(?Carbon $now = null): array
    {
        $now = $now ?: now();
        $offsets = $this->offsets();
        if (empty($offsets) || empty($this->channels())) {
            return [];
        }

        $appointments = Appointment::query()
            ->where('status', 'scheduled')
            ->where('s_time', '>', $now->toDateTimeString())
            ->where('s_time', '<=', $now->copy()->addMinutes(max($offsets))->toDateTimeString())
            ->orderBy('s_time')
            ->get();

        $due = [];
        foreach ($appointments as $appointment) {
            $minutesAway = (int) ceil($now->diffInSeconds($appointment->startsAt(), false) / 60);
            $offset = collect($offsets)->first(fn ($o) => $o >= $minutesAway);
            if ($offset !== null) {
                $due[] = ['appointment' => $appointment, 'offset' => $offset];
            }
        }

        return $due;
    }

    public function queueDueReminders(bool $dryRun = false): array
    {
        $stats = ['due' => 0, 'queued' => 0, 'already' => 0];

        if (! HospitalSettings::bool('reminders.enabled')) {
            return $stats + ['disabled' => true];
        }

        foreach ($this->dueReminders() as $item) {
            $stats['due']++;
            foreach ($this->channels() as $channel) {
                if ($dryRun) {
                    continue;
                }
                $log = $this->createLog($item['appointment'], 'reminder', $item['offset'], $channel);
                if ($log) {
                    $stats['queued']++;
                    $this->deliver($log);
                } else {
                    $stats['already']++;
                }
            }
        }

        return $stats;
    }

    public function dispatchPending(): array
    {
        $stats = ['attempted' => 0];
        $max = max(1, HospitalSettings::int('reminders.max_attempts'));

        AppointmentNotification::where('status', 'sending')
            ->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => 'failed', 'last_error' => 'Delivery was interrupted and will be retried.', 'next_attempt_at' => now()]);

        $ids = AppointmentNotification::query()
            ->whereIn('status', ['pending', 'failed'])
            ->where('attempts', '<', $max)
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')
            ->limit(500)
            ->pluck('id');

        foreach ($ids as $id) {
            $stats['attempted']++;
            $this->deliver(AppointmentNotification::find($id));
        }

        return $stats;
    }

    public function retry(AppointmentNotification $log): AppointmentNotification
    {
        if (in_array($log->status, ['failed', 'skipped'], true)) {
            $log->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => null]);
            $this->deliver($log);
        }

        return $log->fresh();
    }

    public function deliver(?AppointmentNotification $log): ?AppointmentNotification
    {
        if (! $log) {
            return null;
        }

        $claimed = AppointmentNotification::whereKey($log->id)
            ->whereIn('status', ['pending', 'failed'])
            ->update(['status' => 'sending', 'updated_at' => now()]);

        if ($claimed !== 1) {
            return $log->fresh();
        }

        $log->refresh();
        $appointment = Appointment::find($log->appointment_id);

        if ($reason = $this->staleReason($log, $appointment)) {
            $log->update(['status' => 'cancelled', 'last_error' => $reason, 'next_attempt_at' => null]);

            return $log;
        }

        $gateway = $this->gateways[$log->channel] ?? null;
        $patient = Patient::find($log->patient_id);
        $recipient = ($gateway && $patient) ? $gateway->recipientFor($patient) : null;

        if (! $gateway || ! $recipient) {
            $log->update([
                'status' => 'skipped',
                'attempts' => $log->attempts + 1,
                'last_error' => $log->channel === 'sms' ? 'Patient has no usable phone number.' : 'Patient has no valid email address.',
                'next_attempt_at' => null,
            ]);

            return $log;
        }

        try {
            $result = $gateway->send($recipient, $this->subject($log), $log->message);
        } catch (\Throwable $e) {
            $result = DeliveryResult::failed('Unexpected delivery error: ' . mb_substr($e->getMessage(), 0, 300));
        }

        $attempts = $log->attempts + 1;
        $max = max(1, HospitalSettings::int('reminders.max_attempts'));

        if ($result->succeeded()) {
            $log->update([
                'status' => $result->status,
                'attempts' => $attempts,
                'recipient' => $recipient,
                'provider_reference' => $result->reference,
                'last_error' => $result->status === 'logged' ? $result->error : null,
                'sent_at' => $result->status === 'sent' ? now() : null,
                'next_attempt_at' => null,
            ]);
        } else {
            $log->update([
                'status' => 'failed',
                'attempts' => $attempts,
                'recipient' => $recipient,
                'last_error' => mb_substr((string) $result->error, 0, 500),
                'next_attempt_at' => $attempts < $max ? now()->addMinutes(max(1, HospitalSettings::int('reminders.retry_minutes')) * $attempts) : null,
            ]);
        }

        return $log;
    }

    public function message(Appointment $appointment, string $type, int $offset = 0): string
    {
        $patient = Patient::find($appointment->patient);
        $doctor = Doctor::find($appointment->doctor);
        $start = $appointment->startsAt();
        $hospital = $this->hospitalName();
        $name = $patient->name ?? 'Patient';
        $when = $start ? $start->format('l j F Y') . ' at ' . $start->format('H:i') : 'the booked time';
        $with = $doctor ? ' with ' . $doctor->name : '';
        $ref = $appointment->booking_reference ? ' Ref: ' . $appointment->booking_reference . '.' : '';

        return match ($type) {
            'confirmation' => "Dear {$name}, your appointment{$with} at {$hospital} is confirmed for {$when}.{$ref}",
            'cancellation' => "Dear {$name}, your appointment{$with} at {$hospital} on {$when} has been cancelled.{$ref} Contact us to rebook.",
            'reschedule' => "Dear {$name}, your appointment{$with} at {$hospital} has been moved to {$when}.{$ref}",
            default => "Reminder: Dear {$name}, you have an appointment{$with} at {$hospital} on {$when}.{$ref} Please arrive 10 minutes early.",
        };
    }

    private function subject(AppointmentNotification $log): string
    {
        return $this->hospitalName() . ': ' . $log->typeLabel();
    }

    private function createLog(Appointment $appointment, string $type, int $offset, string $channel): ?AppointmentNotification
    {
        $attributes = [
            'appointment_id' => $appointment->id,
            'type' => $type,
            'offset_minutes' => $offset,
            'channel' => $channel,
            'appointment_start' => $appointment->startsAt()->toDateTimeString(),
        ];

        if (AppointmentNotification::where($attributes)->exists()) {
            return null;
        }

        try {
            return AppointmentNotification::create($attributes + [
                'patient_id' => $appointment->patient,
                'message' => $this->message($appointment, $type, $offset),
                'status' => 'pending',
            ]);
        } catch (UniqueConstraintViolationException $e) {
            return null;
        }
    }

    private function cancelStale(Appointment $appointment, string $reason): void
    {
        AppointmentNotification::where('appointment_id', $appointment->id)
            ->whereIn('status', ['pending', 'failed'])
            ->whereIn('type', ['reminder', 'confirmation', 'reschedule'])
            ->update(['status' => 'cancelled', 'last_error' => $reason, 'next_attempt_at' => null]);
    }

    private function staleReason(AppointmentNotification $log, ?Appointment $appointment): ?string
    {
        if (! $appointment) {
            return 'Appointment no longer exists.';
        }

        if ($log->type === 'cancellation') {
            return $appointment->status === 'cancelled' ? null : 'Appointment is no longer cancelled.';
        }

        if ($appointment->status !== 'scheduled') {
            return 'Appointment is ' . $appointment->status . '.';
        }

        if (! $appointment->startsAt() || ! $appointment->startsAt()->equalTo($log->appointment_start)) {
            return 'Appointment was rescheduled.';
        }

        if ($log->type === 'reminder' && $appointment->startsAt()->lte(now())) {
            return 'Appointment time has passed.';
        }

        return null;
    }

    private function dispatch(AppointmentNotification $log): void
    {
        if (config('queue.default') === 'sync') {
            SendAppointmentNotification::dispatchAfterResponse($log->id);

            return;
        }

        SendAppointmentNotification::dispatch($log->id);
    }

    private function hospitalName(): string
    {
        try {
            $name = Schema::hasTable('institute') ? Institute::query()->value('name') : null;
        } catch (\Throwable $e) {
            $name = null;
        }

        return $name ?: (string) config('app.name', 'the hospital');
    }
}
