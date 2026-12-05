<?php

namespace Tests\Feature\Enhancements\Concerns;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorSlot;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\Payment;
use App\Models\User;
use App\Support\Permissions;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

trait BuildsHospitalRecords
{
    protected function staff(string $group = 'Admin', string $login = 'admin.user'): User
    {
        return User::create([
            'firstname' => 'Test', 'lastname' => ucfirst(strtolower($group)), 'login' => $login,
            'email' => $login . '@example.test', 'desc' => 'test', 'group' => $group,
            'password' => bcrypt('secret-pass-1'),
        ]);
    }

    protected function grant(string $group, array $permissions): void
    {
        foreach ($permissions as $permission) {
            DB::table('permission')->updateOrInsert(
                ['permission_group' => strtolower($group), 'permission_name' => $permission],
                ['permission_type' => 'yes', 'created_at' => now(), 'updated_at' => now()]
            );
        }
        Permissions::flush();
    }

    protected function makePatient(string $name = 'Synthetic Patient', array $extra = []): Patient
    {
        return Patient::create(array_merge([
            'name' => $name, 'patient_id' => Patient::nextPatientId(), 'img_url' => '', 'email' => '',
            'doctor' => '', 'address' => '', 'phone' => '', 'sex' => '', 'age' => '',
            'bloodgroup' => '', 'ion_user_id' => '', 'how_added' => 'test',
            'add_date' => now()->toDateString(), 'registration_time' => now()->toDateTimeString(),
        ], $extra));
    }

    protected function makeAccount(Patient $patient, ?string $email = null): PatientAccount
    {
        return PatientAccount::create([
            'patient_id' => $patient->id,
            'email' => $email ?: 'patient' . $patient->id . '@example.test',
            'phone' => $patient->phone,
            'password' => 'Secret123',
        ]);
    }

    protected function makeDoctor(string $name = 'Dr Synthetic', string $department = 'General Medicine'): Doctor
    {
        return Doctor::create([
            'name' => $name, 'img_url' => '', 'email' => 'private@example.test', 'address' => 'Private address',
            'phone' => '0300-0000000', 'department' => $department, 'profile' => 'Consultant physician', 'x' => '', 'y' => '',
            'ion_user_id' => '',
        ]);
    }

    protected function weeklySlots(Doctor $doctor, string $date, string $from = '09:00', string $to = '12:00', int $minutes = 30): DoctorSlot
    {
        return DoctorSlot::create([
            'doctor_id' => $doctor->id,
            'weekday' => Carbon::parse($date)->dayOfWeek,
            'start_time' => $from,
            'end_time' => $to,
            'slot_minutes' => $minutes,
            'active' => true,
        ]);
    }

    protected function makeAppointment(Patient $patient, Doctor $doctor, string $start, array $extra = []): Appointment
    {
        $s = Carbon::parse($start);
        $minutes = $extra['minutes'] ?? 30;
        unset($extra['minutes']);
        $e = $s->copy()->addMinutes($minutes);

        return Appointment::create(array_merge([
            'patient' => $patient->id,
            'doctor' => $doctor->id,
            'date' => $s->toDateString(),
            'time_slot' => $s->format('H:i') . ' - ' . $e->format('H:i'),
            's_time' => $s->toDateTimeString(),
            'e_time' => $e->toDateTimeString(),
            's_time_key' => $s->format('YmdHi'),
            'status' => 'scheduled',
            'remarks' => '',
            'add_date' => now()->toDateString(),
            'registration_time' => now()->toDateTimeString(),
            'user' => '',
            'request' => '',
        ], $extra));
    }

    protected function makeMedicine(string $name, int $quantity = 0, array $extra = []): Medicine
    {
        return Medicine::create(array_merge([
            'name' => $name, 'quantity' => $quantity, 's_price' => '10.00', 'price' => '6.00',
            'box' => '10 tablets', 'generic' => $name, 'company' => 'Synthetic Pharma', 'effects' => '',
            'category' => null, 'e_date' => null, 'add_date' => now()->toDateString(),
        ], $extra));
    }

    protected function makeInvoice(Patient $patient, float $total, array $extra = []): Payment
    {
        return Payment::create(array_merge([
            'patient' => $patient->id, 'date' => now()->toDateString(), 'date_string' => now()->toDateString(),
            'amount' => number_format($total, 2, '.', ''), 'discount' => '0.00', 'vat' => '0.00',
            'gross_total' => number_format($total, 2, '.', ''), 'amount_received' => '0.00', 'status' => 'unpaid',
            'user' => '', 'patient_name' => $patient->name, 'care_setting' => 'opd',
        ], $extra));
    }
}
