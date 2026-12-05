@extends('portal.layout')
@section('title', 'My appointments')
@section('content')
    <div class="pt-card">
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
            <div>
                <h2 style="margin:0">Hello, {{ $patient->name }}</h2>
                <div style="color:#64748b">Hospital number <span class="pt-ref">{{ $patient->patient_id }}</span></div>
            </div>
            <a class="pt-btn" href="{{ url('/portal') }}"><i class="fas fa-plus"></i> Book a new appointment</a>
        </div>
    </div>

    <div class="pt-card">
        <h2><i class="far fa-calendar-check"></i> Upcoming</h2>
        @if ($upcoming->isEmpty())
            <p class="pt-empty">You have no upcoming appointments.</p>
        @else
            <ul class="pt-list">
                @foreach ($upcoming as $a)
                    <li>
                        <div>
                            <strong>{{ $a->startsAt()->format('l j F Y, H:i') }}</strong>
                            <div style="color:#64748b">{{ optional($doctors->get($a->doctor))->name ?? 'Doctor' }} &middot; {{ optional($doctors->get($a->doctor))->department ?: 'General' }}</div>
                            <div style="font-size:13px;margin-top:2px">Ref <span class="pt-ref">{{ $a->booking_reference }}</span> <span class="pt-badge scheduled">Scheduled</span></div>
                        </div>
                        <a class="pt-btn ghost" href="{{ url('/portal/appointments/' . $a->booking_reference) }}">Details{{ $booking->canCancel($a) || $booking->canReschedule($a) ? ', cancel or move' : '' }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="pt-card">
        <h2><i class="fas fa-history"></i> Previous and cancelled</h2>
        @if ($past->isEmpty())
            <p class="pt-empty">No previous appointments yet.</p>
        @else
            <ul class="pt-list">
                @foreach ($past as $a)
                    @php($badge = in_array($a->status, ['scheduled', 'completed', 'cancelled'], true) ? $a->status : 'other')
                    <li>
                        <div>
                            <strong>{{ optional($a->startsAt())->format('j F Y, H:i') ?? $a->date }}</strong>
                            <div style="color:#64748b">{{ optional($doctors->get($a->doctor))->name ?? 'Doctor' }}</div>
                            <div style="font-size:13px;margin-top:2px">
                                @if ($a->booking_reference)Ref <span class="pt-ref">{{ $a->booking_reference }}</span>@endif
                                <span class="pt-badge {{ $badge }}">{{ ucfirst($a->status) }}</span>
                                @if ($feedback->has($a->id))<span class="pt-badge completed"><i class="fas fa-star"></i> Feedback given</span>@endif
                            </div>
                        </div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            @if ($a->booking_reference && $feedbackService->isEligible($a, $patient))
                                <a class="pt-btn" href="{{ url('/portal/appointments/' . $a->booking_reference . '/feedback') }}"><i class="far fa-star"></i> Rate this visit</a>
                            @endif
                            @if ($a->booking_reference)
                                <a class="pt-btn ghost" href="{{ url('/portal/appointments/' . $a->booking_reference) }}">Details</a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
