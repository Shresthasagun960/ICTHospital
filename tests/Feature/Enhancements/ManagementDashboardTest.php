<?php

namespace Tests\Feature\Enhancements;

use App\Models\AppointmentNotification;
use App\Models\HospitalBranch;
use App\Models\PatientFeedback;
use App\Services\DepositLedger;
use App\Services\ManagementMetrics;
use App\Services\PharmacyAlerts;
use App\Support\DateRange;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Enhancements\Concerns\BuildsHospitalRecords;
use Tests\TestCase;

class ManagementDashboardTest extends TestCase
{
    use RefreshDatabase, BuildsHospitalRecords;

    private $admin;
    private $north;
    private $south;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-20 12:00:00'));
        $this->admin = $this->staff();
        $this->actingAs($this->admin);
        $this->north = HospitalBranch::create(['name' => 'North Site', 'active' => true]);
        $this->south = HospitalBranch::create(['name' => 'South Site', 'active' => true]);
        $this->seedHospital();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function seedHospital(): void
    {
        $cardio = $this->makeDoctor('Dr Cardio', 'Cardiology');
        $neuro = $this->makeDoctor('Dr Neuro', 'Neurology');
        $this->weeklySlots($cardio, '2026-10-19', '09:00', '13:00', 30);

        $p1 = $this->makePatient('Metric One', ['add_date' => '2026-10-02']);
        $p2 = $this->makePatient('Metric Two', ['add_date' => '2026-10-15']);
        $p3 = $this->makePatient('Metric Three', ['add_date' => '2026-09-10']);

        $this->makeAppointment($p1, $cardio, '2026-10-19 09:00', ['status' => 'completed', 'branch_id' => $this->north->id]);
        $this->makeAppointment($p2, $cardio, '2026-10-19 09:30', ['status' => 'no show', 'branch_id' => $this->north->id]);
        $this->makeAppointment($p3, $cardio, '2026-10-19 10:00', ['status' => 'cancelled', 'branch_id' => $this->south->id]);
        $this->makeAppointment($p1, $neuro, '2026-10-20 11:00', ['status' => 'scheduled', 'source' => 'portal', 'branch_id' => $this->south->id]);
        $this->makeAppointment($p2, $neuro, '2026-10-05 11:00', ['status' => 'completed', 'branch_id' => $this->south->id]);
        $this->makeAppointment($p3, $neuro, '2026-09-15 11:00', ['status' => 'completed']);

        DB::table('bed')->insert([
            ['category' => 'General', 'number' => 'G1', 'description' => '', 'status' => ''],
            ['category' => 'General', 'number' => 'G2', 'description' => '', 'status' => ''],
            ['category' => 'ICU', 'number' => 'I1', 'description' => '', 'status' => ''],
            ['category' => 'ICU', 'number' => 'I2', 'description' => '', 'status' => ''],
        ]);
        $beds = DB::table('bed')->orderBy('id')->pluck('id');
        DB::table('alloted_bed')->insert([
            ['bed_id' => $beds[0], 'patient' => $p1->id, 'a_time' => '2026-10-18 10:00:00', 'd_time' => null, 'number' => 'G1', 'category' => 'General', 'status' => '', 'x' => ''],
            ['bed_id' => $beds[2], 'patient' => $p2->id, 'a_time' => '2026-10-10 10:00:00', 'd_time' => null, 'number' => 'I1', 'category' => 'ICU', 'status' => '', 'x' => ''],
            ['bed_id' => $beds[3], 'patient' => $p3->id, 'a_time' => '2026-09-01 10:00:00', 'd_time' => '2026-10-03 10:00:00', 'number' => 'I2', 'category' => 'ICU', 'status' => '', 'x' => ''],
        ]);

        $inv1 = $this->makeInvoice($p1, 1000, ['date' => '2026-10-19', 'branch_id' => $this->north->id]);
        $inv2 = $this->makeInvoice($p2, 500, ['date' => '2026-10-19', 'branch_id' => $this->south->id]);
        $inv1->payments()->create(['amount' => 600, 'method' => 'Cash', 'paid_at' => '2026-10-19 10:00:00']);
        $inv2->payments()->create(['amount' => 500, 'method' => 'Card', 'paid_at' => '2026-10-19 11:00:00']);
        $inv1->payments()->create(['amount' => 50, 'method' => 'Write-off', 'paid_at' => '2026-10-19 12:00:00']);

        app(DepositLedger::class)->record($p3, ['amount' => 2000, 'method' => 'Cash']);

        $visit = \App\Models\Appointment::where('status', 'completed')->where('patient', $p1->id)->first();
        PatientFeedback::create(['appointment_id' => $visit->id, 'patient_id' => $p1->id, 'doctor_id' => $cardio->id, 'department' => 'Cardiology', 'branch_id' => $this->north->id, 'overall_rating' => 4, 'staff_rating' => 5]);
        $other = \App\Models\Appointment::where('status', 'completed')->where('patient', $p2->id)->first();
        PatientFeedback::create(['appointment_id' => $other->id, 'patient_id' => $p2->id, 'doctor_id' => $neuro->id, 'department' => 'Neurology', 'branch_id' => $this->south->id, 'overall_rating' => 1, 'needs_attention' => true]);

        $med = $this->makeMedicine('Metric Medicine', 0, ['reorder_level' => 20]);
        \App\Models\MedicineBatch::create(['medicine_id' => $med->id, 'batch_no' => 'M1', 'expires_on' => '2026-10-01', 'quantity_received' => 5, 'quantity_available' => 5]);
        $med->update(['quantity' => 5]);
        app(PharmacyAlerts::class)->scan();
    }

