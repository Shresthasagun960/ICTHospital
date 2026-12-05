@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')

    <div class="ihx-kpis">
        <div class="ihx-kpi is-ok"><div class="ihx-kpi-label">Patient accounts</div><div class="ihx-kpi-value">{{ number_format($stats['accounts']) }}</div></div>
        <a class="ihx-kpi is-info" href="{{ url('/appointments?source=portal&date=' . now()->toDateString()) }}"><div class="ihx-kpi-label">Online bookings</div><div class="ihx-kpi-value">{{ number_format($stats['online_total']) }}</div><div class="ihx-kpi-note">{{ $stats['online_upcoming'] }} upcoming</div></a>
        <div class="ihx-kpi is-warning"><div class="ihx-kpi-label">Cancelled online</div><div class="ihx-kpi-value">{{ number_format($stats['online_cancelled']) }}</div></div>
        <div class="ihx-kpi"><div class="ihx-kpi-label">Doctors bookable online</div><div class="ihx-kpi-value">{{ $stats['bookable_doctors'] }}</div><div class="ihx-kpi-note">Doctors with weekly slots</div></div>
    </div>

    <div class="row">
        <div class="box col-md-5">
            <div class="box-inner">
                <div class="box-header well"><h2><i class="glyphicon glyphicon-cog"></i> Online booking policy</h2>
                    <div class="box-icon"><a href="{{ url('/portal') }}" target="_blank" rel="noopener" class="btn btn-default btn-sm"><i class="glyphicon glyphicon-new-window"></i> Open patient portal</a></div>
                </div>
                <div class="box-content">
                    <form method="post" action="{{ url('/online-booking') }}">
                        {{ csrf_field() }}
                        <div class="checkbox"><label><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" {{ $settings['booking.enabled'] === '1' ? 'checked' : '' }}> Patients can book online</label></div>
                        <div class="row">
                            <div class="col-sm-6 form-group"><label>Book up to (days ahead)</label><input type="number" min="1" max="180" name="max_days_ahead" class="form-control" value="{{ old('max_days_ahead', $settings['booking.max_days_ahead']) }}"></div>
                            <div class="col-sm-6 form-group"><label>Minimum notice (hours)</label><input type="number" min="0" max="168" name="min_hours_notice" class="form-control" value="{{ old('min_hours_notice', $settings['booking.min_hours_notice']) }}"></div>
                            <div class="col-sm-6 form-group"><label>Cancel up to (hours before)</label><input type="number" min="0" max="168" name="cancel_hours_before" class="form-control" value="{{ old('cancel_hours_before', $settings['booking.cancel_hours_before']) }}"></div>
                            <div class="col-sm-6 form-group"><label>Reschedule up to (hours before)</label><input type="number" min="0" max="168" name="reschedule_hours_before" class="form-control" value="{{ old('reschedule_hours_before', $settings['booking.reschedule_hours_before']) }}"></div>
                            <div class="col-sm-6 form-group"><label>Times one booking may be moved</label><input type="number" min="0" max="10" name="max_reschedules" class="form-control" value="{{ old('max_reschedules', $settings['booking.max_reschedules']) }}"></div>
                            <div class="col-sm-6 form-group"><label>Upcoming bookings per patient</label><input type="number" min="1" max="20" name="max_active_bookings" class="form-control" value="{{ old('max_active_bookings', $settings['booking.max_active_bookings']) }}"></div>
                        </div>
                        <hr>
                        <h4 style="font-size:15px">Patient feedback</h4>
                        <div class="checkbox"><label><input type="hidden" name="feedback_enabled" value="0"><input type="checkbox" name="feedback_enabled" value="1" {{ $settings['feedback.enabled'] === '1' ? 'checked' : '' }}> Ask patients to rate completed visits</label></div>
                        <div class="row">
                            <div class="col-sm-6 form-group"><label>Feedback window (days after visit)</label><input type="number" min="1" max="365" name="feedback_window_days" class="form-control" value="{{ old('feedback_window_days', $settings['feedback.window_days']) }}"></div>
                            <div class="col-sm-6 form-group"><label>Flag for attention at or below (stars)</label><input type="number" min="1" max="4" name="feedback_attention_threshold" class="form-control" value="{{ old('feedback_attention_threshold', $settings['feedback.attention_threshold']) }}"></div>
                        </div>
                        <button type="submit" class="btn btn-primary">Save policy</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="box col-md-7">
            <div class="box-inner">
                <div class="box-header well"><h2><i class="glyphicon glyphicon-globe"></i> Latest online bookings</h2></div>
                <div class="box-content">
                    @if ($recent->isEmpty())
                        <div class="ihx-empty"><i class="glyphicon glyphicon-calendar"></i>No patient has booked online yet. Doctors appear on the portal once they have weekly slots under Doctors, Booking slots.</div>
                    @else
                        <table class="table table-striped table-bordered">
                            <thead><tr><th>Reference</th><th>When</th><th>Patient</th><th>Doctor</th><th>Status</th></tr></thead>
                            <tbody>
                            @foreach ($recent as $a)
                                <tr>
                                    <td><a href="{{ url('/appointments/' . $a->id) }}">{{ $a->booking_reference }}</a></td>
                                    <td>{{ $a->date }} {{ $a->time_slot }}</td>
                                    <td>{{ $patients[$a->patient] ?? '-' }}</td>
                                    <td>{{ $doctors[$a->doctor] ?? '-' }}</td>
                                    <td><span class="label label-{{ ['cancelled' => 'danger', 'completed' => 'success', 'no show' => 'warning'][$a->status] ?? 'info' }}">{{ ucfirst($a->status) }}</span></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </div>
        </div>
    </div>
@stop
