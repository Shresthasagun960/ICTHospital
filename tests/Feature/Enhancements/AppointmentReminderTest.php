<?php

namespace Tests\Feature\Enhancements;

use App\Models\AppointmentNotification;
use App\Services\Notifications\AppointmentNotifier;
use App\Services\Notifications\IctcoreSmsGateway;
use App\Services\Notifications\MailGateway;
use App\Support\HospitalSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Enhancements\Concerns\BuildsHospitalRecords;
use Tests\Feature\Enhancements\Concerns\FakeGateway;
use Tests\TestCase;

class AppointmentReminderTest extends TestCase
{
    use RefreshDatabase, BuildsHospitalRecords;

    private $doctor;
    private $patient;
    private FakeGateway $sms;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-05 08:00:00'));
        HospitalSettings::set(['reminders.channels' => 'sms', 'reminders.confirmations' => 0, 'reminders.cancellations' => 0]);
        $this->doctor = $this->makeDoctor('Dr Reminder', 'ENT');
        $this->patient = $this->makePatient('Reminder Patient', ['phone' => '03001234567', 'email' => 'reminder@example.test']);
        $this->sms = new FakeGateway('sms', true);
        app(AppointmentNotifier::class)->useGateway($this->sms);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function notifier(): AppointmentNotifier
    {
        return app(AppointmentNotifier::class);
    }

    public function test_the_due_interval_is_the_nearest_one_not_yet_passed(): void
    {
        $in10h = $this->makeAppointment($this->patient, $this->doctor, '2026-10-05 18:00');
        $in23h = $this->makeAppointment($this->makePatient('B'), $this->doctor, '2026-10-06 07:00');
        $in90m = $this->makeAppointment($this->makePatient('C'), $this->doctor, '2026-10-05 09:30');
        $this->makeAppointment($this->makePatient('D'), $this->doctor, '2026-10-06 14:00');
        $this->makeAppointment($this->makePatient('E'), $this->doctor, '2026-10-05 07:00');

        $due = collect($this->notifier()->dueReminders())->mapWithKeys(fn ($d) => [$d['appointment']->id => $d['offset']])->all();

        $this->assertSame([$in90m->id => 120, $in10h->id => 720, $in23h->id => 1440], $due);
    }

    public function test_the_command_sends_once_per_interval_and_is_safe_to_rerun(): void
    {
        $appointment = $this->makeAppointment($this->patient, $this->doctor, '2026-10-05 18:00');

        $this->artisan('hospital:appointment-reminder')->assertSuccessful();
        $this->artisan('hospital:appointment-reminder')->assertSuccessful();

        $logs = AppointmentNotification::where('appointment_id', $appointment->id)->get();
        $this->assertCount(1, $logs);
        $this->assertSame('sent', $logs[0]->status);
        $this->assertSame(720, $logs[0]->offset_minutes);
        $this->assertCount(1, $this->sms->sent);
        $this->assertStringContainsString('Reminder Patient', $this->sms->sent[0]['message']);
        $this->assertStringContainsString('Dr Reminder', $this->sms->sent[0]['message']);
        $this->assertStringContainsString('18:00', $this->sms->sent[0]['message']);

        Carbon::setTestNow(Carbon::parse('2026-10-05 16:30:00'));
        $this->artisan('hospital:appointment-reminder')->assertSuccessful();
        $this->assertSame([720, 120], AppointmentNotification::where('appointment_id', $appointment->id)->orderBy('id')->pluck('offset_minutes')->all());
    }

    public function test_the_database_refuses_a_duplicate_notification_row(): void
    {
        $appointment = $this->makeAppointment($this->patient, $this->doctor, '2026-10-05 18:00');
        $row = ['appointment_id' => $appointment->id, 'patient_id' => $this->patient->id, 'type' => 'reminder', 'offset_minutes' => 720, 'channel' => 'sms', 'appointment_start' => '2026-10-05 18:00:00', 'message' => 'x', 'status' => 'pending'];
        AppointmentNotification::create($row);

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        AppointmentNotification::create($row);
    }

    public function test_intervals_are_configurable(): void
    {
        HospitalSettings::set(['reminders.offsets' => '60']);
        $this->makeAppointment($this->patient, $this->doctor, '2026-10-05 18:00');
        $soon = $this->makeAppointment($this->makePatient('Soon', ['phone' => '03007777777']), $this->doctor, '2026-10-05 08:45');

        $this->artisan('hospital:appointment-reminder')->assertSuccessful();

        $this->assertSame([$soon->id], AppointmentNotification::pluck('appointment_id')->all());
        $this->assertSame(60, AppointmentNotification::value('offset_minutes'));
    }