    private function month(?int $branch = null): ManagementMetrics
    {
        return ManagementMetrics::for(DateRange::preset('month'), $branch);
    }

    public function test_dashboard_figures_match_the_underlying_records(): void
    {
        $m = $this->month();

        $this->assertSame(['total' => 3, 'new' => 2], $m->patients());
        $a = $m->appointments();
        $this->assertSame(5, $a['total']);
        $this->assertSame(2, $a['completed']);
        $this->assertSame(1, $a['pending']);
        $this->assertSame(1, $a['cancelled']);
        $this->assertSame(1, $a['no_show']);
        $this->assertSame(33.3, $a['no_show_rate']);
        $this->assertSame(1, $a['online']);

        $beds = $m->beds();
        $this->assertSame(['total' => 4, 'occupied' => 2, 'available' => 2, 'occupancy' => 50.0], array_intersect_key($beds, array_flip(['total', 'occupied', 'available', 'occupancy'])));
        $this->assertSame(2, $beds['admitted_in_range']);
        $this->assertSame(1, $beds['discharged_in_range']);

        $revenue = $m->revenue();
        $this->assertSame(1100.0, $revenue['collected']);
        $this->assertSame(1500.0, $revenue['invoiced']);
        $this->assertSame(50.0, $revenue['write_offs']);
        $this->assertSame(['invoices' => 1, 'amount' => 350.0], $revenue['outstanding']);

        $this->assertSame(2000.0, $m->deposits()['held']);
        $f = $m->feedback();
        $this->assertSame(2, $f['count']);
        $this->assertSame(2.5, $f['overall']);
        $this->assertSame(1, $f['attention']);

        $departments = $m->departments()->keyBy('department');
        $this->assertSame(3, $departments['Cardiology']->total);
        $this->assertSame(2, $departments['Neurology']->total);
    }

    public function test_doctor_utilisation_uses_the_weekly_schedule(): void
    {
        $cardio = $this->month()->doctorUtilisation()->firstWhere('name', 'Dr Cardio');

        $this->assertSame(3, $cardio->appointments);
        $this->assertSame(60, $cardio->booked_minutes);
        $this->assertSame(240 * 3, $cardio->capacity_minutes);
        $this->assertSame(8.3, $cardio->utilisation);
        $this->assertNull($this->month()->doctorUtilisation()->firstWhere('name', 'Dr Neuro')->utilisation);
    }

