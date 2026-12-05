<?php

namespace Tests\Feature\Enhancements;

use App\Models\InvoicePayment;
use App\Models\PatientDeposit;
use App\Models\PatientDepositTransaction;
use App\Services\DepositLedger;
use App\Support\PaymentModes;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Enhancements\Concerns\BuildsHospitalRecords;
use Tests\TestCase;

class PatientDepositTest extends TestCase
{
    use RefreshDatabase, BuildsHospitalRecords;

    private $admin;
    private $patient;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-10 10:00:00'));
        $this->admin = $this->staff();
        $this->actingAs($this->admin);
        $this->patient = $this->makePatient('Deposit Patient', ['phone' => '03001230000']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function deposit(float $amount, string $method = 'Cash', ?string $at = null): PatientDeposit
    {
        $this->post('/deposits', array_filter(['patient' => $this->patient->id, 'amount' => $amount, 'method' => $method, 'received_at' => $at]))->assertSessionHasNoErrors();

        return PatientDeposit::orderByDesc('id')->firstOrFail();
    }

    private function ledger(): DepositLedger
    {
        return app(DepositLedger::class);
    }

    public function test_recording_a_deposit_creates_a_reference_receipt_and_ledger_entry(): void
    {
        $response = $this->post('/deposits', ['patient' => $this->patient->id, 'amount' => 5000, 'method' => 'Card', 'transaction_reference' => 'POS-7781', 'notes' => 'Advance for admission']);

        $deposit = PatientDeposit::firstOrFail();
        $response->assertRedirect('/deposits/' . $deposit->id);
        $this->assertMatchesRegularExpression('/^DEP-\d{8}-[A-Z0-9]{6}$/', $deposit->reference);
        $this->assertSame('5000.00', (string) $deposit->amount);
        $this->assertSame((int) $this->patient->id, (int) $deposit->patient_id);
        $this->assertSame('5000.00', $deposit->deposited_amount);
        $this->assertDatabaseHas('patient_deposit_transaction', ['patient_deposit_id' => $deposit->id, 'type' => 'deposit', 'amount' => 5000, 'balance_after' => 5000]);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'deposits', 'subject_id' => $deposit->id]);

