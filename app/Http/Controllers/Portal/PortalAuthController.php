<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Support\AuditLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class PortalAuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::guard('patient')->check()) {
            return redirect('/portal/appointments');
        }

        return view('portal.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:191',
            'password' => 'required|string|max:200',
        ]);

        if (! Auth::guard('patient')->attempt(['email' => strtolower($data['email']), 'password' => $data['password']], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'Those details do not match a patient account.']);
        }

        $request->session()->regenerate();
        Auth::guard('patient')->user()->update(['last_login_at' => now()]);

        return redirect()->intended('/portal/appointments');
    }

    public function logout(Request $request)
    {
        Auth::guard('patient')->logout();
        $request->session()->regenerateToken();

        return redirect('/portal')->with('success', 'You have signed out.');
    }

    public function showRegister()
    {
        return view('portal.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|min:2|max:100',
            'email' => 'required|email|max:191|unique:patient_account,email',
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-]{7,30}$/'],
            'birthdate' => 'required|date|before:today|after:1900-01-01',
            'sex' => 'nullable|in:Male,Female,Other',
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'consent' => 'accepted',
            'website' => 'nullable|size:0',
        ], [
            'phone.regex' => 'Enter a phone number using digits, spaces, brackets or dashes.',
            'consent.accepted' => 'Please confirm that the hospital may store these details to manage your appointments.',
            'website.size' => 'Your request could not be processed.',
        ]);

        $account = DB::transaction(function () use ($data) {
            $birth = Carbon::parse($data['birthdate']);
            $patient = Patient::create([
                'patient_id' => Patient::nextPatientId(),
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'phone' => $data['phone'],
                'birthdate' => $birth->toDateString(),
                'age' => (string) $birth->age,
                'sex' => $data['sex'] ?? '',
                'img_url' => '',
                'doctor' => '',
                'address' => '',
                'bloodgroup' => '',
                'ion_user_id' => '',
                'add_date' => now()->toDateString(),
                'registration_time' => now()->toDateTimeString(),
                'how_added' => 'online portal',
            ]);

            return PatientAccount::create([
                'patient_id' => $patient->id,
                'email' => strtolower($data['email']),
                'phone' => $data['phone'],
                'password' => $data['password'],
            ]);
        });

        AuditLog::record('self-booking', 'Patient registered through the online portal', $account->patient);

        Auth::guard('patient')->login($account);
        $request->session()->regenerate();

        return redirect('/portal')->with('success', 'Your account is ready. Your hospital number is ' . $account->patient->patient_id . '.');
    }

    public function showLink()
    {
        return view('portal.link');
    }

    public function link(Request $request)
    {
        $data = $request->validate([
            'patient_id' => 'required|string|max:30',
            'phone' => 'required|string|max:30',
            'birthdate' => 'required|date',
            'email' => 'required|email|max:191|unique:patient_account,email',
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'website' => 'nullable|size:0',
        ]);

        $digits = fn ($v) => substr(preg_replace('/\D/', '', (string) $v), -9);
        $patient = Patient::where('patient_id', trim($data['patient_id']))->first();

        $matches = $patient
            && $digits($patient->phone) !== ''
            && $digits($patient->phone) === $digits($data['phone'])
            && ! empty($patient->birthdate)
            && Carbon::parse($patient->birthdate)->toDateString() === Carbon::parse($data['birthdate'])->toDateString()
            && ! PatientAccount::where('patient_id', $patient->id)->exists();

        if (! $matches) {
            throw ValidationException::withMessages([
                'patient_id' => 'We could not match those details to a hospital record that is free to link. Check them, or ask the front desk for help.',
            ]);
        }

        $account = PatientAccount::create([
            'patient_id' => $patient->id,
            'email' => strtolower($data['email']),
            'phone' => $data['phone'],
            'password' => $data['password'],
        ]);

        AuditLog::record('self-booking', 'Patient linked an existing hospital record to an online account', $patient);

        Auth::guard('patient')->login($account);
        $request->session()->regenerate();

        return redirect('/portal/appointments')->with('success', 'Your hospital record is now linked to your online account.');
    }
}
