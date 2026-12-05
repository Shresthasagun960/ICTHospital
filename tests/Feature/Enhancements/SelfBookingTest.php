<?php

namespace Tests\Feature\Enhancements;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\SlotBlock;
use App\Services\AppointmentBookingService;
use App\Support\HospitalSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Enhancements\Concerns\BuildsHospitalRecords;
use Tests\TestCase;

class SelfBookingTest extends TestCase
{
    use RefreshDatabase, BuildsHospitalRecords;

    private string $day = '2026-10-06';
    private $doctor;
    private $patient;
    private $account;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-05 08:00:00'));
        $this->doctor = $this->makeDoctor('Dr Amal Rahman', 'Cardiology');
        $this->weeklySlots($this->doctor, $this->day);
        $this->patient = $this->makePatient('Portal Patient One', ['phone' => '03001112222', 'email' => 'one@example.test', 'birthdate' => '1990-04-12']);
        $this->account = $this->makeAccount($this->patient, 'one@example.test');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function book(array $overrides = [])
    {
        return $this->actingAs($this->account, 'patient')->post('/portal/book', array_merge([
            'doctor' => $this->doctor->id, 'date' => $this->day, 'time' => '09:30',
        ], $overrides));
    }

    public function test_a_new_patient_can_register_and_gets_a_hospital_record(): void
    {
        $response = $this->post('/portal/register', [
            'name' => 'Synthetic New Patient', 'email' => 'NEW@example.test', 'phone' => '0301 555 6666',
            'birthdate' => '1985-01-20', 'sex' => 'Female', 'password' => 'Secret123',
            'password_confirmation' => 'Secret123', 'consent' => '1',
        ]);

        $response->assertRedirect('/portal');
        $account = PatientAccount::where('email', 'new@example.test')->firstOrFail();
        $this->assertSame('online portal', $account->patient->how_added);
        $this->assertNotEmpty($account->patient->patient_id);
        $this->assertAuthenticatedAs($account, 'patient');
        $this->assertNotSame('Secret123', $account->getRawOriginal('password'));
    }

    public function test_registration_validates_input_and_rejects_bots(): void
    {
        $this->post('/portal/register', [
            'name' => 'X', 'email' => 'not-an-email', 'phone' => 'abc', 'birthdate' => now()->addDay()->toDateString(),
            'password' => 'short', 'password_confirmation' => 'different',
        ])->assertSessionHasErrors(['name', 'email', 'phone', 'birthdate', 'password', 'consent']);

        $this->post('/portal/register', [
            'name' => 'Bot Name', 'email' => 'bot@example.test', 'phone' => '0300 111 2222', 'birthdate' => '1990-01-01',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'consent' => '1', 'website' => 'http://spam.test',
        ])->assertSessionHasErrors('website');

        $this->assertSame(0, PatientAccount::where('email', 'bot@example.test')->count());
    }

    public function test_an_existing_patient_can_link_only_with_matching_details(): void
    {
        $existing = $this->makePatient('Front Desk Patient', ['phone' => '0300-7654321', 'birthdate' => '1978-09-30']);

        $this->post('/portal/link', [
            'patient_id' => $existing->patient_id, 'phone' => '03007654321', 'birthdate' => '1978-09-29',
            'email' => 'fd@example.test', 'password' => 'Secret123', 'password_confirmation' => 'Secret123',
        ])->assertSessionHasErrors('patient_id');
        $this->assertSame(0, PatientAccount::where('patient_id', $existing->id)->count());

        $this->post('/portal/link', [
            'patient_id' => $existing->patient_id, 'phone' => '+92 300 7654321', 'birthdate' => '1978-09-30',
            'email' => 'fd@example.test', 'password' => 'Secret123', 'password_confirmation' => 'Secret123',
        ])->assertRedirect('/portal/appointments');
        $this->assertSame(1, PatientAccount::where('patient_id', $existing->id)->count());
    }

