<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorSlot;
use App\Models\HospitalBranch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\PatientFeedback;
use App\Models\Payment;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Services\DepositLedger;
use App\Services\FeedbackService;
use App\Services\Notifications\AppointmentNotifier;
use App\Services\PharmacyAlerts;
use App\Services\PharmacyStock;
use App\Support\HospitalSettings;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class EnhancementDemoSeeder extends Seeder
{
    public const PORTAL_PASSWORD = 'Patient@2026';

    public function run(): void
    {
        $this->command->warn('Loading synthetic demonstration data for the enhancement modules. Do not run this on a live system.');

        $admin = User::where('group', 'Admin')->orderBy('id')->first();
        if ($admin) {
            Auth::login($admin);
        }

        $this->roleGrants();
        $branches = $this->branches();
        $doctors = $this->doctorsAndSlots();
        $patients = $this->portalPatients();
        $this->onlineBookings($patients, $doctors);
        $this->pastVisitsAndFeedback($doctors, $branches);
        $this->branchStamps($branches);
        $this->pharmacyBatches();
        $this->deposits();
        $this->notifications();

        $this->command->info('Patient portal demo logins: amina.portal@example.test and omar.portal@example.test (password ' . self::PORTAL_PASSWORD . ').');
        $this->command->info('Pharmacist demo login: pharmacy (password Demo@2026).');
    }

    private function roleGrants(): void
    {
        $grants = [
            'doctor' => ['feedback_view', 'management_dashboard', 'alert_centre_view'],
            'receptionist' => ['patient_deposit', 'notification_log_view', 'alert_centre_view', 'online_booking_settings'],
            'accountant' => ['patient_deposit', 'deposit_refund', 'management_reports', 'alert_centre_view', 'management_dashboard'],
            'pharmacist' => ['medicine_view', 'medicine_add', 'medicine_update', 'pharmacy_sale', 'pharmacy_stock_view', 'view_pharmacy_reports',
                'medicine_batch_manage', 'stock_adjust', 'pharmacy_alert_view', 'pharmacy_alert_acknowledge', 'alert_centre_view'],
        ];

        foreach ($grants as $group => $keys) {
            foreach ($keys as $key) {
                DB::table('permission')->updateOrInsert(['permission_name' => $key, 'permission_group' => $group], ['permission_type' => 'yes']);
            }
        }

        User::firstOrCreate(['login' => 'pharmacy'], [
            'firstname' => 'Pharmacy', 'lastname' => 'Counter', 'email' => 'pharmacy@demo.icthospital.test',
            'group' => 'Pharmacist', 'desc' => 'Demo login (pharmacist)', 'password' => Hash::make('Demo@2026'),
        ]);
    }

    private function branches(): array
    {
        return [
            HospitalBranch::firstOrCreate(['name' => 'City Campus'], ['address' => '1 Synthetic Road', 'phone' => '000-000-0001', 'active' => true]),
            HospitalBranch::firstOrCreate(['name' => 'Riverside Clinic'], ['address' => '2 Example Lane', 'phone' => '000-000-0002', 'active' => true]),
        ];
    }

    private function doctorsAndSlots(): array
    {
        $doctors = Doctor::orderBy('id')->take(4)->get()->all();

        foreach ($doctors as $i => $doctor) {
            if (DoctorSlot::where('doctor_id', $doctor->id)->exists()) {
                continue;
            }
            foreach ([1, 2, 3, 4, 5, 6] as $day) {
                DoctorSlot::create([
                    'doctor_id' => $doctor->id, 'weekday' => $day,
                    'start_time' => $i % 2 === 0 ? '09:00' : '14:00', 'end_time' => $i % 2 === 0 ? '13:00' : '17:00',
                    'slot_minutes' => 20, 'active' => true,
                ]);
            }
        }

        return $doctors;
    }

    private function portalPatients(): array
    {
        $people = [
            ['Amina Portal', 'amina.portal@example.test', '0300-1110001', '1991-03-14', 'Female'],
            ['Omar Portal', 'omar.portal@example.test', '0300-1110002', '1984-11-02', 'Male'],
        ];

        $out = [];
        foreach ($people as [$name, $email, $phone, $birth, $sex]) {
            $account = PatientAccount::where('email', $email)->first();
            if (! $account) {
                $patient = Patient::create([
                    'patient_id' => Patient::nextPatientId(), 'name' => $name, 'email' => $email, 'phone' => $phone,
                    'birthdate' => $birth, 'age' => (string) Carbon::parse($birth)->age, 'sex' => $sex, 'img_url' => '',
                    'doctor' => '', 'address' => 'Synthetic address', 'bloodgroup' => '', 'ion_user_id' => '',
                    'add_date' => now()->subDays(20)->toDateString(), 'registration_time' => now()->subDays(20)->toDateTimeString(),
                    'how_added' => 'online portal',
                ]);
                $account = PatientAccount::create(['patient_id' => $patient->id, 'email' => $email, 'phone' => $phone, 'password' => self::PORTAL_PASSWORD]);
            }
            $out[] = $account->patient;
        }

        return $out;
    }

    private function onlineBookings(array $patients, array $doctors): void
    {
        if (Appointment::where('source', 'portal')->exists() || empty($doctors)) {
            return;
        }

        $service = app(AppointmentBookingService::class);
        $plans = [[0, 0, 1], [1, 1, 2], [0, 2, 3]];

        foreach ($plans as [$p, $d, $daysAhead]) {
            if (! isset($doctors[$d])) {
                continue;
            }
            $date = now()->addDays($daysAhead);
            while ($date->dayOfWeek === Carbon::SUNDAY) {
                $date->addDay();
            }
            $slots = $service->availableSlots($doctors[$d]->id, $date->toDateString());
            if (! empty($slots)) {
                try {
                    $service->bookForPatient($patients[$p], $doctors[$d]->id, $date->toDateString(), $slots[min(2, count($slots) - 1)]['start']);
                } catch (\Throwable $e) {
                    $this->command->warn('Skipped a demo booking: ' . $e->getMessage());
                }
            }
        }
    }

    private function pastVisitsAndFeedback(array $doctors, array $branches): void
    {
        if (PatientFeedback::count() > 0 || empty($doctors)) {
            return;
        }

        $feedback = app(FeedbackService::class);
        $patients = Patient::orderBy('id')->take(8)->get();
        $ratings = [
            [5, 5, 5, 4, 'Doctor explained everything clearly and the staff were friendly.'],
            [4, 5, 4, 3, 'Good consultation, but the wait was longer than expected.'],
            [2, 3, 2, 1, 'Waited almost two hours past my appointment time.'],
            [5, 5, 4, 5, null],
            [3, 4, 3, 2, 'Reception was busy and slow to check me in.'],
            [1, 2, 1, 1, 'Appointment was rushed and nobody answered my questions.'],
            [4, 4, 5, 4, 'Clean clinic and polite nurses.'],
            [5, 5, 5, 5, 'Excellent care from start to finish.'],
        ];

        foreach ($patients as $i => $patient) {
            $doctor = $doctors[$i % count($doctors)];
            $start = now()->subDays(2 + $i * 3)->setTime(10 + ($i % 3), 0);
            $visit = Appointment::create([
                'patient' => $patient->id, 'doctor' => $doctor->id, 'date' => $start->toDateString(),
                'time_slot' => $start->format('H:i') . ' - ' . $start->copy()->addMinutes(20)->format('H:i'),
                's_time' => $start->toDateTimeString(), 'e_time' => $start->copy()->addMinutes(20)->toDateTimeString(),
                's_time_key' => $start->format('YmdHi'), 'status' => 'completed', 'remarks' => 'Synthetic completed visit',
                'add_date' => $start->toDateString(), 'registration_time' => $start->toDateTimeString(), 'user' => '', 'request' => '',
                'branch_id' => $branches[$i % 2]->id,
            ]);

            [$overall, $doc, $staff, $wait, $comment] = $ratings[$i % count($ratings)];
            $row = $feedback->submit($visit, $patient, ['overall_rating' => $overall, 'doctor_rating' => $doc, 'staff_rating' => $staff, 'waiting_rating' => $wait, 'comments' => $comment]);
            $row->forceFill(['created_at' => $start->copy()->addHours(5), 'updated_at' => $start->copy()->addHours(5)])->save();
        }

        foreach ([['no show', 1], ['cancelled', 4]] as [$status, $ago]) {
            $start = now()->subDays($ago)->setTime(12, 0);
            Appointment::create([
                'patient' => $patients[0]->id, 'doctor' => $doctors[0]->id, 'date' => $start->toDateString(),
                'time_slot' => '12:00 - 12:20', 's_time' => $start->toDateTimeString(), 'e_time' => $start->copy()->addMinutes(20)->toDateTimeString(),
                's_time_key' => $start->format('YmdHi'), 'status' => $status, 'remarks' => 'Synthetic ' . $status, 'add_date' => $start->toDateString(),
                'registration_time' => $start->toDateTimeString(), 'user' => '', 'request' => '', 'branch_id' => $branches[0]->id,
                'cancelled_at' => $status === 'cancelled' ? $start->copy()->subDay() : null,
                'cancellation_reason' => $status === 'cancelled' ? 'Patient travelling' : null,
            ]);
        }

        $first = PatientFeedback::where('needs_attention', true)->orderBy('id')->first();
        if ($first) {
            $feedback->review($first, ['moderation_note' => 'Called the patient and apologised; clinic running late due to an emergency.']);
        }
    }

    private function branchStamps(array $branches): void
    {
        foreach (Appointment::whereNull('branch_id')->orderBy('id')->get() as $i => $appointment) {
            $appointment->update(['branch_id' => $branches[$i % 2]->id]);
        }
        foreach (Payment::whereNull('branch_id')->orderBy('id')->get() as $i => $invoice) {
            $invoice->update(['branch_id' => $branches[$i % 2]->id]);
        }
    }

    private function pharmacyBatches(): void
    {
        $stock = app(PharmacyStock::class);
        $medicines = Medicine::orderBy('id')->get();
        if ($medicines->isEmpty() || MedicineBatch::where('batch_no', 'like', 'DEMO-%')->exists()) {
            return;
        }

        $plan = [
            0 => ['reorder' => 150, 'batches' => [['DEMO-AMX-EXP', 18, now()->subDays(12)], ['DEMO-AMX-SOON', 30, now()->addDays(25)]]],
            1 => ['reorder' => 100, 'batches' => [['DEMO-PCM-2027', 200, now()->addMonths(14)]]],
            2 => ['reorder' => 80, 'batches' => [['DEMO-MET-SOON', 15, now()->addDays(40)]]],
            3 => ['reorder' => 40, 'batches' => []],
            4 => ['reorder' => 10, 'batches' => [['DEMO-SYR-EXP', 6, now()->subDays(3)]]],
        ];

        foreach ($plan as $index => $config) {
            $medicine = $medicines->get($index);
            if (! $medicine) {
                continue;
            }
            $medicine->update(['reorder_level' => $config['reorder']]);
            foreach ($config['batches'] as [$no, $qty, $expires]) {
                if ($expires->isPast()) {
                    $batch = MedicineBatch::create([
                        'medicine_id' => $medicine->id, 'batch_no' => $no, 'manufactured_on' => $expires->copy()->subYears(2)->toDateString(),
                        'expires_on' => $expires->toDateString(), 'quantity_received' => $qty, 'quantity_available' => $qty,
                        'cost_price' => 2.5, 'supplier' => 'Synthetic Pharma Distributors', 'received_on' => $expires->copy()->subYear()->toDateString(),
                    ]);
                    $medicine->increment('quantity', $qty);
                    DB::table('stock_movement')->insert([
                        'medicine_id' => $medicine->id, 'medicine_batch_id' => $batch->id, 'type' => 'receipt', 'quantity' => $qty,
                        'balance_after' => (int) $medicine->fresh()->quantity, 'reference_type' => 'medicine_batch', 'reference_id' => $batch->id,
                        'reason' => 'Synthetic historical receipt', 'user_id' => Auth::id(), 'created_at' => $expires->copy()->subYear(),
                    ]);
                } else {
                    $stock->receive($medicine, [
                        'batch_no' => $no, 'quantity' => $qty, 'manufactured_on' => now()->subMonths(6)->toDateString(),
                        'expires_on' => $expires->toDateString(), 'cost_price' => 2.5, 'supplier' => 'Synthetic Pharma Distributors',
                    ]);
                }
            }
        }

        app(PharmacyAlerts::class)->scan();
    }

    private function deposits(): void
    {
        if (DB::table('patient_deposit_transaction')->exists()) {
            return;
        }

        $ledger = app(DepositLedger::class);
        $owing = Payment::orderBy('id')->get()->first(fn ($i) => $i->balance() > 0.004);
        $patients = Patient::orderBy('id')->take(4)->get();
        if ($owing && ($debtor = Patient::find($owing->patient))) {
            $patients = collect([$debtor])->merge($patients->reject(fn ($p) => $p->id === $debtor->id))->values();
        }
        if ($patients->count() < 3) {
            return;
        }

        $ledger->record($patients[0], ['amount' => 5000, 'method' => 'Cash', 'notes' => 'Advance for planned admission', 'received_at' => now()->subDays(6)->toDateTimeString()]);
        $ledger->record($patients[0], ['amount' => 1500, 'method' => 'Card', 'transaction_reference' => 'POS-DEMO-1', 'received_at' => now()->subDays(2)->toDateTimeString()]);
        $second = $ledger->record($patients[1], ['amount' => 2000, 'method' => 'Bank transfer', 'transaction_reference' => 'TRF-DEMO-7', 'received_at' => now()->subDays(4)->toDateTimeString()]);
        $ledger->record($patients[2], ['amount' => 800, 'method' => 'Cash', 'received_at' => now()->subDay()->toDateTimeString()]);

        $invoice = Payment::where('patient', $patients[0]->id)->get()->first(fn ($i) => $i->balance() > 0.004);
        if ($invoice) {
            $ledger->applyToInvoice($invoice, min(1000, $invoice->balance()));
        }

        $ledger->refund($second, 500, 'Bank transfer', 'Planned procedure cost less than the advance taken');
    }

    private function notifications(): void
    {
        HospitalSettings::set(['reminders.channels' => 'sms,email']);
        app(AppointmentNotifier::class)->queueDueReminders();
        app(AppointmentNotifier::class)->dispatchPending();
    }
}
