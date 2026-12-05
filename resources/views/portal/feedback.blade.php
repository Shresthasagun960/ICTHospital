@extends('portal.layout')
@section('title', 'Rate your visit')
@section('content')
    <p><a href="{{ url('/portal/appointments/' . $appointment->booking_reference) }}"><i class="fas fa-arrow-left"></i> Back to the appointment</a></p>

    <div class="pt-card" style="max-width:720px">
        <h2><i class="far fa-star"></i> Rate your visit</h2>
        <p style="color:#64748b;margin-top:0">
            {{ optional($doctor)->name ?? 'Doctor' }} &middot; {{ optional($appointment->startsAt())->format('l j F Y, H:i') }}
            &middot; Ref <span class="pt-ref">{{ $appointment->booking_reference }}</span>
        </p>

        @if ($existing)
            <div class="pt-alert ok"><i class="fas fa-check-circle"></i> Thank you, we received your feedback on {{ $existing->created_at->format('j F Y') }}.</div>
            <dl class="pt-dl">
                <dt>Overall</dt>
                <dd><span class="pt-static-stars">@for ($i = 1; $i <= 5; $i++)<span class="{{ $i <= $existing->overall_rating ? '' : 'off' }}">&#9733;</span>@endfor</span></dd>
                @foreach (\App\Models\PatientFeedback::ASPECTS as $field => $label)
                    @if ($existing->$field)
                        <dt>{{ $label }}</dt>
                        <dd><span class="pt-static-stars">@for ($i = 1; $i <= 5; $i++)<span class="{{ $i <= $existing->$field ? '' : 'off' }}">&#9733;</span>@endfor</span></dd>
                    @endif
                @endforeach
                @if ($existing->comments)<dt>Your comments</dt><dd>{{ $existing->comments }}</dd>@endif
            </dl>
        @elseif ($problem)
            <div class="pt-alert info">{{ $problem }}</div>
        @else
            <form method="post" action="{{ url('/portal/appointments/' . $appointment->booking_reference . '/feedback') }}">
                {{ csrf_field() }}
                @php($fields = ['overall_rating' => 'Overall hospital experience'] + \App\Models\PatientFeedback::ASPECTS)
                @foreach ($fields as $field => $label)
                    <fieldset class="pt-field" style="border:0;padding:0;margin:0 0 16px">
                        <legend style="font-weight:600;font-size:14.5px;color:#334155;margin-bottom:4px">
                            {{ $label }} @if ($field === 'overall_rating')<span style="color:#b91c1c">*</span>@else<span style="color:#64748b;font-weight:400">(optional)</span>@endif
                        </legend>
                        <div class="pt-stars" role="radiogroup" aria-label="{{ $label }}">
                            @for ($i = 5; $i >= 1; $i--)
                                <input type="radio" id="{{ $field }}-{{ $i }}" name="{{ $field }}" value="{{ $i }}" {{ (string) old($field) === (string) $i ? 'checked' : '' }} {{ $field === 'overall_rating' ? 'required' : '' }}>
                                <label for="{{ $field }}-{{ $i }}" title="{{ $i }} star{{ $i > 1 ? 's' : '' }}">&#9733;</label>
                            @endfor
                        </div>
                    </fieldset>
                @endforeach
                <div class="pt-field">
                    <label for="comments">Tell us more (optional)</label>
                    <textarea id="comments" name="comments" maxlength="2000" placeholder="What went well? What could we do better?">{{ old('comments') }}</textarea>
                    <div class="pt-hint">Please do not include other people's personal details.</div>
                </div>
                <button type="submit" class="pt-btn">Submit feedback</button>
            </form>
        @endif
    </div>
@endsection
