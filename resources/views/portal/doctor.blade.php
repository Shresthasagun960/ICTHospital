@extends('portal.layout')
@section('title', $doctor->name)
@section('content')
    @php($account = auth('patient')->user())
    <p><a href="{{ url('/portal') }}"><i class="fas fa-arrow-left"></i> All doctors</a></p>

    <div class="pt-card">
        <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
            <span class="pt-avatar" style="width:56px;height:56px;border-radius:14px;background:#f0fdfa;color:#0f766e;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:22px" aria-hidden="true">{{ strtoupper(mb_substr(preg_replace('/^Dr\.?\s*/i', '', $doctor->name), 0, 1)) }}</span>
            <div>
                <h2 style="margin:0">{{ $doctor->name }}</h2>
                <div style="color:#64748b"><i class="fas fa-hospital"></i> {{ $doctor->department ?: 'General practice' }}</div>
            </div>
        </div>
        @if ($doctor->profile)
            <p style="color:#475569;margin-bottom:0">{{ strip_tags($doctor->profile) }}</p>
        @endif
    </div>

    @if ($reschedule)
        <div class="pt-alert info">
            You are moving appointment <span class="pt-ref">{{ $reschedule->booking_reference }}</span>, currently on
            {{ $reschedule->startsAt()->format('l j F Y \a\t H:i') }}. Pick a new time below.
        </div>
    @endif

    <div class="pt-card">
        <h2><i class="far fa-calendar-alt"></i> Choose a day</h2>
        <div class="pt-dates" id="pt-dates">
            @foreach ($dates as $d)
                <a class="pt-date {{ $d->isSameDay($date) ? 'active' : '' }}" data-date="{{ $d->toDateString() }}"
                   href="{{ url('/portal/doctors/' . $doctor->id) . '?' . http_build_query(array_filter(['date' => $d->toDateString(), 'reschedule' => optional($reschedule)->booking_reference])) }}">
                    {{ $d->format('D') }}<strong>{{ $d->format('j') }}</strong>{{ $d->format('M') }}
                </a>
            @endforeach
        </div>

        <form method="post" action="{{ $reschedule ? url('/portal/appointments/' . $reschedule->booking_reference . '/reschedule') : url('/portal/book') }}" id="pt-book">
            {{ csrf_field() }}
            <input type="hidden" name="doctor" value="{{ $doctor->id }}">
            <input type="hidden" name="date" id="pt-date-input" value="{{ $date->toDateString() }}">
            <div class="pt-hp" aria-hidden="true"><label>Leave this empty<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

            <h3 style="margin-top:18px">Available times on <span id="pt-date-label">{{ $date->format('l j F Y') }}</span></h3>
            <div id="pt-slot-area" aria-live="polite">
                @if (empty($slots))
                    <p class="pt-empty" id="pt-no-slots">No free times on this day. Please choose another day.</p>
                @else
                    <div class="pt-slots" role="radiogroup" aria-label="Available times">
                        @foreach ($slots as $slot)
                            <label class="pt-slot">
                                <input type="radio" name="time" value="{{ $slot['start'] }}" {{ old('time') === $slot['start'] ? 'checked' : '' }} required>
                                <span>{{ $slot['start'] }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p style="color:#64748b;font-size:13px;margin:0">Each appointment lasts about {{ $slots[0]['minutes'] }} minutes.</p>
                @endif
            </div>

            <div style="margin-top:16px">
                @if (! $enabled)
                    <div class="pt-alert info">Online booking is switched off at the moment. Please call the hospital.</div>
                @elseif ($account)
                    <button type="submit" class="pt-btn" id="pt-submit" {{ empty($slots) ? 'disabled' : '' }}>
                        <i class="fas fa-check"></i> {{ $reschedule ? 'Move my appointment to this time' : 'Book this appointment' }}
                    </button>
                    <span style="color:#64748b;font-size:13px;margin-left:8px">Booking as {{ $account->patient->name }}</span>
                @else
                    <div class="pt-alert info" style="margin:0">
                        <a href="{{ url('/portal/login') }}">Sign in</a> or <a href="{{ url('/portal/register') }}">create an account</a> to book one of these times.
                    </div>
                @endif
            </div>
        </form>
    </div>
@endsection
@section('script')
<script>
(function () {
    var dates = document.getElementById('pt-dates');
    var area = document.getElementById('pt-slot-area');
    var input = document.getElementById('pt-date-input');
    var label = document.getElementById('pt-date-label');
    var submit = document.getElementById('pt-submit');
    if (!dates || !window.fetch) { return; }
    dates.addEventListener('click', function (e) {
        var link = e.target.closest('.pt-date');
        if (!link) { return; }
        e.preventDefault();
        var date = link.getAttribute('data-date');
        Array.prototype.forEach.call(dates.querySelectorAll('.pt-date'), function (a) { a.classList.remove('active'); });
        link.classList.add('active');
        area.innerHTML = '<p class="pt-empty"><i class="fas fa-spinner fa-spin"></i> Checking free times...</p>';
        if (submit) { submit.disabled = true; }
        fetch('{{ url('/portal/slots') }}?doctor={{ $doctor->id }}&date=' + encodeURIComponent(date), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (data) {
                input.value = date;
                var d = new Date(date + 'T00:00:00');
                label.textContent = d.toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
                if (!data.slots.length) {
                    area.innerHTML = '<p class="pt-empty">No free times on this day. Please choose another day.</p>';
                    return;
                }
                var html = '<div class="pt-slots" role="radiogroup" aria-label="Available times">';
                data.slots.forEach(function (s) {
                    html += '<label class="pt-slot"><input type="radio" name="time" value="' + s.start + '" required><span>' + s.start + '</span></label>';
                });
                html += '</div><p style="color:#64748b;font-size:13px;margin:0">Each appointment lasts about ' + data.slots[0].minutes + ' minutes.</p>';
                area.innerHTML = html;
                if (submit) { submit.disabled = false; }
                history.replaceState(null, '', link.href);
            })
            .catch(function () {
                area.innerHTML = '<p class="pt-empty">Could not load the free times. <a href="' + link.href + '">Try again</a>.</p>';
            });
    });
})();
</script>
@endsection
