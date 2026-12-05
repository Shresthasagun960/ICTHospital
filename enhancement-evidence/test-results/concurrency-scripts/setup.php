<?php

$project = $argv[1];
require $project . '/vendor/autoload.php';
$app = require $project . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Doctor;
use App\Models\DoctorSlot;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;

$admin = User::firstOrCreate(['login' => 'race.admin'], ['firstname' => 'Race', 'lastname' => 'Admin', 'email' => 'race@example.test', 'group' => 'Admin', 'desc' => 'race', 'password' => bcrypt('x')]);
\Illuminate\Support\Facades\Auth::login($admin);

$date = now()->addDays(2);
while ($date->dayOfWeek === 0) {
    $date->addDay();
}

$doctor = Doctor::create(['name' => 'Dr Race Condition', 'img_url' => '', 'email' => '', 'address' => '', 'phone' => '', 'department' => 'Testing', 'profile' => '', 'x' => '', 'y' => '', 'ion_user_id' => '']);
DoctorSlot::create(['doctor_id' => $doctor->id, 'weekday' => $date->dayOfWeek, 'start_time' => '09:00', 'end_time' => '12:00', 'slot_minutes' => 30, 'active' => true]);

$mk = fn ($n) => Patient::create(['name' => 'Concurrency Patient ' . $n, 'patient_id' => Patient::nextPatientId(), 'img_url' => '', 'email' => '', 'doctor' => '', 'address' => '', 'phone' => '', 'sex' => '', 'age' => '', 'bloodgroup' => '', 'ion_user_id' => '', 'how_added' => 'race']);
$patients = [];
for ($i = 0; $i < 6; $i++) {
    $patients[] = $mk($i)->id;
}

$payer = $mk('Depositor');
app(App\Services\DepositLedger::class)->record($payer, ['amount' => 1000, 'method' => 'Cash']);
$invoices = [];
for ($i = 0; $i < 6; $i++) {
    $invoices[] = Payment::create(['patient' => $payer->id, 'date' => now()->toDateString(), 'amount' => '1000.00', 'discount' => '0', 'vat' => '0', 'gross_total' => '1000.00', 'amount_received' => '0', 'status' => 'unpaid', 'user' => ''])->id;
}

$medicine = Medicine::create(['name' => 'Race Tablets', 'quantity' => 0, 's_price' => '1', 'price' => '1', 'box' => 'race', 'generic' => '', 'company' => '', 'effects' => '', 'add_date' => now()->toDateString()]);
MedicineBatch::create(['medicine_id' => $medicine->id, 'batch_no' => 'R1', 'expires_on' => now()->addYear()->toDateString(), 'quantity_received' => 10, 'quantity_available' => 10]);
$medicine->update(['quantity' => 10]);

echo json_encode([
    'admin' => $admin->id, 'doctor' => $doctor->id, 'date' => $date->toDateString(), 'time' => '10:00',
    'patients' => $patients, 'invoices' => $invoices, 'amount' => 1000, 'medicine' => $medicine->id, 'qty' => 4,
]);
