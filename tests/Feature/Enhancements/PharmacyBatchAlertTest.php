<?php

namespace Tests\Feature\Enhancements;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\PharmacyAlert;
use App\Models\PharmacyPayment;
use App\Models\PharmacySaleItemBatch;
use App\Models\StockMovement;
use App\Services\PharmacyAlerts;
use App\Services\PharmacyStock;
use App\Support\HospitalSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Enhancements\Concerns\BuildsHospitalRecords;
use Tests\TestCase;

class PharmacyBatchAlertTest extends TestCase
{
    use RefreshDatabase, BuildsHospitalRecords;

    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-10 09:00:00'));
        $this->admin = $this->staff();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function batch(Medicine $medicine, string $no, int $qty, ?string $expires): MedicineBatch
    {
        $batch = MedicineBatch::create([
            'medicine_id' => $medicine->id, 'batch_no' => $no, 'expires_on' => $expires,
            'quantity_received' => $qty, 'quantity_available' => $qty, 'received_on' => '2026-01-01',
        ]);
        $medicine->update(['quantity' => (int) MedicineBatch::where('medicine_id', $medicine->id)->sum('quantity_available')]);

        return $batch;
    }

    private function sell(Medicine $medicine, int $qty)
    {
        return $this->post('/pharmacy', ['date' => '2026-10-10', 'items' => [['medicine_id' => $medicine->id, 'quantity' => $qty]]]);
    }

    private function assertStockConsistent(Medicine $medicine): void
    {
        $this->assertSame((int) MedicineBatch::where('medicine_id', $medicine->id)->sum('quantity_available'), (int) $medicine->fresh()->quantity);
    }

    public function test_a_new_medicine_with_stock_gets_an_opening_batch(): void
    {
        $this->post('/medicines', ['name' => 'Synthetic Amoxicillin', 'box' => '500mg x 20', 'quantity' => 40, 'e_date' => '2027-03-31', 'reorder_level' => 10])
            ->assertRedirect('/medicines');

        $medicine = Medicine::where('name', 'Synthetic Amoxicillin')->firstOrFail();
        $batch = MedicineBatch::where('medicine_id', $medicine->id)->firstOrFail();
        $this->assertSame('OPENING', $batch->batch_no);
        $this->assertSame(40, $batch->quantity_available);
        $this->assertSame('2027-03-31', $batch->expires_on->toDateString());
        $this->assertSame(10, (int) $medicine->reorder_level);
        $this->assertSame('opening', StockMovement::where('medicine_id', $medicine->id)->value('type'));
    }

    public function test_receiving_a_batch_adds_stock_and_records_the_movement(): void
    {
        $medicine = $this->makeMedicine('Synthetic Cetirizine');

        $this->post('/medicines/' . $medicine->id . '/batches', [
            'batch_no' => 'CTZ-2026-01', 'quantity' => 120, 'manufactured_on' => '2026-06-01', 'expires_on' => '2028-05-31', 'cost_price' => 1.25, 'supplier' => 'Synthetic Supplies',
        ])->assertRedirect('/medicines/' . $medicine->id . '/batches');

        $this->assertSame(120, (int) $medicine->fresh()->quantity);
        $this->assertDatabaseHas('stock_movement', ['medicine_id' => $medicine->id, 'type' => 'receipt', 'quantity' => 120, 'balance_after' => 120]);

        $this->post('/medicines/' . $medicine->id . '/batches', ['batch_no' => 'CTZ-2026-01', 'quantity' => 5, 'expires_on' => '2028-05-31'])->assertSessionHasErrors('batch_no');
        $this->post('/medicines/' . $medicine->id . '/batches', ['batch_no' => 'OLD-1', 'quantity' => 5, 'expires_on' => '2026-10-01'])->assertSessionHasErrors('expires_on');
        $this->post('/medicines/' . $medicine->id . '/batches', ['batch_no' => 'BAD-2', 'quantity' => 5, 'manufactured_on' => '2028-01-01', 'expires_on' => '2027-01-01'])->assertSessionHasErrors(['manufactured_on', 'expires_on']);
        $this->assertStockConsistent($medicine);
    }

    public function test_dispensing_takes_the_earliest_expiring_batch_first(): void
    {
        $medicine = $this->makeMedicine('Synthetic Paracetamol');
        $late = $this->batch($medicine, 'LATE', 10, '2028-01-01');
        $early = $this->batch($medicine, 'EARLY', 4, '2027-01-01');
        $open = $this->batch($medicine, 'NOEXP', 5, null);

        $this->sell($medicine, 6)->assertSessionHasNoErrors();

        $this->assertSame(0, $early->fresh()->quantity_available);
        $this->assertSame(8, $late->fresh()->quantity_available);
        $this->assertSame(5, $open->fresh()->quantity_available);
        $this->assertSame(13, (int) $medicine->fresh()->quantity);
        $this->assertSame([4, 2], PharmacySaleItemBatch::orderBy('id')->pluck('quantity')->all());
        $this->assertSame(-6, (int) StockMovement::where('type', 'dispense')->sum('quantity'));
        $this->assertStockConsistent($medicine);
    }

