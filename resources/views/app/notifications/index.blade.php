@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')

    <div class="ihx-kpis">
        <a class="ihx-kpi is-ok" href="{{ url('/notifications?' . http_build_query(array_merge($filters, ['status' => 'sent']))) }}"><div class="ihx-kpi-label">Sent</div><div class="ihx-kpi-value">{{ (int) ($summary['sent'] ?? 0) }}</div></a>
        <a class="ihx-kpi is-info" href="{{ url('/notifications?' . http_build_query(array_merge($filters, ['status' => 'logged']))) }}"><div class="ihx-kpi-label">Logged only</div><div class="ihx-kpi-value">{{ (int) ($summary['logged'] ?? 0) }}</div><div class="ihx-kpi-note">No delivering transport</div></a>
        <a class="ihx-kpi is-warning" href="{{ url('/notifications?' . http_build_query(array_merge($filters, ['status' => 'pending']))) }}"><div class="ihx-kpi-label">Pending</div><div class="ihx-kpi-value">{{ (int) ($summary['pending'] ?? 0) + (int) ($summary['sending'] ?? 0) }}</div></a>
        <a class="ihx-kpi is-danger" href="{{ url('/notifications?' . http_build_query(array_merge($filters, ['status' => 'failed']))) }}"><div class="ihx-kpi-label">Failed</div><div class="ihx-kpi-value">{{ (int) ($summary['failed'] ?? 0) }}</div></a>
        <a class="ihx-kpi" href="{{ url('/notifications?' . http_build_query(array_merge($filters, ['status' => 'skipped']))) }}"><div class="ihx-kpi-label">Skipped / cancelled</div><div class="ihx-kpi-value">{{ (int) ($summary['skipped'] ?? 0) + (int) ($summary['cancelled'] ?? 0) }}</div></a>
    </div>

    @foreach ($gateways as $channel => $gateway)
        @if (in_array($channel, $channels, true) && ($problem = $gateway->configurationProblem()))
            <div class="alert alert-warning"><strong>{{ $gateway->label() }}:</strong> {{ $problem }}</div>
        @endif
    @endforeach

    <div class="row">
        <div class="box col-md-12">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-bell"></i> Appointment notification history</h2>
                    <div class="box-icon">
                        @if (\App\Support\Permissions::allows('notification_settings'))
                            <form method="post" action="{{ url('/notifications/run') }}" style="display:inline">{{ csrf_field() }}<button class="btn btn-default btn-sm" type="submit"><i class="glyphicon glyphicon-play"></i> Run reminder job now</button></form>
                            <a href="{{ url('/notifications/settings') }}" class="btn btn-primary btn-sm"><i class="glyphicon glyphicon-cog"></i> Settings</a>
                        @endif
                    </div>
                </div>
                <div class="box-content">
                    <form method="get" action="{{ url('/notifications') }}" class="ihx-filter">
                        <div class="form-group"><label>Status</label>
                            <select name="status" class="form-control"><option value="">Any</option>
                                @foreach ($statuses as $k => $v)<option value="{{ $k }}" {{ $filters['status'] === $k ? 'selected' : '' }}>{{ $v }}</option>@endforeach
                            </select></div>
                        <div class="form-group"><label>Type</label>
                            <select name="type" class="form-control"><option value="">Any</option>
                                @foreach ($types as $k => $v)<option value="{{ $k }}" {{ $filters['type'] === $k ? 'selected' : '' }}>{{ $v }}</option>@endforeach
                            </select></div>
                        <div class="form-group"><label>Channel</label>
                            <select name="channel" class="form-control"><option value="">Any</option>
                                @foreach ($gateways as $k => $g)<option value="{{ $k }}" {{ $filters['channel'] === $k ? 'selected' : '' }}>{{ $g->label() }}</option>@endforeach
                            </select></div>
                        <div class="form-group"><label>Created from</label><input type="date" name="from" class="form-control" value="{{ $filters['from'] }}"></div>
                        <div class="form-group"><label>to</label><input type="date" name="to" class="form-control" value="{{ $filters['to'] }}"></div>
                        <div class="form-group" style="min-width:auto"><button class="btn btn-primary" type="submit">Filter</button></div>
                    </form>

                    @if ($logs->isEmpty())
                        <div class="ihx-empty"><i class="glyphicon glyphicon-bell"></i>No notifications match these filters.</div>
                    @else
                        <div class="table-responsive">
                        <table class="table table-striped table-bordered">
                            <thead><tr><th>Created</th><th>Patient</th><th>Appointment</th><th>Notification</th><th>Channel</th><th>Recipient</th><th>Status</th><th>Attempts</th><th>Detail</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($logs as $log)
                                <tr>
                                    <td style="white-space:nowrap">{{ $log->created_at->format('Y-m-d H:i') }}</td>
                                    <td>{{ $patients[$log->patient_id] ?? '-' }}</td>
                                    <td style="white-space:nowrap"><a href="{{ url('/appointments/' . $log->appointment_id) }}">#{{ $log->appointment_id }}</a> {{ $log->appointment_start->format('d M H:i') }}</td>
                                    <td>{{ $log->typeLabel() }}</td>
                                    <td>{{ strtoupper($log->channel) }}</td>
                                    <td>{{ $log->recipient ? \Illuminate\Support\Str::mask($log->recipient, '*', 3, max(0, strlen($log->recipient) - 6)) : '-' }}</td>
                                    <td><span class="label label-{{ $log->statusClass() }}">{{ $statuses[$log->status] ?? $log->status }}</span>
                                        @if ($log->sent_at)<br><small class="text-muted">{{ $log->sent_at->format('d M H:i') }}</small>@endif</td>
                                    <td>{{ $log->attempts }} / {{ $maxAttempts }}
                                        @if ($log->status === 'failed' && $log->next_attempt_at)<br><small class="text-muted">retry {{ $log->next_attempt_at->format('H:i') }}</small>@endif</td>
                                    <td style="min-width:260px;max-width:380px"><small>{{ $log->last_error ?: \Illuminate\Support\Str::limit($log->message, 90) }}</small></td>
                                    <td>
                                        @if (in_array($log->status, ['failed', 'skipped'], true) && \App\Support\Permissions::allows('notification_settings'))
                                            <form method="post" action="{{ url('/notifications/' . $log->id . '/retry') }}">{{ csrf_field() }}<button class="btn btn-default btn-sm" type="submit"><i class="glyphicon glyphicon-repeat"></i> Retry</button></form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                        </div>
                        {{ $logs->links() }}
                    @endif
                </div>
            </div>
        </div>
    </div>
@stop
