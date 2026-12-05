@extends('portal.layout')
@section('title', 'Find a doctor')
@section('hero')
    <h1>Book an appointment online</h1>
    <p>Choose a doctor, pick a free time and get your booking reference straight away. You can cancel or move the appointment from your account.</p>
@endsection
@section('content')
    @if (! $enabled)
        <div class="pt-alert info">Online booking is switched off at the moment. You can still browse our doctors; please call the hospital to book.</div>
    @endif

    <div class="pt-card">
        <form method="get" action="{{ url('/portal') }}" class="pt-filter" role="search">
            <div class="pt-field" style="margin:0">
                <label for="q">Search by name, speciality or keyword</label>
                <input id="q" type="search" name="q" value="{{ $term }}" placeholder="e.g. cardiology, Dr Khan" maxlength="100">
            </div>
            <div class="pt-field" style="margin:0">
                <label for="department">Department</label>
                <select id="department" name="department">
                    <option value="">All departments</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d }}" {{ $department === $d ? 'selected' : '' }}>{{ $d }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="pt-btn"><i class="fas fa-search"></i> Search</button>
        </form>
    </div>

    @if ($doctors->isEmpty())
        <div class="pt-card pt-empty">
            <i class="fas fa-user-md" style="font-size:28px;color:#94a3b8"></i>
            <p>No doctors match your search. Try another name or department{{ $term || $department ? '' : ', or check back later' }}.</p>
            @if ($term || $department)<a class="pt-btn ghost" href="{{ url('/portal') }}">Show all doctors</a>@endif
        </div>
    @else
        <div class="pt-grid">
            @foreach ($doctors as $doctor)
                <article class="pt-card pt-doctor">
                    <div style="display:flex;gap:12px;align-items:center">
                        <span class="pt-avatar" aria-hidden="true">{{ strtoupper(mb_substr(preg_replace('/^Dr\.?\s*/i', '', $doctor->name), 0, 1)) }}</span>
                        <div>
                            <h3>{{ $doctor->name }}</h3>
                            <div class="pt-meta"><i class="fas fa-hospital"></i> {{ $doctor->department ?: 'General practice' }}</div>
                        </div>
                    </div>
                    @if ($doctor->profile)
                        <p class="pt-meta" style="margin:0">{{ \Illuminate\Support\Str::limit(strip_tags($doctor->profile), 140) }}</p>
                    @endif
                    <div class="pt-actions">
                        <a class="pt-btn block" href="{{ url('/portal/doctors/' . $doctor->id) }}"><i class="far fa-calendar-alt"></i> See available times</a>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
@endsection