    public function test_date_filters_change_the_figures(): void
    {
        $today = ManagementMetrics::for(DateRange::preset('today'));
        $this->assertSame(1, $today->appointments()['total']);

        $custom = ManagementMetrics::for(new DateRange(Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30'), 'custom'));
        $this->assertSame(1, $custom->appointments()['total']);
        $this->assertSame(1, $custom->patients()['new']);

        $this->get('/management?range=custom&from=2026-09-01&to=2026-09-30')->assertOk()->assertSee('1 Sep 2026 to 30 Sep 2026');
    }

    public function test_branch_filters_narrow_branch_aware_figures(): void
    {
        $north = $this->month($this->north->id);
        $this->assertSame(2, $north->appointments()['total']);
        $this->assertSame(600.0, $north->revenue()['collected']);
        $this->assertSame(1, $north->feedback()['count']);

        $south = $this->month($this->south->id);
        $this->assertSame(3, $south->appointments()['total']);
        $this->assertSame(500.0, $south->revenue()['collected']);

        $this->get('/management?range=month&branch=' . $this->north->id)->assertOk()->assertSee('North Site');
        $tied = $this->staff('Admin', 'north.admin');
        $tied->forceFill(['branch_id' => $this->south->id])->save();
        $this->actingAs($tied)->get('/analytics/appointments?range=month&branch=' . $this->north->id)->assertOk()->assertSee('<td>2026-10-20</td>', false)->assertDontSee('<td>2026-10-19</td><td>2</td>', false);
    }

    public function test_dashboard_operations_and_reports_render(): void
    {
        $this->get('/management?range=month')->assertOk()->assertSee('Hospital management dashboard')->assertSee('Registered patients')->assertSee('50%')->assertSee('2.50 / 5');
        $this->get('/management/operations?range=month')->assertOk()->assertSee('Doctor availability and workload')->assertSee('ICU');

        foreach (array_keys(\App\Http\Controllers\AnalyticsController::REPORTS) as $report) {
            $this->get('/analytics/' . $report . '?range=month')->assertOk();
            $csv = $this->get('/analytics/' . $report . '?range=month&format=csv');
            $csv->assertOk();
            $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        }

        $this->assertStringContainsString('2026-10-19,1100', $this->get('/analytics/revenue?range=month&format=csv')->streamedContent());
        $this->get('/analytics/unknown')->assertNotFound();
    }

    public function test_alert_centre_collects_operational_alerts(): void
    {
        $this->makeInvoice(\App\Models\Patient::where('name', 'Metric Three')->firstOrFail(), 300, ['date' => '2026-10-20']);
        AppointmentNotification::create(['appointment_id' => \App\Models\Appointment::first()->id, 'type' => 'reminder', 'offset_minutes' => 120, 'channel' => 'sms', 'appointment_start' => '2026-10-19 09:00:00', 'message' => 'x', 'status' => 'failed', 'attempts' => 3]);

        $this->get('/alerts')->assertOk()
            ->assertSee('Expired medicine in stock')
            ->assertSee('Medicines at or below minimum stock')
            ->assertSee('Appointment notifications that failed permanently')
            ->assertSee('Negative patient feedback waiting for review')
            ->assertSee('Patients with unused deposits and unpaid invoices', false);
    }

    public function test_access_is_role_based_and_alerts_follow_permissions(): void
    {
        $doctor = $this->staff('Doctor', 'dr.user');
        $this->actingAs($doctor)->get('/management')->assertRedirect('/no-permission');
        $this->actingAs($doctor)->get('/analytics')->assertRedirect('/no-permission');
        $this->actingAs($doctor)->get('/alerts')->assertRedirect('/no-permission');
        $this->actingAs($doctor)->get('/dashboard')->assertOk()->assertDontSee('href="' . url('/management') . '"', false);

        $this->grant('doctor', ['management_dashboard', 'alert_centre_view', 'feedback_view']);
        $this->actingAs($doctor)->get('/management')->assertOk();
        $this->actingAs($doctor)->get('/alerts')->assertOk()->assertSee('Negative patient feedback')->assertDontSee('Expired medicine in stock');

        $pharmacist = $this->staff('Pharmacist', 'ph.user');
        $this->grant('pharmacist', ['alert_centre_view', 'pharmacy_alert_view']);
        $this->actingAs($pharmacist)->get('/alerts')->assertOk()->assertSee('Expired medicine in stock')->assertDontSee('Negative patient feedback');
        $this->actingAs($pharmacist)->get('/dashboard')->assertOk()->assertSee('Stock Alerts')->assertDontSee('Patient Deposits');
    }

    public function test_new_permissions_are_in_the_catalogue_and_granted_to_admin(): void
    {
        foreach (['online_booking_settings', 'notification_settings', 'notification_log_view', 'feedback_view', 'feedback_moderate', 'medicine_batch_manage', 'stock_adjust', 'pharmacy_alert_view', 'pharmacy_alert_acknowledge', 'deposit_refund', 'management_dashboard', 'alert_centre_view', 'management_reports'] as $key) {
            $this->assertDatabaseHas('permission', ['permission_group' => 'admin', 'permission_name' => $key, 'permission_type' => 'yes']);
            $this->assertDatabaseHas('permission', ['permission_group' => 'doctor', 'permission_name' => $key, 'permission_type' => '']);
        }
    }
}
