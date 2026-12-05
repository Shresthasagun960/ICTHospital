<?php

namespace Tests\Feature\Enhancements;

use App\Models\PatientFeedback;
use App\Services\ManagementMetrics;
use App\Support\DateRange;
use App\Support\HospitalSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Enhancements\Concerns\BuildsHospitalRecords;
use Tests\TestCase;

class PatientFeedbackTest extends TestCase
{
    use RefreshDatabase, BuildsHospitalRecords;

    private $doctor;
    private $patient;
    private $account;
    private $visit;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-10 12:00:00'));
        $this->doctor = $this->makeDoctor('Dr Feedback', 'Orthopaedics');
        $this->patient = $this->makePatient('Feedback Patient');
        $this->account = $this->makeAccount($this->patient);
        $this->visit = $this->makeAppointment($this->patient, $this->doctor, '2026-10-08 10:00', ['status' => 'completed']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function submit($appointment, array $data, $account = null)
    {
        return $this->actingAs($account ?: $this->account, 'patient')
            ->post('/portal/appointments/' . $appointment->booking_reference . '/feedback', $data);
    }

    public function test_a_patient_can_rate_a_completed_visit(): void
    {
        $this->submit($this->visit, ['overall_rating' => 4, 'doctor_rating' => 5, 'staff_rating' => 4, 'waiting_rating' => 3, 'comments' => 'Kind <b>staff</b>.'])
            ->assertRedirect('/portal/appointments/' . $this->visit->booking_reference . '/feedback');

        $feedback = PatientFeedback::firstOrFail();
        $this->assertSame($this->doctor->id, (int) $feedback->doctor_id);
        $this->assertSame('Orthopaedics', $feedback->department);
        $this->assertSame(4, $feedback->overall_rating);
        $this->assertSame('Kind staff.', $feedback->comments);
        $this->assertFalse($feedback->needs_attention);
        $this->assertSame('new', $feedback->status);

        $this->actingAs($this->account, 'patient')->get('/portal/appointments/' . $this->visit->booking_reference . '/feedback')
            ->assertOk()->assertSee('we received your feedback');
    }

    public function test_ratings_are_validated_on_the_server(): void
    {
        $this->submit($this->visit, [])->assertSessionHasErrors('overall_rating');
        $this->submit($this->visit, ['overall_rating' => 6])->assertSessionHasErrors('overall_rating');
        $this->submit($this->visit, ['overall_rating' => 0])->assertSessionHasErrors('overall_rating');
        $this->submit($this->visit, ['overall_rating' => 'five'])->assertSessionHasErrors('overall_rating');
        $this->submit($this->visit, ['overall_rating' => 4, 'staff_rating' => 9])->assertSessionHasErrors('staff_rating');
        $this->submit($this->visit, ['overall_rating' => 4, 'comments' => str_repeat('a', 2001)])->assertSessionHasErrors('comments');

        $this->assertSame(0, PatientFeedback::count());
    }

    public function test_feedback_can_only_be_given_once_per_visit(): void
    {
        $this->submit($this->visit, ['overall_rating' => 5])->assertSessionHasNoErrors();
        $this->submit($this->visit, ['overall_rating' => 1])->assertSessionHasErrors('overall_rating');

        $this->assertSame(1, PatientFeedback::count());
        $this->assertSame(5, PatientFeedback::value('overall_rating'));
    }

    public function test_incomplete_and_old_visits_are_not_eligible(): void
    {
        $upcoming = $this->makeAppointment($this->patient, $this->doctor, '2026-10-12 10:00');
        $cancelled = $this->makeAppointment($this->patient, $this->doctor, '2026-10-09 10:00', ['status' => 'cancelled']);
        $old = $this->makeAppointment($this->patient, $this->doctor, '2026-08-01 10:00', ['status' => 'completed']);

        $this->submit($upcoming, ['overall_rating' => 5])->assertSessionHasErrors('overall_rating');
        $this->submit($cancelled, ['overall_rating' => 5])->assertSessionHasErrors('overall_rating');
        $this->submit($old, ['overall_rating' => 5])->assertSessionHasErrors('overall_rating');

        HospitalSettings::set(['feedback.enabled' => 0]);
        $this->submit($this->visit, ['overall_rating' => 5])->assertSessionHasErrors('overall_rating');

        $this->assertSame(0, PatientFeedback::count());
    }

    public function test_a_patient_cannot_rate_someone_elses_visit(): void
    {
        $other = $this->makePatient('Other Feedback Patient');
        $theirs = $this->makeAppointment($other, $this->doctor, '2026-10-08 11:00', ['status' => 'completed']);

        $this->submit($theirs, ['overall_rating' => 1])->assertNotFound();
        $this->actingAs($this->account, 'patient')->get('/portal/appointments/' . $theirs->booking_reference . '/feedback')->assertNotFound();
        $this->assertSame(0, PatientFeedback::count());
    }

    public function test_low_ratings_are_flagged_for_attention(): void
    {
        $this->submit($this->visit, ['overall_rating' => 2, 'comments' => 'Waited two hours'])->assertSessionHasNoErrors();

        $this->assertTrue(PatientFeedback::firstOrFail()->needs_attention);
    }

    public function test_staff_need_permission_to_read_feedback_and_can_filter_it(): void
    {
        $this->submit($this->visit, ['overall_rating' => 2, 'comments' => 'Waited two hours'])->assertSessionHasNoErrors();
        $second = $this->makeAppointment($this->makePatient('Happy Patient'), $this->makeDoctor('Dr Other', 'Paediatrics'), '2026-10-09 09:00', ['status' => 'completed']);
        PatientFeedback::create(['appointment_id' => $second->id, 'patient_id' => $second->patient, 'doctor_id' => $second->doctor, 'department' => 'Paediatrics', 'overall_rating' => 5, 'comments' => 'Excellent care']);

        $admin = $this->staff();
        $this->actingAs($admin)->get('/feedback?range=last30')->assertOk()->assertSee('Waited two hours')->assertSee('Excellent care')->assertSee('3.50');
        $this->actingAs($admin)->get('/feedback?range=last30&department=Paediatrics')->assertSee('Excellent care')->assertDontSee('Waited two hours');
        $this->actingAs($admin)->get('/feedback?range=last30&attention=1')->assertSee('Waited two hours')->assertDontSee('Excellent care');
        $this->actingAs($admin)->get('/feedback?range=last30&rating=5')->assertSee('Excellent care')->assertDontSee('Waited two hours');

        $receptionist = $this->staff('Receptionist', 'desk.user');
        $this->actingAs($receptionist)->get('/feedback')->assertRedirect('/no-permission');
        $this->grant('receptionist', ['feedback_view']);
        $this->actingAs($receptionist)->get('/feedback')->assertOk();
    }

    public function test_moderation_marks_reviewed_and_can_hide_from_averages(): void
    {
        $this->submit($this->visit, ['overall_rating' => 1, 'comments' => 'Abusive text'])->assertSessionHasNoErrors();
        $feedback = PatientFeedback::firstOrFail();

        $viewer = $this->staff('Doctor', 'doc.user');
        $this->grant('doctor', ['feedback_view']);
        $this->actingAs($viewer)->post('/feedback/' . $feedback->id . '/review', ['moderation_note' => 'x'])->assertRedirect('/no-permission');

        $this->actingAs($this->staff())->post('/feedback/' . $feedback->id . '/review', ['moderation_note' => 'Called patient', 'is_hidden' => 1])
            ->assertRedirect('/feedback/' . $feedback->id);

        $feedback->refresh();
        $this->assertSame('reviewed', $feedback->status);
        $this->assertTrue($feedback->is_hidden);
        $this->assertNotNull($feedback->reviewed_by);
        $this->assertSame(0, ManagementMetrics::for(DateRange::preset('month'))->feedback()['count']);
    }

    public function test_feedback_exports_to_csv(): void
    {
        $this->submit($this->visit, ['overall_rating' => 3, 'comments' => '=HYPERLINK("x")'])->assertSessionHasNoErrors();

        $response = $this->actingAs($this->staff())->get('/feedback/export?range=last30');
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Dr Feedback', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }
}
