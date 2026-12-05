<?php

$project = $argv[1];
$scenario = $argv[2];
$worker = (int) $argv[3];
$startAt = (float) $argv[4];

require $project . '/vendor/autoload.php';
$app = require $project . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$state = json_decode(file_get_contents($argv[5]), true);
\Illuminate\Support\Facades\Auth::loginUsingId($state['admin']);

while (microtime(true) < $startAt) {
    usleep(500);
}

$t0 = microtime(true);
try {
    if ($scenario === 'booking') {
        $patient = App\Models\Patient::find($state['patients'][$worker]);
        $a = app(App\Services\AppointmentBookingService::class)->bookForPatient($patient, $state['doctor'], $state['date'], $state['time']);
        $result = 'BOOKED ' . $a->booking_reference;
    } elseif ($scenario === 'deposit') {
        $invoice = App\Models\Payment::find($state['invoices'][$worker]);
        app(App\Services\DepositLedger::class)->applyToInvoice($invoice, $state['amount']);
        $result = 'APPLIED ' . $state['amount'];
    } else {
        $result = \Illuminate\Support\Facades\DB::transaction(function () use ($state) {
            $sale = App\Models\PharmacyPayment::create(['date' => now()->toDateString(), 'amount' => '0', 'discount' => '0', 'vat' => '0', 'gross_total' => '0', 'amount_received' => '0', 'status' => 'paid']);
            $medicine = App\Models\Medicine::whereKey($state['medicine'])->lockForUpdate()->first();
            $item = $sale->items()->create(['medicine_id' => $medicine->id, 'name' => $medicine->name, 'quantity' => $state['qty'], 'unit_price' => '1.00', 'line_total' => '1.00']);
            app(App\Services\PharmacyStock::class)->dispense($item, $medicine, $state['qty']);

            return 'DISPENSED ' . $state['qty'];
        });
    }
} catch (Illuminate\Validation\ValidationException $e) {
    $result = 'REFUSED ' . collect($e->errors())->flatten()->first();
} catch (Throwable $e) {
    $result = 'ERROR ' . get_class($e) . ': ' . $e->getMessage();
}

printf("worker %d (%.0f ms): %s\n", $worker, (microtime(true) - $t0) * 1000, $result);
