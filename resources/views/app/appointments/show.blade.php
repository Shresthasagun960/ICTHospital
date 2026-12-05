{{--
  ICTHospital - single appointment.

  Copyright (c) ICT Innovations <https://www.ictinnovations.com>
  Part of ICTHospital <https://www.icthospital.com>
  Licensed under the GNU General Public License v3.0.
--}}
@extends('layouts.master')
@section('style')
@stop
@section('content')

    @if (Session::get('success'))
        <div class="alert alert-success">
            <button data-dismiss="alert" class="close" type="button">&times;</button>
            {{ Session::get('success') }}
        </div>
    @endif

    <div class="row">
        <div class="box col-md-12">
            <div class="box-inner">
                <div data-original-title="" class="box-header well">
                    <h2><i class="glyphicon glyphicon-calendar"></i>
                        {{ $patient ? $patient->name : 'Unknown patient' }}
                        <small>{{ $appointment->date }} {{ $appointment->time_slot }}</small>
                    </h2>
                    <div class="box-icon">
                        @if ($appointment->mode === 'video' && $appointment->video_room)<a href="{{ \App\Support\Telemedicine::url($appointment) }}" target="_blank" rel="noopener" class="btn btn-success btn-sm"><i class="glyphicon glyphicon-facetime-video"></i> Start video call</a>@endif
                        @if (\App\Support\Permissions::allows('consultation_add'))<a href="{{ url('/consultations/visit/' . $appointment->id) }}" class="btn btn-info btn-sm"><i class="glyphicon glyphicon-heart"></i> Consultation</a>@endif
                        <a href="{{ url('/appointments/' . $appointment->id . '/edit') }}" class="btn btn-default btn-sm">
                            <i class="glyphicon glyphicon-heart"></i> Record vitals / edit
                        </a>
                        <a href="{{ url('/appointments?date=' . $appointment->date) }}" class="btn btn-default btn-sm">
                            Back to day view
                        </a>
                    </div>
                </div>
                <div class="box-content">
                    @if ($appointment->mode === 'video' && $appointment->video_room)
                        <div class="alert alert-info">Video consultation. Patient link: <input readonly class="form-control input-sm" style="display:inline-block;width:60%" value="{{ \App\Support\Telemedicine::url($appointment) }}" onclick="this.select()"> Send it to the patient by SMS or WhatsApp.</div>
                    @endif

                    <table class="table table-striped">
                        <tbody>
                            <tr>
                                <th style="width:220px">Patient</th>
                                <td>
                                    @if ($patient)
                                        <a href="{{ url('/patients/' . $patient->id) }}">{{ $patient->name }}</a>
                                        ({{ $patient->patient_id }})
                                    @else
                                        Unknown
                                    @endif
                                </td>
                            </tr>
                            <tr><th>Doctor</th><td>{{ $doctor ? $doctor->name : 'Unknown' }}</td></tr>
                            <tr><th>Date</th><td>{{ $appointment->date }}</td></tr>
                            <tr><th>Time</th><td>{{ $appointment->time_slot }}</td></tr>
                            <tr><th>Status</th><td>{{ ucfirst($appointment->status) }}</td></tr>
                            <tr><th>Remarks</th><td>{{ $appointment->remarks ?: '-' }}</td></tr>
                            <tr><th>Blood pressure</th><td>{{ $appointment->b_p ?: '-' }}</td></tr>
                            <tr><th>Pulse</th><td>{{ $appointment->pulse ?: '-' }}</td></tr>
                            <tr><th>Temperature</th><td>{{ $appointment->temprature ?: '-' }}</td></tr>
                            <tr><th>Weight</th><td>{{ $appointment->weight ?: '-' }}</td></tr>
                            <tr><th>Booked</th><td>{{ $appointment->registration_time ?: $appointment->add_date }}
                                {{ $appointment->source === 'portal' ? ' online by the patient' : ' by hospital staff' }}</td></tr>
                            @if ($appointment->booking_reference)<tr><th>Booking reference</th><td>{{ $appointment->booking_reference }}</td></tr>@endif
                            @if ($appointment->reschedule_count)<tr><th>Rescheduled</th><td>{{ $appointment->reschedule_count }} time(s)</td></tr>@endif
                            @if ($appointment->status === 'cancelled' && $appointment->cancelled_at)<tr><th>Cancelled</th><td>{{ $appointment->cancelled_at }} &middot; {{ $appointment->cancellation_reason }}</td></tr>@endif
                        </tbody>
                    </table>

                    @if (\App\Support\Permissions::allows('notification_log_view'))
                        @php($trail = $appointment->notifications()->orderBy('id')->get())
                        <h4 style="font-size:15px;margin-top:20px">Notifications for this appointment</h4>
                        @if ($trail->isEmpty())
                            <p class="text-muted">None sent yet. Reminders go out at the intervals set under Online Booking, Reminder Settings.</p>
                        @else
                            <table class="table table-bordered table-condensed">
                                <thead><tr><th>Created</th><th>Notification</th><th>Channel</th><th>Status</th><th>Detail</th></tr></thead>
                                <tbody>
                                @foreach ($trail as $n)
                                    <tr><td>{{ $n->created_at->format('Y-m-d H:i') }}</td><td>{{ $n->typeLabel() }}</td><td>{{ strtoupper($n->channel) }}</td>
                                        <td><span class="label label-{{ $n->statusClass() }}">{{ \App\Models\AppointmentNotification::STATUSES[$n->status] ?? $n->status }}</span></td>
                                        <td><small>{{ $n->last_error }}</small></td></tr>
                                @endforeach
                                </tbody>
                            </table>
                        @endif
                    @endif

                </div>
            </div>
        </div>
    </div>
@stop
@section('script')
@stop