    public function test_switching_reminders_off_queues_nothing(): void
    {
        HospitalSettings::set(['reminders.enabled' => 0]);
        $this->makeAppointment($this->patient, $this->doctor, '2026-10-05 18:00');

        $this->artisan('hospital:appointment-reminder')->expectsOutputToContain('switched off')->assertSuccessful();

        $this->assertSame(0, AppointmentNotification::count());
    }

    public function test_cancelled_appointments_are_not_reminded_and_pending_reminders_are_cancelled(): void
    {
        $cancelled = $this->makeAppointment($this->patient, $this->doctor, '2026-10-05 18:00', ['status' => 'cancelled']);
        $this->artisan('hospital:appointment-reminder');
        $this->assertSame(0, AppointmentNotification::where('appointment_id', $cancelled->id)->count());

        $this->notifier()->useGateway(new FakeGateway('sms', false));
        $live = $this->makeAppointment($this->makePatient('Live', ['phone' => '03005555555']), $this->doctor, '2026-10-05 19:00');
        $this->artisan('hospital:appointment-reminder', ['--no-retry' => true]);
        $this->assertSame('failed', AppointmentNotification::where('appointment_id', $live->id)->value('status'));

        $live->update(['status' => 'cancelled']);
        $this->notifier()->queueEvent($live->fresh(), 'cancellation');

        $this->assertSame('cancelled', AppointmentNotification::where('appointment_id', $live->id)->where('type', 'reminder')->value('status'));
    }

    public function test_a_rescheduled_appointment_gets_a_reminder_for_its_new_time(): void
    {
        $appointment = $this->makeAppointment($this->patient, $this->doctor, '2026-10-05 18:00');
        $this->artisan('hospital:appointment-reminder');

        $appointment->update(['s_time' => '2026-10-05 19:00:00', 'e_time' => '2026-10-05 19:30:00', 'time_slot' => '19:00 - 19:30']);
        $this->artisan('hospital:appointment-reminder');

        $starts = AppointmentNotification::where('appointment_id', $appointment->id)->orderBy('id')->pluck('appointment_start')->map->format('H:i')->all();
        $this->assertSame(['18:00', '19:00'], $starts);
    }

    public function test_a_stale_reminder_is_not_delivered_after_the_appointment_moves(): void
    {
        $appointment = $this->makeAppointment($this->patient, $this->doctor, '2026-10-05 18:00');
        $log = AppointmentNotification::create([
            'appointment_id' => $appointment->id, 'patient_id' => $this->patient->id, 'type' => 'reminder', 'offset_minutes' => 720,
            'channel' => 'sms', 'appointment_start' => '2026-10-05 18:00:00', 'message' => 'old time', 'status' => 'pending',
        ]);
        $appointment->update(['s_time' => '2026-10-06 09:00:00', 'e_time' => '2026-10-06 09:30:00']);

        $this->notifier()->deliver($log);

        $this->assertSame('cancelled', $log->fresh()->status);
        $this->assertCount(0, $this->sms->sent);
    }

    public function test_failures_are_recorded_and_retried_up_to_the_limit(): void
    {
        HospitalSettings::set(['reminders.max_attempts' => 2, 'reminders.retry_minutes' => 10]);
        $failing = new FakeGateway('sms', false);
        $this->notifier()->useGateway($failing);
        $appointment = $this->makeAppointment($this->patient, $this->doctor, '2026-10-05 18:00');

        $this->artisan('hospital:appointment-reminder');
        $log = AppointmentNotification::where('appointment_id', $appointment->id)->firstOrFail();
        $this->assertSame('failed', $log->status);
        $this->assertSame(1, $log->attempts);
        $this->assertSame('Provider rejected the message', $log->last_error);
        $this->assertSame('2026-10-05 08:10:00', $log->next_attempt_at->toDateTimeString());

        $this->artisan('hospital:appointment-reminder');
        $this->assertSame(1, $log->fresh()->attempts);

        Carbon::setTestNow(Carbon::parse('2026-10-05 08:11:00'));
        $this->artisan('hospital:appointment-reminder');
        $this->assertSame(2, $log->fresh()->attempts);
        $this->assertNull($log->fresh()->next_attempt_at);

        Carbon::setTestNow(Carbon::parse('2026-10-05 09:00:00'));
        $this->artisan('hospital:appointment-reminder');
        $this->assertSame(2, $log->fresh()->attempts);
        $this->assertCount(2, $failing->sent);

        $this->notifier()->useGateway($this->sms);
        $this->assertSame('sent', $this->notifier()->retry($log->fresh())->status);
    }

