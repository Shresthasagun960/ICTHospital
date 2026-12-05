@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')

    <div class="row">
        <div class="box col-md-7">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-star"></i> Feedback #{{ $feedback->id }}</h2>
                    <div class="box-icon"><a href="{{ url('/feedback') }}" class="btn btn-default btn-sm">All feedback</a></div>
                </div>
                <div class="box-content">
                    @if ($feedback->needs_attention)<div class="alert alert-danger"><strong>Needs attention.</strong> This rating is at or below the attention threshold.</div>@endif
                    <dl class="ihx-dl">
                        <dt>Submitted</dt><dd>{{ $feedback->created_at->format('l j F Y, H:i') }}</dd>
                        <dt>Patient</dt><dd><a href="{{ url('/patients/' . $feedback->patient_id) }}">{{ optional($feedback->patient)->name }}</a> ({{ optional($feedback->patient)->patient_id }})</dd>
                        <dt>Visit</dt><dd><a href="{{ url('/appointments/' . $feedback->appointment_id) }}">{{ optional($feedback->appointment)->date }} {{ optional($feedback->appointment)->time_slot }}</a></dd>
                        <dt>Doctor</dt><dd>{{ optional($feedback->doctor)->name ?? '-' }}</dd>
                        <dt>Department</dt><dd>{{ $feedback->department ?: '-' }}</dd>
                        <dt>Overall</dt><dd>@include('app.partials._stars', ['value' => $feedback->overall_rating, 'showNumber' => true])</dd>
                        @foreach (\App\Models\PatientFeedback::ASPECTS as $field => $label)
                            <dt>{{ $label }}</dt><dd>@include('app.partials._stars', ['value' => $feedback->$field, 'showNumber' => true])</dd>
                        @endforeach
                        <dt>Comments</dt><dd style="white-space:pre-line">{{ $feedback->comments ?: 'No written comment.' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="box col-md-5">
            <div class="box-inner">
                <div class="box-header well"><h2><i class="glyphicon glyphicon-check"></i> Moderation</h2></div>
                <div class="box-content">
                    <dl class="ihx-dl" style="margin-bottom:16px">
                        <dt>Status</dt><dd><span class="ihx-pill {{ $feedback->status === 'reviewed' ? 'green' : 'amber' }}">{{ ucfirst($feedback->status) }}</span> @if ($feedback->is_hidden)<span class="ihx-pill grey">Hidden from reports</span>@endif</dd>
                        @if ($feedback->reviewed_at)
                            <dt>Reviewed</dt><dd>{{ $feedback->reviewed_at->format('j M Y H:i') }} by {{ trim(optional($feedback->reviewer)->firstname . ' ' . optional($feedback->reviewer)->lastname) ?: 'staff' }}</dd>
                        @endif
                        @if ($feedback->moderation_note)<dt>Note</dt><dd>{{ $feedback->moderation_note }}</dd>@endif
                    </dl>
                    @if ($canModerate)
                        <form method="post" action="{{ url('/feedback/' . $feedback->id . '/review') }}">
                            {{ csrf_field() }}
                            <div class="form-group"><label>Internal note or action taken</label><textarea name="moderation_note" class="form-control" rows="4" maxlength="500">{{ old('moderation_note', $feedback->moderation_note) }}</textarea></div>
                            <div class="checkbox"><label><input type="hidden" name="is_hidden" value="0"><input type="checkbox" name="is_hidden" value="1" {{ $feedback->is_hidden ? 'checked' : '' }}> Hide from averages and reports (for abusive or irrelevant content)</label></div>
                            <button type="submit" class="btn btn-primary">{{ $feedback->status === 'reviewed' ? 'Update review' : 'Mark as reviewed' }}</button>
                        </form>
                    @else
                        <p class="text-muted">You can read feedback but not moderate it.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@stop
