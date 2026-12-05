@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')

    @php($current = old('offsets', $offsets))
    @php($chosen = old('channels', $channels))
    <div class="row">
        <div class="box col-md-7">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-cog"></i> Appointment reminder settings</h2>
                    <div class="box-icon"><a href="{{ url('/notifications') }}" class="btn btn-default btn-sm">Notification history</a></div>
                </div>
                <div class="box-content">
                    <form method="post" action="{{ url('/notifications/settings') }}">
                        {{ csrf_field() }}
                        <div class="checkbox"><label><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" {{ $settings['reminders.enabled'] === '1' ? 'checked' : '' }}> Send appointment reminders</label></div>
                        <div class="checkbox"><label><input type="hidden" name="confirmations" value="0"><input type="checkbox" name="confirmations" value="1" {{ $settings['reminders.confirmations'] === '1' ? 'checked' : '' }}> Send a confirmation when an appointment is booked</label></div>
                        <div class="checkbox"><label><input type="hidden" name="cancellations" value="0"><input type="checkbox" name="cancellations" value="1" {{ $settings['reminders.cancellations'] === '1' ? 'checked' : '' }}> Send a notice when an appointment is cancelled or moved</label></div>

                        <h4 style="font-size:15px;margin-top:18px">Reminder intervals</h4>
                        <p class="text-muted">Each interval sends one reminder that long before the appointment. If a booking is made after an interval has passed, only the nearest remaining reminder is sent.</p>
                        <div id="offset-list">
                            @foreach (array_pad($current, max(3, count($current)), '') as $value)
                                <div class="input-group" style="max-width:320px;margin-bottom:8px;display:flex;gap:8px;align-items:center">
                                    <input type="number" min="15" max="20160" name="offsets[]" class="form-control" value="{{ $value }}" placeholder="minutes">
                                    <span class="text-muted" style="white-space:nowrap">minutes before</span>
                                </div>
                            @endforeach
                        </div>
                        <p class="text-muted" style="font-size:13px">1440 = 24 hours, 720 = 12 hours, 120 = 2 hours. Leave a box empty to remove it.
                            <a href="#" onclick="var d=document.getElementById('offset-list');d.appendChild(d.lastElementChild.cloneNode(true));d.lastElementChild.querySelector('input').value='';return false;">Add another interval</a></p>

                        <h4 style="font-size:15px;margin-top:18px">Channels</h4>
                        @foreach ($gateways as $channel => $gateway)
                            <div class="checkbox"><label>
                                <input type="checkbox" name="channels[]" value="{{ $channel }}" {{ in_array($channel, $chosen, true) ? 'checked' : '' }}> {{ $gateway->label() }}
                                @if ($problem = $gateway->configurationProblem())
                                    <span class="ihx-pill amber" title="{{ $problem }}">Not delivering</span><br><small class="text-muted">{{ $problem }}</small>
                                @else
                                    <span class="ihx-pill green">Configured</span>
                                @endif
                            </label></div>
                        @endforeach

                        <h4 style="font-size:15px;margin-top:18px">Delivery</h4>
                        <div class="row">
                            <div class="col-sm-4 form-group"><label>Attempts per message</label><input type="number" min="1" max="10" name="max_attempts" class="form-control" value="{{ old('max_attempts', $settings['reminders.max_attempts']) }}"></div>
                            <div class="col-sm-4 form-group"><label>Minutes between retries</label><input type="number" min="1" max="1440" name="retry_minutes" class="form-control" value="{{ old('retry_minutes', $settings['reminders.retry_minutes']) }}"></div>
                            <div class="col-sm-4 form-group"><label>Country code for local numbers</label><input type="text" name="country_code" class="form-control" value="{{ old('country_code', $settings['reminders.country_code']) }}"></div>
                        </div>
                        <button class="btn btn-primary" type="submit">Save settings</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="box col-md-5">
            <div class="box-inner">
                <div class="box-header well"><h2><i class="glyphicon glyphicon-info-sign"></i> How reminders run</h2></div>
                <div class="box-content">
                    <dl class="ihx-dl">
                        <dt>Scheduled job</dt><dd><code>php artisan hospital:appointment-reminder</code>, every 5 minutes through the Laravel scheduler (<code>php artisan schedule:run</code> on cron).</dd>
                        <dt>Due right now</dt><dd>{{ $due }} appointment(s)</dd>
                        <dt>Duplicates</dt><dd>Each appointment gets at most one message per interval and channel. A database constraint enforces it, so re-running the job is safe.</dd>
                        <dt>Changes</dt><dd>Cancelling or moving an appointment cancels its pending reminders; a moved appointment gets reminders for its new time.</dd>
                        <dt>Failures</dt><dd>Failed messages are retried with a growing delay, up to the attempt limit, and listed in the alert centre.</dd>
                        <dt>Honest status</dt><dd>A message is marked <em>sent</em> only when the provider accepts it. The <em>log</em> mail driver is recorded as <em>logged only</em>.</dd>
                    </dl>
                    <p style="margin-top:14px">SMS goes through the existing <a href="{{ url('/ictcore') }}">ICTCore integration</a>; email uses the mail settings in <code>.env</code>.</p>
                </div>
            </div>
        </div>
    </div>
@stop