        $this->get('/deposits/' . $deposit->id . '/receipt')->assertOk()->assertSee('DEPOSIT RECEIPT')->assertSee($deposit->reference)->assertSee('5,000.00');
    }

    public function test_deposit_input_is_validated(): void
    {
        $this->post('/deposits', ['patient' => 999, 'amount' => 0, 'method' => 'Gold'])->assertSessionHasErrors(['patient', 'amount', 'method']);
        $this->post('/deposits', ['patient' => $this->patient->id, 'amount' => -50, 'method' => 'Cash'])->assertSessionHasErrors('amount');
        $this->assertSame(0, PatientDeposit::count());
    }

    public function test_balance_adds_up_across_multiple_deposits(): void
    {
        $this->deposit(1000);
        $this->deposit(2500.50, 'Bank transfer');

        $this->assertSame(3500.5, $this->ledger()->balance($this->patient->id));
        $this->get('/patients/' . $this->patient->id . '/deposits')->assertOk()->assertSee('3,500.50');
        $this->get('/patients/' . $this->patient->id)->assertOk()->assertSee('Deposit balance')->assertSee('3,500.50');
    }

    public function test_part_of_a_deposit_can_be_applied_to_an_invoice(): void
    {
        $deposit = $this->deposit(3000);
        $invoice = $this->makeInvoice($this->patient, 1200);

        $this->post('/invoices/' . $invoice->id . '/apply-deposit', ['amount' => 1200])->assertRedirect('/invoices/' . $invoice->id);

        $this->assertSame(0.0, $invoice->fresh()->balance());
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('1200.00', (string) $deposit->fresh()->applied_amount);
        $this->assertSame(1800.0, $this->ledger()->balance($this->patient->id));
        $payment = InvoicePayment::firstOrFail();
        $this->assertSame(PaymentModes::DEPOSIT, $payment->method);
        $this->assertSame($deposit->reference, $payment->reference);
        $this->assertDatabaseHas('patient_deposit_transaction', ['type' => 'application', 'payment_id' => $invoice->id, 'invoice_payment_id' => $payment->id]);
    }

    public function test_a_deposit_can_part_pay_an_invoice_and_be_fully_used(): void
    {
        $deposit = $this->deposit(500);
        $invoice = $this->makeInvoice($this->patient, 800);

        $this->post('/invoices/' . $invoice->id . '/apply-deposit', ['amount' => 500])->assertSessionHasNoErrors();

        $this->assertSame(300.0, $invoice->fresh()->balance());
        $this->assertSame('part paid', $invoice->fresh()->status);
        $this->assertSame(0.0, $deposit->fresh()->remaining());
        $this->assertSame('used', $deposit->fresh()->state());
    }

    public function test_application_spans_deposits_oldest_first(): void
    {
        $first = $this->deposit(300, 'Cash', '2026-10-01 09:00');
        $second = $this->deposit(400, 'Cash', '2026-10-05 09:00');
        $invoice = $this->makeInvoice($this->patient, 1000);

        $this->post('/invoices/' . $invoice->id . '/apply-deposit', ['amount' => 500])->assertSessionHasNoErrors();

        $this->assertSame('300.00', (string) $first->fresh()->applied_amount);
        $this->assertSame('200.00', (string) $second->fresh()->applied_amount);
        $this->assertSame(200.0, $this->ledger()->balance($this->patient->id));
        $this->assertSame(2, PatientDepositTransaction::where('type', 'application')->count());
    }

    public function test_cannot_apply_more_than_the_deposit_balance_or_the_invoice_balance(): void
    {
        $this->deposit(200);
        $small = $this->makeInvoice($this->patient, 150);
        $large = $this->makeInvoice($this->patient, 900);

        $this->post('/invoices/' . $small->id . '/apply-deposit', ['amount' => 180])->assertSessionHasErrors('amount');
        $this->post('/invoices/' . $large->id . '/apply-deposit', ['amount' => 250])->assertSessionHasErrors('amount');
        $this->post('/invoices/' . $large->id . '/apply-deposit', ['amount' => 0])->assertSessionHasErrors('amount');

        $this->assertSame(0, InvoicePayment::count());
        $this->assertSame(200.0, $this->ledger()->balance($this->patient->id));
    }

    public function test_the_same_balance_cannot_be_spent_twice(): void
    {
        $this->deposit(600);
        $a = $this->makeInvoice($this->patient, 600);
        $b = $this->makeInvoice($this->patient, 600);

        $this->post('/invoices/' . $a->id . '/apply-deposit', ['amount' => 600])->assertSessionHasNoErrors();
        $this->post('/invoices/' . $b->id . '/apply-deposit', ['amount' => 600])->assertSessionHasErrors('amount');
        $this->post('/invoices/' . $a->id . '/apply-deposit', ['amount' => 1])->assertSessionHasErrors('amount');

        $this->assertSame(600.0, (float) InvoicePayment::sum('amount'));
        $this->assertSame(0.0, $this->ledger()->balance($this->patient->id));
    }

    public function test_another_patients_deposit_is_never_used(): void
    {
        $this->deposit(1000);
        $stranger = $this->makePatient('Stranger');
        $invoice = $this->makeInvoice($stranger, 300);

        $this->post('/invoices/' . $invoice->id . '/apply-deposit', ['amount' => 300])->assertSessionHasErrors('amount');
        $this->assertSame(1000.0, $this->ledger()->balance($this->patient->id));
    }

    public function test_refunds_need_the_refund_permission(): void
    {
        $deposit = $this->deposit(800);
        $clerk = $this->staff('Receptionist', 'clerk.user');
        $this->grant('receptionist', ['patient_deposit']);

        $this->actingAs($clerk)->get('/deposits/' . $deposit->id)->assertOk()->assertSee('Deposit Refund');
        $this->actingAs($clerk)->post('/deposits/' . $deposit->id . '/refund', ['amount' => 100, 'method' => 'Cash', 'reason' => 'Patient asked', 'confirm' => 1])->assertRedirect('/no-permission');

        $this->assertSame('0.00', (string) $deposit->fresh()->refunded_amount);
    }

    public function test_refunds_are_limited_to_the_unused_amount_and_need_a_reason(): void
    {
        $deposit = $this->deposit(800);
        $invoice = $this->makeInvoice($this->patient, 500);
        $this->post('/invoices/' . $invoice->id . '/apply-deposit', ['amount' => 500])->assertSessionHasNoErrors();

        $this->post('/deposits/' . $deposit->id . '/refund', ['amount' => 301, 'method' => 'Cash', 'reason' => 'Discharged early', 'confirm' => 1])->assertSessionHasErrors('amount');
        $this->post('/deposits/' . $deposit->id . '/refund', ['amount' => 100, 'method' => 'Cash', 'reason' => '', 'confirm' => 1])->assertSessionHasErrors('reason');
        $this->post('/deposits/' . $deposit->id . '/refund', ['amount' => 100, 'method' => 'Cash', 'reason' => 'Discharged early'])->assertSessionHasErrors('confirm');
        $this->post('/deposits/' . $deposit->id . '/refund', ['amount' => 300, 'method' => 'Cash', 'reason' => 'Discharged early', 'confirm' => 1])->assertSessionHasNoErrors();

        $deposit->refresh();
        $this->assertSame('300.00', (string) $deposit->refunded_amount);
        $this->assertSame(0.0, $deposit->remaining());
        $this->assertSame(0.0, $this->ledger()->balance($this->patient->id));
        $this->assertDatabaseHas('patient_deposit_transaction', ['type' => 'refund', 'amount' => 300, 'reason' => 'Discharged early', 'user_id' => $this->admin->id]);

        $this->post('/deposits/' . $deposit->id . '/refund', ['amount' => 1, 'method' => 'Cash', 'reason' => 'Again please', 'confirm' => 1])->assertSessionHasErrors('amount');
    }

    public function test_the_ledger_always_reconciles_with_the_deposit_rows(): void
    {
        $d1 = $this->deposit(1000);
        $this->deposit(250);
        $invoice = $this->makeInvoice($this->patient, 700);
        $this->post('/invoices/' . $invoice->id . '/apply-deposit', ['amount' => 700]);
        $this->post('/deposits/' . $d1->id . '/refund', ['amount' => 200, 'method' => 'Cash', 'reason' => 'Overpaid advance', 'confirm' => 1]);

        $in = (float) PatientDepositTransaction::where('type', 'deposit')->sum('amount');
        $out = (float) PatientDepositTransaction::whereIn('type', ['application', 'refund'])->sum('amount');
        $this->assertSame(round($in - $out, 2), $this->ledger()->balance($this->patient->id));
        $this->assertSame(350.0, $this->ledger()->balance($this->patient->id));
        $this->assertSame(350.0, (float) PatientDepositTransaction::orderByDesc('id')->value('balance_after'));
        $this->assertSame(0, PatientDeposit::whereRaw('applied_amount + refunded_amount > amount')->count());
    }

    public function test_deposit_settlements_are_not_counted_as_drawer_cash(): void
    {
        $this->deposit(400);
        $invoice = $this->makeInvoice($this->patient, 1000);
        $this->post('/invoices/' . $invoice->id . '/apply-deposit', ['amount' => 400]);
        $this->post('/invoices/' . $invoice->id . '/pay', ['amount' => 100, 'method' => 'Cash']);

        $this->get('/cash-close')->assertOk()->assertSee('Settled from patient deposits this shift: 400.00');
        $this->post('/cash-close', ['counted_cash' => 100])->assertSessionHasNoErrors();
        $this->assertSame(100.0, (float) DB::table('shift_close')->value('total'));
    }

    public function test_deposit_screens_and_reports_render_and_filter(): void
    {
        $this->deposit(1500, 'Cash');
        $this->deposit(700, 'Card');

        $this->get('/deposits')->assertOk()->assertSee('Deposit Patient')->assertSee('2,200.00');
        $this->get('/deposits?method=Card')->assertOk()->assertSee('700.00')->assertDontSee('1,500.00');
        $this->get('/deposits?q=' . $this->patient->patient_id)->assertOk()->assertSee('Deposit Patient');
        $this->get('/deposits?from=2026-10-11')->assertOk()->assertSee('No deposits match');
        $this->get('/deposits/create?patient=' . $this->patient->id)->assertOk()->assertSee('Current deposit balance');
        $this->get('/deposits/report?range=month')->assertOk()->assertSee('Deposits received')->assertSee('2,200.00');
        $this->assertStringContainsString('Deposit received', $this->get('/deposits/report?range=month&format=csv')->streamedContent());
        $this->assertStringContainsString('Deposit received', $this->get('/patients/' . $this->patient->id . '/deposits?format=csv')->streamedContent());

        $nurse = $this->staff('Nurse', 'nurse.dep');
        $this->actingAs($nurse)->get('/deposits')->assertRedirect('/no-permission');
    }
}