    public function test_expired_stock_is_never_dispensed(): void
    {
        $medicine = $this->makeMedicine('Synthetic Ibuprofen');
        $this->batch($medicine, 'EXPIRED', 20, '2026-10-09');

        $this->sell($medicine, 1)->assertSessionHasErrors('items');

        $this->assertSame(0, PharmacyPayment::count());
        $this->assertSame(20, (int) $medicine->fresh()->quantity);
        $this->assertStringContainsString('expired', session('errors')->first('items'));
    }

    public function test_only_in_date_units_count_towards_a_sale(): void
    {
        $medicine = $this->makeMedicine('Synthetic Metformin');
        $expired = $this->batch($medicine, 'EXP', 10, '2026-09-30');
        $valid = $this->batch($medicine, 'OK', 3, '2026-10-10');

        $this->sell($medicine, 4)->assertSessionHasErrors('items');
        $this->sell($medicine, 3)->assertSessionHasNoErrors();

        $this->assertSame(10, $expired->fresh()->quantity_available);
        $this->assertSame(0, $valid->fresh()->quantity_available);
        $this->assertStockConsistent($medicine);
    }

    public function test_reversing_a_sale_returns_units_to_the_same_batches(): void
    {
        $medicine = $this->makeMedicine('Synthetic Omeprazole');
        $a = $this->batch($medicine, 'A', 2, '2027-01-01');
        $b = $this->batch($medicine, 'B', 5, '2027-06-01');
        $this->sell($medicine, 4)->assertSessionHasNoErrors();
        $sale = PharmacyPayment::firstOrFail();

        $this->delete('/pharmacy/' . $sale->id)->assertRedirect('/pharmacy');

        $this->assertSame(2, $a->fresh()->quantity_available);
        $this->assertSame(5, $b->fresh()->quantity_available);
        $this->assertSame(0, PharmacySaleItemBatch::count());
        $this->assertSame(2, StockMovement::where('type', 'return')->count());
        $this->assertStockConsistent($medicine);
    }

    public function test_low_stock_alerts_are_raised_and_resolved_automatically(): void
    {
        $medicine = $this->makeMedicine('Synthetic Salbutamol', 0, ['reorder_level' => 5]);
        $this->batch($medicine, 'S1', 8, '2028-01-01');
        app(PharmacyAlerts::class)->scan();
        $this->assertSame(0, PharmacyAlert::active()->count());

        $this->sell($medicine, 3)->assertSessionHasNoErrors();
        $alert = PharmacyAlert::active()->where('type', 'low_stock')->firstOrFail();
        $this->assertSame(5, $alert->quantity);
        $this->assertSame(5, $alert->threshold);

        $this->post('/medicines/' . $medicine->id . '/batches', ['batch_no' => 'S2', 'quantity' => 50, 'expires_on' => '2028-06-01']);
        $this->assertSame('resolved', $alert->fresh()->status);
        $this->assertSame(0, PharmacyAlert::active()->count());
    }

    public function test_expiry_alerts_follow_the_warning_period_and_are_not_duplicated(): void
    {
        HospitalSettings::set(['pharmacy.expiry_warning_days' => 30]);
        $medicine = $this->makeMedicine('Synthetic Insulin');
        $this->batch($medicine, 'SOON', 6, '2026-10-25');
        $this->batch($medicine, 'GONE', 2, '2026-10-01');
        $this->batch($medicine, 'FINE', 9, '2027-10-01');

        $this->artisan('hospital:pharmacy-alerts')->assertSuccessful();
        $this->artisan('hospital:pharmacy-alerts')->assertSuccessful();

        $this->assertSame(1, PharmacyAlert::active()->where('type', 'expiring')->count());
        $this->assertSame(1, PharmacyAlert::active()->where('type', 'expired')->count());
        $this->assertSame(2, PharmacyAlert::count());

        Carbon::setTestNow(Carbon::parse('2026-10-26 09:00:00'));
        app(PharmacyAlerts::class)->scan();
        $this->assertSame(0, PharmacyAlert::active()->where('type', 'expiring')->count());
        $this->assertSame(2, PharmacyAlert::active()->where('type', 'expired')->count());
    }

    public function test_acknowledged_alerts_stay_acknowledged_until_the_condition_clears(): void
    {
        $medicine = $this->makeMedicine('Synthetic Atenolol', 0, ['reorder_level' => 10]);
        $this->batch($medicine, 'T1', 4, '2028-01-01');
        app(PharmacyAlerts::class)->scan();
        $alert = PharmacyAlert::firstOrFail();

        $pharmacist = $this->staff('Pharmacist', 'pharm.user');
        $this->grant('pharmacist', ['pharmacy_alert_view']);
        $this->actingAs($pharmacist)->post('/pharmacy/alerts/' . $alert->id . '/acknowledge')->assertRedirect('/no-permission');
        $this->grant('pharmacist', ['pharmacy_alert_acknowledge']);
        $this->actingAs($pharmacist)->post('/pharmacy/alerts/' . $alert->id . '/acknowledge', ['note' => 'Order placed'])->assertSessionHasNoErrors();

        app(PharmacyAlerts::class)->scan();
        $alert->refresh();
        $this->assertSame('acknowledged', $alert->status);
        $this->assertSame('Order placed', $alert->acknowledgement_note);
        $this->assertSame(1, PharmacyAlert::count());

        $this->actingAs($pharmacist)->get('/pharmacy/alerts')->assertOk()->assertSee('Synthetic Atenolol')->assertSee('Acknowledged');
    }