    public function test_sms_without_a_configured_provider_is_failed_and_never_reported_as_sent(): void
    {
        $this->notifier()->useGateway(app(IctcoreSmsGateway::class));
        $appointment = $this->makeAppointment($this->patient, $this->doctor, '2026-10-05 18:00');

        $this->artisan('hospital:appointment-reminder')->expectsOutputToContain('SMS provider is not configured');

        $log = AppointmentNotification::where('appointment_id', $appointment->id)->firstOrFail();
        $this->assertSame('failed', $log->status);
        $this->assertNull($log->sent_at);
        $this->assertStringContainsString('not configured', $log->last_error);
    }

    public function test_email_on_the_log_transport_is_recorded_as_logged_only(): void
    {
        HospitalSettings::set(['reminders.channels' => 'email']);
        $this->notifier()->useGateway(app(MailGateway::class));
        config(['mail.default' => 'log']);
        $appointment = $this->makeAppointment($this->patient, $this->doctor, '2026-10-05 18:00');

        $this->artisan('hospital:appointment-reminder');

        $log = AppointmentNotification::where('appointment_id', $appointment->id)->firstOrFail();
        $this->assertSame('logged', $log->status);
        $this->assertNull($log->sent_at);
    }

    public function test_email_on_a_real_transport_is_sent(): void
    {
        HospitalSettings::set(['reminders.channels' => 'email']);
        $this->notifier()->useGateway(app(MailGateway::class));
        config(['mail.default' => 'smtp']);
        Mail::fake();
        $appointment = $this->makeAppointment($this->patient, $this->doctor, '2026-10-05 18:00');

        $this->artisan('hospital:appointment-reminder');

        $log = AppointmentNotification::where('appointment_id', $appointment->id)->firstOrFail();
        $this->assertSame('sent', $log->status);
        $this->assertSame('reminder@example.test', $log->recipient);
        $this->assertNotNull($log->sent_at);
    }

    public function test_patients_without_contact_details_are_skipped(): void
    {
        $nophone = $this->makePatient('No Phone Patient', ['phone' => '']);
        $appointment = $this->makeAppointment($nophone, $this->doctor, '2026-10-05 18:00');

        $this->artisan('hospital:appointment-reminder');

        $log = AppointmentNotification::where('appointment_id', $appointment->id)->firstOrFail();
        $this->assertSame('skipped', $log->status);
        $this->assertCount(0, $this->sms->sent);
    }

    public function test_confirmation_is_sent_when_staff_book_an_appointment(): void
    {
        HospitalSettings::set(['reminders.confirmations' => 1]);
        $this->actingAs($this->staff())->post('/appointments', [
            'patient' => $this->patient->id, 'doctor' => $this->doctor->id, 'date' => '2026-10-06', 'start' => '10:00',
            'minutes' => 15, 'status' => 'scheduled',
        ])->assertSessionHasNoErrors();

        $this->assertSame('sent', AppointmentNotification::where('type', 'confirmation')->value('status'));
        $this->assertStringContainsString('confirmed', $this->sms->sent[0]['message']);
    }

    public function test_admins_can_configure_reminders_with_validation(): void
    {
        $admin = $this->staff();

        $this->actingAs($admin)->get('/notifications/settings')->assertOk()->assertSee('Reminder intervals');
        $this->actingAs($admin)->post('/notifications/settings', [
            'enabled' => 1, 'offsets' => ['5'], 'channels' => ['sms'], 'max_attempts' => 3, 'retry_minutes' => 15, 'country_code' => '92',
        ])->assertSessionHasErrors('offsets.0');

        $this->actingAs($admin)->post('/notifications/settings', [
            'enabled' => 1, 'confirmations' => 1, 'cancellations' => 0, 'offsets' => ['120', '', '1440'], 'channels' => ['email'],
            'max_attempts' => 4, 'retry_minutes' => 20, 'country_code' => '44',
        ])->assertRedirect('/notifications/settings');

        HospitalSettings::flush();
        $this->assertSame('1440,120', HospitalSettings::get('reminders.offsets'));
        $this->assertSame('email', HospitalSettings::get('reminders.channels'));
        $this->assertSame('0', HospitalSettings::get('reminders.cancellations'));
    }

    public function test_notification_history_shows_status_and_is_permission_gated(): void
    {
        $appointment = $this->makeAppointment($this->patient, $this->doctor, '2026-10-05 18:00');
        $this->artisan('hospital:appointment-reminder');

        $this->actingAs($this->staff())->get('/notifications')->assertOk()->assertSee('Reminder Patient')->assertSee('12-hour reminder')->assertSee('Sent');

        $nurse = $this->staff('Nurse', 'nurse.user');
        $this->actingAs($nurse)->get('/notifications')->assertRedirect('/no-permission');
        $this->actingAs($nurse)->post('/notifications/settings', [])->assertRedirect('/no-permission');
    }
}
