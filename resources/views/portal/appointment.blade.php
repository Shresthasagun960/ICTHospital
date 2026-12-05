@extends('portal.layout')
@section('title', 'Appointment ' . $appointment->booking_reference)
@section('content')
    <p><a href="{{ url('/portal/appointments') }}"><i class="fas fa-arrow-left"></i> My appointments</a></p>

    @php($badge = in_array($appointment->status, ['scheduled', 'completed', 'cancelled'], true) ? $appointment->status : 'other')
    <div class="pt-card">
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start">
            <div>
                <h2 style="margin-bottom:4px">
                    @if ($appointment->status === 'scheduled')<i class="fas fa-check-circle" style="color:#0f766e"></i> Appointment confirmed
                    @else Appointment details @endif
                </h2>
                <div>Booking reference <span class="pt-ref" style="font-size:16px">{{ $appointment->booking_reference }}</span></div>
            </div>
            <span class="pt-badge {{ $badge }}" style="font-size:14px">{{ ucfirst($appointment->status) }}</span>
        </div>
        <hr style="border:0;border-top:1px solid #e2e8f0;margin:16px 0">
        <dl class="pt-dl">
            <dt>Patient</dt><dd>{{ $patient->name }} ({{ $patient->patient_id }})</dd>
            <dt>Doctor</dt><dd>{{ optional($doctor)->name ?? '-' }}</dd>
            <dt>Department</dt><dd>{{ optional($doctor)->department ?: 'General' }}</dd>
            <dt>Date</dt><dd>{{ optional($appointment->startsAt())->format('l j F Y') }}</dd>
            <dt>Time</dt><dd>{{ $appointment->time_slot }}</dd>
            <dt>Booked</dt><dd>{{ $appointment->isOnline() ? 'Online by you' : 'By the hospital' }}</dd>
            @if ($appointment->reschedule_count > 0)<dt>Moved</dt><dd>{{ $appointment->reschedule_count }} time(s)</dd>@endif
            @if ($appointment->status === 'cancelled')
                <dt>Cancelled</dt><dd>{{ $appointment->cancelled_at ? \Carbon\Carbon::parse($appointment->cancelled_at)->format('j F Y H:i') : '' }} &middot; {{ $appointment->cancellation_reason }}</dd>
            @endif
        </dl>
        @if ($appointment->status === 'scheduled')
            <p style="color:#64748b;margin-bottom:0;margin-top:14px"><i class="fas fa-info-circle"></i> Please arrive 10 minutes early and bring your booking reference.</p>
        @endif
    </div>

    @if ($appointment->status === 'scheduled')
        <div class="pt-grid">
            <div class="pt-card">
                <h3><i class="fas fa-exchange-alt"></i> Move this appointment</h3>
                @if ($canReschedule)
                    <p style="color:#64748b">Choose a new time with the same doctor.</p>
                    <a class="pt-btn ghost" href="{{ url('/portal/doctors/' . $appointment->doctor . '?reschedule=' . $appointment->booking_reference . '&date=' . $appointment->startsAt()->toDateString()) }}">Pick a new time</a>
                @else
                    <p style="color:#64748b;margin-bottom:0">This appointment can no longer be moved online, either because it is too close or it has already been moved the maximum number of times. Please call the hospital.</p>
                @endif
            </div>
            <div class="pt-card">
                <h3><i class="fas fa-times-circle"></i> Cancel this appointment</h3>
                @if ($canCancel)
                    <form method="post" action="{{ url('/portal/appointments/' . $appointment->booking_reference . '/cancel') }}" onsubmit="return confirm('Cancel this appointment? The time will be offered to other patients.');">
                        {{ csrf_field() }}
                        <div class="pt-field">
                            <label for="reason">Reason (optional)</label>
                            <input id="reason" name="reason" maxlength="250" placeholder="e.g. feeling better, clash with work">
                        </div>
                        <button type="submit" class="pt-btn danger">Cancel appointment</button>
                    </form>
                @else
                    <p style="color:#64748b;margin-bottom:0">Online cancellation has closed for this appointment. Please call the hospital.</p>
                @endif
            </div>
        </div>
    @endif

    @if ($feedback)
        <div class="pt-card">
            <h3><i class="fas fa-star"></i> Your feedback</h3>
            <span class="pt-static-stars">@for ($i = 1; $i <= 5; $i++)<span class="{{ $i <= $feedback->overall_rating ? '' : 'off' }}">&#9733;</span>@endfor</span>
            <a href="{{ url('/portal/appointments/' . $appointment->booking_reference . '/feedback') }}" style="margin-left:8px">View</a>
        </div>
    @elseif ($feedbackEligible)
        <div class="pt-card">
            <h3><i class="far fa-star"></i> How was your visit?</h3>
            <p style="color:#64748b">Your rating helps us improve.</p>
            <a class="pt-btn" href="{{ url('/portal/appointments/' . $appointment->booking_reference . '/feedback') }}">Rate this visit</a>
        </div>
    @endif
@endsection
