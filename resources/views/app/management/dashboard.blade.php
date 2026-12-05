@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')
    @php($q = $range->query(array_filter(['branch' => $branchId])))
    @php($may = fn ($p) => \App\Support\Permissions::allows($p))

    <div class="row">
        <div class="box col-md-12">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-dashboard"></i> Hospital management dashboard</h2>
                    <div class="box-icon">
                        <a href="{{ url('/management/operations?' . http_build_query($q)) }}" class="btn btn-default btn-sm"><i class="glyphicon glyphicon-tasks"></i> Operations</a>
                        @if ($may('alert_centre_view'))<a href="{{ url('/alerts') }}" class="btn btn-default btn-sm"><i class="glyphicon glyphicon-bell"></i> Alert centre</a>@endif
                        @if ($may('management_reports'))<a href="{{ url('/analytics') }}" class="btn btn-primary btn-sm"><i class="glyphicon glyphicon-stats"></i> Reports</a>@endif
                    </div>
                </div>
                <div class="box-content">
                    @include('app.partials._range_filter', ['action' => url('/management')])
                    @if ($branchId)<p class="text-muted" style="font-size:13px;margin-top:-8px">Branch filter applies to appointments, billing, deposits and feedback. Patients, beds and pharmacy are hospital-wide.</p>@endif

                    <div class="ihx-section-title"><i class="glyphicon glyphicon-user"></i> Patients and appointments</div>
                    <div class="ihx-kpis">
                        <a class="ihx-kpi is-ok" href="{{ url('/patients') }}"><div class="ihx-kpi-label">Registered patients</div><div class="ihx-kpi-value">{{ number_format($patients['total']) }}</div><div class="ihx-kpi-note">{{ number_format($patients['new']) }} new in period</div></a>
                        <a class="ihx-kpi" href="{{ url('/analytics/appointments?' . http_build_query($q)) }}"><div class="ihx-kpi-label">Appointments</div><div class="ihx-kpi-value">{{ number_format($appointments['total']) }}</div><div class="ihx-kpi-note">{{ $appointments['online'] }} booked online</div></a>
                        <a class="ihx-kpi is-ok" href="{{ url('/appointments?status=completed') }}"><div class="ihx-kpi-label">Completed</div><div class="ihx-kpi-value">{{ number_format($appointments['completed']) }}</div></a>
                        <a class="ihx-kpi is-info" href="{{ url('/appointments?status=scheduled') }}"><div class="ihx-kpi-label">Pending</div><div class="ihx-kpi-value">{{ number_format($appointments['pending']) }}</div><div class="ihx-kpi-note">Scheduled or in clinic</div></a>
                        <a class="ihx-kpi is-warning" href="{{ url('/appointments?status=cancelled') }}"><div class="ihx-kpi-label">Cancelled</div><div class="ihx-kpi-value">{{ number_format($appointments['cancelled']) }}</div></a>
                        <a class="ihx-kpi is-danger" href="{{ url('/appointments?status=no+show') }}"><div class="ihx-kpi-label">No-shows</div><div class="ihx-kpi-value">{{ number_format($appointments['no_show']) }}</div><div class="ihx-kpi-note">{{ $appointments['no_show_rate'] }}% of attended slots</div></a>
                    </div>

                    <div class="ihx-section-title"><i class="glyphicon glyphicon-bed"></i> Beds, pharmacy and money</div>
                    <div class="ihx-kpis">
                        <a class="ihx-kpi {{ $beds['occupancy'] >= 90 ? 'is-danger' : 'is-ok' }}" href="{{ url('/beds') }}"><div class="ihx-kpi-label">Bed occupancy</div><div class="ihx-kpi-value">{{ $beds['occupancy'] }}%</div><div class="ihx-kpi-note">{{ $beds['occupied'] }} occupied, {{ $beds['available'] }} free of {{ $beds['total'] }}</div></a>
                        <a class="ihx-kpi" href="{{ url('/admissions') }}"><div class="ihx-kpi-label">Current admissions</div><div class="ihx-kpi-value">{{ $beds['occupied'] }}</div><div class="ihx-kpi-note">{{ $beds['admitted_in_range'] }} admitted, {{ $beds['discharged_in_range'] }} discharged in period</div></a>
                        <a class="ihx-kpi {{ $pharmacy['expired'] > 0 ? 'is-danger' : '' }}" href="{{ url('/pharmacy/alerts?type=expired') }}"><div class="ihx-kpi-label">Expired medicine alerts</div><div class="ihx-kpi-value">{{ $pharmacy['expired'] }}</div><div class="ihx-kpi-note">{{ $pharmacy['expiring'] }} batches expiring soon</div></a>
                        <a class="ihx-kpi {{ $pharmacy['low_stock'] > 0 ? 'is-warning' : '' }}" href="{{ url('/pharmacy/alerts?type=low_stock') }}"><div class="ihx-kpi-label">Low-stock alerts</div><div class="ihx-kpi-value">{{ $pharmacy['low_stock'] }}</div></a>
                        <a class="ihx-kpi is-ok" href="{{ url('/analytics/revenue?' . http_build_query($q)) }}"><div class="ihx-kpi-label">Revenue collected</div><div class="ihx-kpi-value">{{ number_format($revenue['collected'], 2) }}</div><div class="ihx-kpi-note">Invoiced {{ number_format($revenue['invoiced'], 2) }}</div></a>
                        <a class="ihx-kpi is-warning" href="{{ url('/reports/debtors') }}"><div class="ihx-kpi-label">Outstanding payments</div><div class="ihx-kpi-value">{{ number_format($revenue['outstanding']['amount'], 2) }}</div><div class="ihx-kpi-note">{{ $revenue['outstanding']['invoices'] }} unpaid invoice(s)</div></a>
                        <a class="ihx-kpi is-info" href="{{ url('/deposits?state=available') }}"><div class="ihx-kpi-label">Deposit balances held</div><div class="ihx-kpi-value">{{ number_format($deposits['held'], 2) }}</div><div class="ihx-kpi-note">{{ $deposits['patients'] }} patient(s); {{ number_format($deposits['received'], 2) }} received in period</div></a>
                        <a class="ihx-kpi {{ $feedback['attention'] > 0 ? 'is-danger' : 'is-ok' }}" href="{{ url('/feedback?' . http_build_query($range->query())) }}"><div class="ihx-kpi-label">Patient satisfaction</div><div class="ihx-kpi-value">{{ $feedback['overall'] !== null ? number_format($feedback['overall'], 2) . ' / 5' : '-' }}</div><div class="ihx-kpi-note">{{ $feedback['count'] }} response(s), {{ $feedback['attention'] }} need attention</div></a>
                    </div>

                    <div class="ihx-grid-2">
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-calendar"></i> Appointments per day</div>
                            <div class="ihx-chart"><canvas id="apptChart" aria-label="Appointments per day"></canvas></div>
                        </div>
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-usd"></i> Revenue collected per day</div>
                            <div class="ihx-chart"><canvas id="revChart" aria-label="Revenue per day"></canvas></div>
                        </div>
                    </div>

                    <div class="ihx-grid-3">
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-adjust"></i> Appointment status</div>
                            @if ($appointments['total'] === 0)<div class="ihx-empty">No appointments in this period.</div>@else
                            <div class="ihx-chart small"><canvas id="statusChart"></canvas></div>@endif
                        </div>
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-star"></i> Satisfaction trend</div>
                            @if ($feedback['count'] === 0)<div class="ihx-empty">No feedback in this period.</div>@else
                            <div class="ihx-chart small"><canvas id="satChart"></canvas></div>@endif
                        </div>
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-credit-card"></i> Collected by payment mode</div>
                            @if (empty($revenue['by_mode']))<div class="ihx-empty">No payments in this period.</div>@else
                            <div class="ihx-chart small"><canvas id="modeChart"></canvas></div>@endif
                        </div>
                    </div>

                    <div class="ihx-grid-2">
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-home"></i> Department activity <a href="{{ url('/analytics/departments?' . http_build_query($q)) }}" style="margin-left:auto;font-size:13px;font-weight:500">Full report</a></div>
                            @if ($departments->isEmpty())<div class="ihx-empty">No appointments in this period.</div>@else
                            <div class="table-responsive"><table class="table table-bordered table-striped" style="margin:0">
                                <thead><tr><th>Department</th><th>Total</th><th>Completed</th><th>Cancelled</th><th>No-show</th></tr></thead>
                                <tbody>@foreach ($departments as $d)<tr><td>{{ $d->department }}</td><td>{{ $d->total }}</td><td>{{ $d->completed }}</td><td>{{ $d->cancelled }}</td><td>{{ $d->no_show }}</td></tr>@endforeach</tbody>
                            </table></div>@endif
                        </div>
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-user"></i> Doctor workload and utilisation <a href="{{ url('/analytics/doctors?' . http_build_query($q)) }}" style="margin-left:auto;font-size:13px;font-weight:500">Full report</a></div>
                            @if ($doctors->isEmpty())<div class="ihx-empty">No doctors registered.</div>@else
                            <div class="table-responsive"><table class="table table-bordered table-striped" style="margin:0">
                                <thead><tr><th>Doctor</th><th>Appts</th><th>Done</th><th>Utilisation</th></tr></thead>
                                <tbody>@foreach ($doctors as $d)
                                    <tr><td>{{ $d->name }}<br><small class="text-muted">{{ $d->department }}</small></td><td>{{ $d->appointments }}</td><td>{{ $d->completed }}</td>
                                        <td style="min-width:140px">@if ($d->utilisation === null)<span class="text-muted">No schedule</span>@else
                                            <div class="ihx-bar {{ $d->utilisation >= 90 ? 'bad' : ($d->utilisation >= 70 ? 'warn' : '') }}"><span style="width:{{ min(100, $d->utilisation) }}%"></span></div><small>{{ $d->utilisation }}%</small>@endif</td></tr>
                                @endforeach</tbody>
                            </table></div>@endif
                        </div>
                    </div>

                    @if (! empty($alerts))
                        <div class="ihx-section-title"><i class="glyphicon glyphicon-bell"></i> Top operational alerts @if ($may('alert_centre_view'))<a href="{{ url('/alerts') }}" style="margin-left:auto;font-size:13px;font-weight:500">Alert centre</a>@endif</div>
                        @foreach ($alerts as $a)
                            <div class="ihx-alert-row {{ $a['level'] }}">
                                <div class="ihx-alert-count">{{ $a['count'] }}</div>
                                <div style="flex:1"><div class="ihx-alert-area">{{ $a['area'] }}</div><h5>{{ $a['title'] }}</h5><p>{{ $a['detail'] }}</p></div>
                                <a class="btn btn-default btn-sm" href="{{ $a['link'] }}">Open</a>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>
        </div>
    </div>
