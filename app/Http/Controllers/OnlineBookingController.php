<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorSlot;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Support\AuditLog;
use App\Support\HospitalSettings;
use Illuminate\Http\Request;

class OnlineBookingController extends BaseController
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $recent = Appointment::where('source', 'portal')->orderByDesc('id')->limit(25)->get();

        return view('app.online-booking.index', [
            'settings' => HospitalSettings::all(),
            'recent' => $recent,
            'patients' => Patient::whereIn('id', $recent->pluck('patient')->filter())->pluck('name', 'id'),
            'doctors' => Doctor::whereIn('id', $recent->pluck('doctor')->filter())->pluck('name', 'id'),
            'stats' => [
                'accounts' => PatientAccount::count(),
                'online_total' => Appointment::where('source', 'portal')->count(),
                'online_upcoming' => Appointment::where('source', 'portal')->where('status', 'scheduled')->where('s_time', '>=', now()->toDateTimeString())->count(),
                'online_cancelled' => Appointment::where('source', 'portal')->where('status', 'cancelled')->count(),
                'bookable_doctors' => DoctorSlot::where('active', true)->distinct()->count('doctor_id'),
            ],
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'enabled' => 'nullable|boolean',
            'max_days_ahead' => 'required|integer|min:1|max:180',
            'min_hours_notice' => 'required|integer|min:0|max:168',
            'cancel_hours_before' => 'required|integer|min:0|max:168',
            'reschedule_hours_before' => 'required|integer|min:0|max:168',
            'max_reschedules' => 'required|integer|min:0|max:10',
            'max_active_bookings' => 'required|integer|min:1|max:20',
            'feedback_enabled' => 'nullable|boolean',
            'feedback_window_days' => 'required|integer|min:1|max:365',
            'feedback_attention_threshold' => 'required|integer|min:1|max:4',
        ]);

        HospitalSettings::set([
            'booking.enabled' => ! empty($data['enabled']) ? '1' : '0',
            'booking.max_days_ahead' => $data['max_days_ahead'],
            'booking.min_hours_notice' => $data['min_hours_notice'],
            'booking.cancel_hours_before' => $data['cancel_hours_before'],
            'booking.reschedule_hours_before' => $data['reschedule_hours_before'],
            'booking.max_reschedules' => $data['max_reschedules'],
            'booking.max_active_bookings' => $data['max_active_bookings'],
            'feedback.enabled' => ! empty($data['feedback_enabled']) ? '1' : '0',
            'feedback.window_days' => $data['feedback_window_days'],
            'feedback.attention_threshold' => $data['feedback_attention_threshold'],
        ], auth()->id());

        AuditLog::record('self-booking', 'Updated online booking and feedback policy');

        return redirect('/online-booking')->with('success', 'Online booking policy saved.');
    }
}