    public function test_writing_off_an_expired_batch_records_wastage_and_clears_the_alert(): void
    {
        $medicine = $this->makeMedicine('Synthetic Diclofenac');
        $expired = $this->batch($medicine, 'X1', 7, '2026-09-01');
        $this->batch($medicine, 'X2', 3, '2027-09-01');
        app(PharmacyAlerts::class)->scan();
        $this->assertSame(1, PharmacyAlert::active()->where('type', 'expired')->count());

        $this->post('/batches/' . $expired->id . '/adjust', ['type' => 'wastage', 'quantity' => 0, 'reason' => 'Expired stock destroyed'])->assertSessionHasNoErrors();

        $this->assertSame(0, $expired->fresh()->quantity_available);
        $this->assertSame(3, (int) $medicine->fresh()->quantity);
        $this->assertDatabaseHas('stock_movement', ['medicine_batch_id' => $expired->id, 'type' => 'wastage', 'quantity' => -7, 'balance_after' => 3]);
        $this->assertSame(0, PharmacyAlert::active()->where('type', 'expired')->count());
    }

    public function test_adjustments_cannot_make_stock_negative_or_write_off_upwards(): void
    {
        $medicine = $this->makeMedicine('Synthetic Losartan');
        $batch = $this->batch($medicine, 'L1', 5, '2027-01-01');

        $this->post('/batches/' . $batch->id . '/adjust', ['type' => 'adjustment', 'quantity' => -1, 'reason' => 'Count'])->assertSessionHasErrors('quantity');
        $this->post('/batches/' . $batch->id . '/adjust', ['type' => 'wastage', 'quantity' => 9, 'reason' => 'Damaged'])->assertSessionHasErrors('quantity');
        $this->post('/batches/' . $batch->id . '/adjust', ['type' => 'adjustment', 'quantity' => 4, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post('/batches/' . $batch->id . '/adjust', ['type' => 'adjustment', 'quantity' => 4, 'reason' => 'Stock count'])->assertSessionHasNoErrors();

        $this->assertSame(4, $batch->fresh()->quantity_available);
        $this->assertStockConsistent($medicine);
    }

    public function test_stock_adjustment_requires_its_own_permission(): void
    {
        $medicine = $this->makeMedicine('Synthetic Aspirin');
        $batch = $this->batch($medicine, 'AS1', 5, '2027-01-01');
        $pharmacist = $this->staff('Pharmacist', 'pharm2.user');
        $this->grant('pharmacist', ['medicine_view']);

        $this->actingAs($pharmacist)->post('/batches/' . $batch->id . '/adjust', ['type' => 'wastage', 'quantity' => 0, 'reason' => 'Gone'])->assertRedirect('/no-permission');
        $this->actingAs($pharmacist)->post('/medicines/' . $medicine->id . '/batches', ['batch_no' => 'N1', 'quantity' => 1, 'expires_on' => '2028-01-01'])->assertRedirect('/no-permission');
        $this->assertSame(5, $batch->fresh()->quantity_available);
    }

    public function test_editing_a_medicine_cannot_overwrite_batch_tracked_stock(): void
    {
        $medicine = $this->makeMedicine('Synthetic Folic Acid');
        $this->batch($medicine, 'F1', 12, '2027-01-01');

        $this->put('/medicines/' . $medicine->id, ['name' => 'Synthetic Folic Acid', 'box' => '10 tablets', 'quantity' => 999, 'reorder_level' => 6])->assertRedirect('/medicines');

        $this->assertSame(12, (int) $medicine->fresh()->quantity);
        $this->assertSame(6, (int) $medicine->fresh()->reorder_level);
    }

    public function test_pharmacy_screens_render_with_live_data(): void
    {
        $medicine = $this->makeMedicine('Synthetic Clopidogrel', 0, ['reorder_level' => 50]);
        $this->batch($medicine, 'C1', 10, '2026-10-05');
        $this->batch($medicine, 'C2', 10, '2026-11-01');
        app(PharmacyAlerts::class)->scan();

        $this->get('/pharmacy/alerts')->assertOk()->assertSee('Expired stock')->assertSee('Low stock')->assertSee('Expiring soon');
        $this->get('/pharmacy/expiry')->assertOk()->assertSee('C1')->assertSee('C2');
        $this->get('/medicines/' . $medicine->id . '/batches')->assertOk()->assertSee('Usable stock');
        $this->get('/pharmacy/movements')->assertOk();
        $this->get('/medicines')->assertOk()->assertSee('10 expired')->assertSee('Reorder');
        $csv = $this->get('/analytics/expiry?format=csv')->streamedContent();
        $this->assertStringContainsString('"Synthetic Clopidogrel",C1,2026-10-05,-5,10,-,Expired', $csv);
    }
}