@stop
@section('script')
@include('app.partials._chart_js')
<script>
    ihChart('apptChart', 'bar', {!! json_encode($series['labels']) !!}, [{ label: 'Appointments', data: {!! json_encode($series['appointments']) !!} }]);
    ihChart('revChart', 'line', {!! json_encode($series['labels']) !!}, [{ label: 'Collected', data: {!! json_encode($series['revenue']) !!} }]);
    ihChart('statusChart', 'doughnut', ['Completed', 'Pending', 'Cancelled', 'No-show'], [{ label: 'Appointments', data: [{{ $appointments['completed'] }}, {{ $appointments['pending'] }}, {{ $appointments['cancelled'] }}, {{ $appointments['no_show'] }}], colours: ['#0f766e', '#2563eb', '#d97706', '#dc2626'] }]);
    ihChart('satChart', 'line', {!! json_encode($series['labels']) !!}, [{ label: 'Average rating', data: {!! json_encode($series['satisfaction']) !!} }], { scales: { yAxes: [{ ticks: { beginAtZero: true, max: 5 } }] } });
    ihChart('modeChart', 'doughnut', {!! json_encode(array_keys($revenue['by_mode'])) !!}, [{ label: 'Collected', data: {!! json_encode(array_values($revenue['by_mode'])) !!} }]);
</script>
@stop
