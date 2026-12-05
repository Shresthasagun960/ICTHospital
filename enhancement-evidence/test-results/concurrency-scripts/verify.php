<?php

$project = $argv[1];
require $project . '/vendor/autoload.php';
$app = require $project . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$state = json_decode(file_get_contents($argv[2]), true);
$db = \Illuminate\Support\Facades\DB::class;

$booked = App\Models\Appointment::where('doctor', $state['doctor'])->where('s_time', $state['date'] . ' 10:00:00')->where('status', '<>', 'cancelled')->count();
$applied = (float) App\Models\InvoicePayment::whereIn('payment_id', $state['invoices'])->sum('amount');
$deposit = App\Models\PatientDeposit::whereIn('id', App\Models\PatientDeposit::where('patient_id', App\Models\Payment::find($state['invoices'][0])->patient)->pluck('id'))->first();
$medicine = App\Models\Medicine::find($state['medicine']);
$batchSum = (int) App\Models\MedicineBatch::where('medicine_id', $medicine->id)->sum('quantity_available');

echo "Driver: " . \Illuminate\Support\Facades\DB::connection()->getDriverName() . ' ' . \Illuminate\Support\Facades\DB::selectOne('select version() v')->v . "\n";
echo "Appointments holding the contested 10:00 slot: {$booked} (expected 1)\n";
echo "Deposit money applied across 6 invoices: {$applied} of 1000.00 deposited (expected 1000)\n";
echo "Deposit row: amount {$deposit->amount}, applied {$deposit->applied_amount}, remaining " . $deposit->remaining() . " (expected remaining 0, never negative)\n";
echo "Medicine stock after racing sales of 4 units from 10: quantity {$medicine->quantity}, batch sum {$batchSum} (expected 2 and equal, never negative)\n";