    public function test_patient_login_and_logout(): void
    {
        $this->post('/portal/login', ['email' => 'one@example.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/portal/login', ['email' => 'one@example.test', 'password' => 'Secret123'])->assertRedirect('/portal/appointments');
        $this->assertAuthenticatedAs($this->account, 'patient');
        $this->post('/portal/logout')->assertRedirect('/portal');
        $this->assertGuest('patient');
    }

    public function test_the_portal_lists_only_bookable_doctors_without_private_contact_details(): void
    {
        $unscheduled = $this->makeDoctor('Dr Without Slots', 'Dermatology');

        $this->get('/portal')
            ->assertOk()
            ->assertSee('Dr Amal Rahman')
            ->assertSee('Cardiology')
            ->assertDontSee('Dr Without Slots')
            ->assertDontSee('private@example.test')
            ->assertDontSee('0300-0000000');

        $this->get('/portal?department=Dermatology')->assertDontSee('Dr Amal Rahman');
        $this->get('/portal/doctors/' . $unscheduled->id)->assertNotFound();
        $this->get('/portal/doctors/' . $this->doctor->id . '?date=' . $this->day)->assertOk()->assertSee('09:30');
    }

    public function test_only_genuinely_free_slots_are_offered(): void
    {
        $other = $this->makePatient('Other Patient');
        $this->makeAppointment($other, $this->doctor, $this->day . ' 10:00');
        SlotBlock::create(['doctor_id' => $this->doctor->id, 'date' => $this->day, 'start_time' => '11:00', 'end_time' => '12:00', 'reason' => 'Ward round']);

        $slots = collect($this->getJson('/portal/slots?doctor=' . $this->doctor->id . '&date=' . $this->day)->assertOk()->json('slots'))->pluck('start')->all();

        $this->assertSame(['09:00', '09:30', '10:30'], $slots);
        $this->assertSame([], $this->getJson('/portal/slots?doctor=' . $this->doctor->id . '&date=2026-10-07')->json('slots'));
        $this->assertSame([], $this->getJson('/portal/slots?doctor=' . $this->doctor->id . '&date=2026-12-30')->json('slots'));
        $this->getJson('/portal/slots?doctor=abc&date=nope')->assertStatus(422);
    }

    public function test_minimum_notice_hides_slots_that_start_too_soon(): void
    {
        Carbon::setTestNow(Carbon::parse($this->day . ' 08:15:00'));
        HospitalSettings::set(['booking.min_hours_notice' => 2]);

        $slots = collect(app(AppointmentBookingService::class)->availableSlots($this->doctor->id, $this->day))->pluck('start')->all();

        $this->assertSame(['10:30', '11:00', '11:30'], $slots);
    }

    public function test_a_patient_can_book_an_available_slot_and_gets_a_reference(): void
    {
        $response = $this->book();

        $appointment = Appointment::where('patient', $this->patient->id)->firstOrFail();
        $response->assertRedirect('/portal/appointments/' . $appointment->booking_reference);
        $this->assertSame('portal', $appointment->source);
        $this->assertSame('scheduled', $appointment->status);
        $this->assertSame($this->day . ' 09:30:00', (string) $appointment->s_time);
        $this->assertSame($this->day . ' 10:00:00', (string) $appointment->e_time);
        $this->assertMatchesRegularExpression('/^BK-\d{6}-[A-Z2-9]{5}$/', $appointment->booking_reference);

        $this->actingAs($this->account, 'patient')->get('/portal/appointments/' . $appointment->booking_reference)
            ->assertOk()->assertSee('Appointment confirmed')->assertSee($appointment->booking_reference);

        $this->assertDatabaseHas('appointment_notification', ['appointment_id' => $appointment->id, 'type' => 'confirmation']);
    }

    public function test_booking_requires_a_signed_in_patient(): void
    {
        $this->post('/portal/book', ['doctor' => $this->doctor->id, 'date' => $this->day, 'time' => '09:30'])->assertRedirect('/portal/login');
        $this->get('/portal/appointments')->assertRedirect('/portal/login');
        $this->assertSame(0, Appointment::count());
    }

    public function test_staff_session_does_not_grant_portal_access(): void
    {
        $this->actingAs($this->staff())->get('/portal/appointments')->assertRedirect('/portal/login');
    }

    public function test_invalid_and_unavailable_slots_are_refused(): void
    {
        $this->book(['time' => '9am'])->assertSessionHasErrors('time');
        $this->book(['time' => '13:00'])->assertSessionHasErrors('slot');
        $this->book(['time' => '09:15'])->assertSessionHasErrors('slot');
        $this->book(['date' => '2026-10-04'])->assertSessionHasErrors('slot');

        SlotBlock::create(['doctor_id' => $this->doctor->id, 'date' => $this->day, 'start_time' => null, 'end_time' => null, 'reason' => 'Leave']);
        $this->book()->assertSessionHasErrors('slot');

        $this->assertSame(0, Appointment::count());
    }

    public function test_a_slot_taken_by_another_patient_cannot_be_double_booked(): void
    {
        $rival = $this->makePatient('Rival Patient', ['phone' => '03009998888']);
        $rivalAccount = $this->makeAccount($rival);

        $this->actingAs($rivalAccount, 'patient')->post('/portal/book', ['doctor' => $this->doctor->id, 'date' => $this->day, 'time' => '09:30'])->assertSessionHasNoErrors();
        $this->book()->assertSessionHasErrors('slot');

        $this->assertSame(1, Appointment::where('s_time', $this->day . ' 09:30:00')->count());
    }

    public function test_back_to_back_requests_for_the_same_slot_yield_one_booking(): void
    {
        $service = app(AppointmentBookingService::class);
        $second = $this->makePatient('Second Patient');
        $results = [];

        foreach ([$this->patient, $second] as $who) {
            try {
                $service->bookForPatient($who, $this->doctor->id, $this->day, '11:00');
                $results[] = 'booked';
            } catch (ValidationException $e) {
                $results[] = 'refused';
            }
        }

        $this->assertSame(['booked', 'refused'], $results);
        $this->assertSame(1, Appointment::where('s_time', $this->day . ' 11:00:00')->whereNotIn('status', ['cancelled'])->count());
    }

    public function test_duplicate_bookings_by_the_same_patient_are_prevented(): void
    {
        $this->book(['time' => '09:00'])->assertSessionHasNoErrors();
        $this->book(['time' => '10:30'])->assertSessionHasErrors('slot');

        $this->assertSame(1, Appointment::where('patient', $this->patient->id)->count());
    }

    public function test_the_limit_on_upcoming_bookings_is_enforced(): void
    {
        HospitalSettings::set(['booking.max_active_bookings' => 1]);
        $second = $this->makeDoctor('Dr Second', 'Neurology');
        $this->weeklySlots($second, $this->day);

        $this->book()->assertSessionHasNoErrors();
        $this->book(['doctor' => $second->id, 'time' => '11:00'])->assertSessionHasErrors('slot');
    }

    public function test_switching_online_booking_off_blocks_new_bookings(): void
    {
        HospitalSettings::set(['booking.enabled' => 0]);

        $this->book()->assertSessionHasErrors('slot');
        $this->get('/portal')->assertSee('Online booking is switched off');
    }

    public function test_a_patient_cannot_see_or_change_another_patients_appointment(): void
    {
        $other = $this->makePatient('Somebody Else');
        $theirs = $this->makeAppointment($other, $this->doctor, $this->day . ' 11:30', ['source' => 'portal']);

        $this->actingAs($this->account, 'patient')->get('/portal/appointments/' . $theirs->booking_reference)->assertNotFound();
        $this->actingAs($this->account, 'patient')->post('/portal/appointments/' . $theirs->booking_reference . '/cancel')->assertNotFound();
        $this->actingAs($this->account, 'patient')->post('/portal/appointments/' . $theirs->booking_reference . '/reschedule', ['date' => $this->day, 'time' => '09:00'])->assertNotFound();
        $this->actingAs($this->account, 'patient')->get('/portal/appointments')->assertDontSee('Somebody Else')->assertDontSee($theirs->booking_reference);

        $this->assertSame('scheduled', $theirs->fresh()->status);
    }

    public function test_cancellation_follows_the_policy_and_frees_the_slot(): void
    {
        $this->book()->assertSessionHasNoErrors();
        $appointment = Appointment::firstOrFail();

        $this->actingAs($this->account, 'patient')->post('/portal/appointments/' . $appointment->booking_reference . '/cancel', ['reason' => 'Feeling better'])
            ->assertRedirect('/portal/appointments/' . $appointment->booking_reference);

        $appointment->refresh();
        $this->assertSame('cancelled', $appointment->status);
        $this->assertSame('Feeling better', $appointment->cancellation_reason);
        $this->assertNotNull($appointment->cancelled_at);
        $this->assertContains('09:30', collect(app(AppointmentBookingService::class)->availableSlots($this->doctor->id, $this->day))->pluck('start')->all());
        $this->assertDatabaseHas('appointment_notification', ['appointment_id' => $appointment->id, 'type' => 'cancellation']);
    }

    public function test_cancellation_is_refused_inside_the_cut_off(): void
    {
        $this->book()->assertSessionHasNoErrors();
        $appointment = Appointment::firstOrFail();
        Carbon::setTestNow(Carbon::parse($this->day . ' 07:00:00'));

        $this->actingAs($this->account, 'patient')->post('/portal/appointments/' . $appointment->booking_reference . '/cancel')->assertSessionHasErrors('appointment');
        $this->assertSame('scheduled', $appointment->fresh()->status);
    }

    public function test_rescheduling_moves_the_booking_and_is_limited(): void
    {
        HospitalSettings::set(['booking.max_reschedules' => 1]);
        $this->book()->assertSessionHasNoErrors();
        $appointment = Appointment::firstOrFail();
        $url = '/portal/appointments/' . $appointment->booking_reference . '/reschedule';

        $this->actingAs($this->account, 'patient')->post($url, ['date' => $this->day, 'time' => '11:00'])->assertSessionHasNoErrors();
        $appointment->refresh();
        $this->assertSame($this->day . ' 11:00:00', (string) $appointment->s_time);
        $this->assertSame(1, (int) $appointment->reschedule_count);
        $this->assertDatabaseHas('appointment_notification', ['appointment_id' => $appointment->id, 'type' => 'reschedule']);

        $this->actingAs($this->account, 'patient')->post($url, ['date' => $this->day, 'time' => '09:00'])->assertSessionHasErrors('slot');
        $this->assertSame($this->day . ' 11:00:00', (string) $appointment->fresh()->s_time);
    }

    public function test_rescheduling_to_an_occupied_slot_is_refused(): void
    {
        $this->makeAppointment($this->makePatient('Booked Already'), $this->doctor, $this->day . ' 10:00');
        $this->book()->assertSessionHasNoErrors();
        $appointment = Appointment::where('patient', $this->patient->id)->firstOrFail();

        $this->actingAs($this->account, 'patient')
            ->post('/portal/appointments/' . $appointment->booking_reference . '/reschedule', ['date' => $this->day, 'time' => '10:00'])
            ->assertSessionHasErrors('slot');
    }

    public function test_patients_see_upcoming_and_previous_appointments(): void
    {
        $past = $this->makeAppointment($this->patient, $this->doctor, '2026-09-28 09:00', ['status' => 'completed']);
        $this->book()->assertSessionHasNoErrors();

        $this->actingAs($this->account, 'patient')->get('/portal/appointments')
            ->assertOk()->assertSee('Upcoming')->assertSee('Previous and cancelled')->assertSee($past->booking_reference)->assertSee('Rate this visit');
    }

    public function test_online_bookings_are_visible_to_staff_with_a_source_filter(): void
    {
        $this->book()->assertSessionHasNoErrors();
        $this->makeAppointment($this->makePatient('Walk In Person'), $this->doctor, $this->day . ' 11:00');
        $reference = Appointment::where('source', 'portal')->value('booking_reference');

        $this->actingAs($this->staff())->get('/appointments?date=' . $this->day . '&source=portal')
            ->assertOk()->assertSee('Portal Patient One')->assertSee('Online')->assertSee($reference)->assertDontSee('Walk In Person');
    }
}
