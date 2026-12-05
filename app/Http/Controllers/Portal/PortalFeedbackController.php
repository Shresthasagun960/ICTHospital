<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\PatientFeedback;
use App\Services\FeedbackService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PortalFeedbackController extends Controller
{
    public function __construct(private FeedbackService $feedback)
    {
    }

    public function create($reference)
    {
        $appointment = $this->owned($reference);

        return view('portal.feedback', [
            'appointment' => $appointment,
            'doctor' => Doctor::find($appointment->doctor),
            'problem' => $this->feedback->eligibilityProblem($appointment, $this->patient()),
            'existing' => PatientFeedback::where('appointment_id', $appointment->id)->first(),
        ]);
    }

    public function store(Request $request, $reference)
    {
        $appointment = $this->owned($reference);

        $data = $request->validate([
            'overall_rating' => 'required|integer|between:1,5',
            'doctor_rating' => 'nullable|integer|between:1,5',
            'staff_rating' => 'nullable|integer|between:1,5',
            'waiting_rating' => 'nullable|integer|between:1,5',
            'comments' => 'nullable|string|max:2000',
        ], [
            'overall_rating.required' => 'Please give an overall rating from 1 to 5 stars.',
            'overall_rating.between' => 'Ratings must be between 1 and 5 stars.',
            '*.between' => 'Ratings must be between 1 and 5 stars.',
        ]);

        $this->feedback->submit($appointment, $this->patient(), $data);

        return redirect('/portal/appointments/' . $appointment->booking_reference . '/feedback')
            ->with('success', 'Thank you. Your feedback has been received.');
    }

    private function owned(string $reference): Appointment
    {
        return Appointment::where('booking_reference', $reference)->where('patient', $this->patient()->id)->firstOrFail();
    }

    private function patient()
    {
        return Auth::guard('patient')->user()->patient;
    }
}
