<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientFeedback;
use App\Services\AppointmentBookingService;
use App\Services\FeedbackService;
use App\Support\HospitalSettings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PortalBookingController extends Controller
{
    public function __construct(private AppointmentBookingService $booking)
    {
    }

    public function home(Request $request)
    {
        $term = trim((string) $request->input('q', ''));
        $department = trim((string) $request->input('department', ''));

        $doctors = $this->booking->bookableDoctors()
            ->when($term !== '', fn ($c) => $c->filter(fn ($d) => stripos($d->name . ' ' . $d->department . ' ' . strip_tags((string) $d->profile), $term) !== false))
            ->when($department !== '', fn ($c) => $c->where('department', $department))
            ->values();

        return view('portal.home', [
            'doctors' => $doctors,
            'departments' => $this->booking->bookableDoctors()->pluck('department')->filter()->unique()->sort()->values(),
            'term' => $term,
            'department' => $department,
            'enabled' => HospitalSettings::bool('booking.enabled'),
        ]);
    }

    public function doctor(Request $request, $id)
    {
        $doctor = Doctor::findOrFail($id);
        abort_unless($this->booking->isBookable($doctor->id), 404);

        $date = $this->pickDate($request->input('date'));
        $reschedule = null;
        if ($request->filled('reschedule') && $patient = $this->patient()) {
            $reschedule = Appointment::where('booking_reference', $request->input('reschedule'))->where('patient', $patient->id)->first();
            if ($reschedule && (int) $reschedule->doctor !== (int) $doctor->id) {
                $reschedule = null;
            }
        }

        return view('portal.doctor', [
            'doctor' => $doctor,
            'date' => $date,
            'dates' => $this->dateOptions(),
            'slots' => $this->booking->availableSlots($doctor->id, $date->toDateString()),
            'reschedule' => $reschedule,
            'enabled' => HospitalSettings::bool('booking.enabled'),
        ]);
    }

    public function slots(Request $request)
    {
        $data = $request->validate([
            'doctor' => 'required|integer|exists:doctor,id',
            'date' => 'required|date_format:Y-m-d',
        ]);

        return response()->json([
            'date' => $data['date'],
            'slots' => $this->booking->availableSlots((int) $data['doctor'], $data['date']),
        ]);
    }

    public function book(Request $request)
    {
        $data = $request->validate([
            'doctor' => 'required|integer|exists:doctor,id',
            'date' => 'required|date_format:Y-m-d',
            'time' => 'required|date_format:H:i',
            'website' => 'nullable|size:0',
        ], [
            'time.required' => 'Choose one of the available times.',
        ]);

        $appointment = $this->booking->bookForPatient($this->patient(), (int) $data['doctor'], $data['date'], $data['time']);

        return redirect('/portal/appointments/' . $appointment->booking_reference)
            ->with('success', 'Your appointment is booked. Keep your booking reference: ' . $appointment->booking_reference . '.');
    }

    public function appointments()
    {
        $patient = $this->patient();
        $all = Appointment::where('patient', $patient->id)->orderByDesc('s_time')->get();
        $now = now();

        $upcoming = $all->filter(fn ($a) => $a->status === 'scheduled' && $a->startsAt() && $a->startsAt()->gte($now))->sortBy('s_time')->values();
        $past = $all->reject(fn ($a) => $upcoming->contains('id', $a->id))->values();

        return view('portal.appointments', [
            'patient' => $patient,
            'upcoming' => $upcoming,
            'past' => $past,
            'doctors' => Doctor::whereIn('id', $all->pluck('doctor')->filter()->unique())->get(['id', 'name', 'department'])->keyBy('id'),
            'feedback' => PatientFeedback::where('patient_id', $patient->id)->get()->keyBy('appointment_id'),
            'feedbackService' => app(FeedbackService::class),
            'booking' => $this->booking,
        ]);
    }

    public function show($reference)
    {
        $appointment = $this->owned($reference);

        return view('portal.appointment', [
            'appointment' => $appointment,
            'doctor' => Doctor::find($appointment->doctor),
            'patient' => $this->patient(),
            'canCancel' => $this->booking->canCancel($appointment),
            'canReschedule' => $this->booking->canReschedule($appointment),
            'feedback' => PatientFeedback::where('appointment_id', $appointment->id)->first(),
            'feedbackEligible' => app(FeedbackService::class)->isEligible($appointment, $this->patient()),
        ]);
    }

    public function cancel(Request $request, $reference)
    {
        $data = $request->validate(['reason' => 'nullable|string|max:250']);
        $appointment = $this->booking->cancelByPatient($this->owned($reference), $this->patient(), $data['reason'] ?? null);

        return redirect('/portal/appointments/' . $appointment->booking_reference)->with('success', 'Your appointment has been cancelled.');
    }

    public function reschedule(Request $request, $reference)
    {
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'time' => 'required|date_format:H:i',
        ], [
            'time.required' => 'Choose one of the available times.',
        ]);

        $appointment = $this->booking->rescheduleByPatient($this->owned($reference), $this->patient(), $data['date'], $data['time']);

        return redirect('/portal/appointments/' . $appointment->booking_reference)->with('success', 'Your appointment has been moved to ' . $appointment->startsAt()->format('l j F Y \a\t H:i') . '.');
    }

    private function owned(string $reference): Appointment
    {
        return Appointment::where('booking_reference', $reference)->where('patient', $this->patient()->id)->firstOrFail();
    }

    private function patient(): ?Patient
    {
        $account = Auth::guard('patient')->user();

        return $account ? $account->patient : null;
    }

    private function pickDate($value): Carbon
    {
        $options = $this->dateOptions();
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $date = Carbon::parse($value)->startOfDay();
            if ($date->gte($options[0]) && $date->lte(end($options))) {
                return $date;
            }
        }

        return $options[0];
    }

    private function dateOptions(): array
    {
        $dates = [];
        $days = max(1, HospitalSettings::int('booking.max_days_ahead'));
        for ($i = 0; $i <= $days; $i++) {
            $dates[] = now()->startOfDay()->addDays($i);
        }

        return $dates;
    }
}
