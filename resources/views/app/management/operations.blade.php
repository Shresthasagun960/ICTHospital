@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')
    @php($q = $range->query(array_filter(['branch' => $branchId])))

    <div class="row">
        <div class="box col-md-12">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-tasks"></i> Operational overview</h2>
                    <div class="box-icon"><a href="{{ url('/management?' . http_build_query($q)) }}" class="btn btn-default btn-sm">Dashboard</a></div>
                </div>
                <div class="box-content">
                    @include('app.partials._range_filter', ['action' => url('/management/operations')])

                    <div class="ihx-grid-2">
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-calendar"></i> Appointment activity</div>
                            <dl class="ihx-dl">
                                <dt>Total</dt><dd><a href="{{ url('/analytics/appointments?' . http_build_query($q)) }}">{{ $appointments['total'] }}</a></dd>
                                @foreach ($appointments['by_status'] as $status => $n)
                                    <dt>{{ ucfirst($status) }}</dt><dd><a href="{{ url('/appointments?status=' . urlencode($status)) }}">{{ $n }}</a></dd>
                                @endforeach
                                <dt>Booked online</dt><dd><a href="{{ url('/appointments?source=portal') }}">{{ $appointments['online'] }}</a></dd>
                                <dt>No-show rate</dt><dd>{{ $appointments['no_show_rate'] }}%</dd>
                            </dl>
                        </div>
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-usd"></i> Payment and deposit activity</div>
                            <dl class="ihx-dl">
                                <dt>Collected</dt><dd><a href="{{ url('/analytics/revenue?' . http_build_query($q)) }}">{{ number_format($revenue['collected'], 2) }}</a></dd>
                                <dt>Invoiced</dt><dd>{{ number_format($revenue['invoiced'], 2) }}</dd>
                                <dt>Settled from deposits</dt><dd>{{ number_format($revenue['from_deposits'], 2) }}</dd>
                                <dt>Written off</dt><dd>{{ number_format($revenue['write_offs'], 2) }}</dd>
                                <dt>Outstanding now</dt><dd><a href="{{ url('/reports/debtors') }}">{{ number_format($revenue['outstanding']['amount'], 2) }}</a> ({{ $revenue['outstanding']['invoices'] }} invoices)</dd>
                                <dt>Deposits received</dt><dd><a href="{{ url('/deposits/report?' . http_build_query($range->query())) }}">{{ number_format($deposits['received'], 2) }}</a> ({{ $deposits['received_count'] }})</dd>
                                <dt>Deposits applied</dt><dd>{{ number_format($deposits['applied'], 2) }}</dd>
                                <dt>Deposits refunded</dt><dd>{{ number_format($deposits['refunded'], 2) }}</dd>
                                <dt>Balance held</dt><dd><a href="{{ url('/deposits?state=available') }}">{{ number_format($deposits['held'], 2) }}</a></dd>
                            </dl>
                        </div>
                    </div>

                    <div class="ihx-panel">
                        <div class="ihx-section-title"><i class="glyphicon glyphicon-user"></i> Doctor availability and workload</div>
                        <div class="table-responsive">
                        <table class="table table-bordered table-striped" style="margin:0">
                            <thead><tr><th>Doctor</th><th>Department</th><th>Appointments</th><th>Completed</th><th>No-show</th><th>Booked hours</th><th>Clinic hours</th><th>Utilisation</th><th>Free slots today</th><th></th></tr></thead>
                            <tbody>
                            @forelse ($doctors as $d)
                                <tr>
                                    <td>{{ $d->name }}</td><td>{{ $d->department }}</td><td>{{ $d->appointments }}</td><td>{{ $d->completed }}</td><td>{{ $d->no_show }}</td>
                                    <td>{{ round($d->booked_minutes / 60, 1) }}</td><td>{{ $d->capacity_minutes ? round($d->capacity_minutes / 60, 1) : '-' }}</td>
                                    <td style="min-width:130px">@if ($d->utilisation === null)<span class="text-muted">No schedule</span>@else<div class="ihx-bar {{ $d->utilisation >= 90 ? 'bad' : ($d->utilisation >= 70 ? 'warn' : '') }}"><span style="width:{{ min(100, $d->utilisation) }}%"></span></div><small>{{ $d->utilisation }}%</small>@endif</td>
                                    <td>{{ $d->today_free_slots ?? '-' }}</td>
                                    <td style="white-space:nowrap"><a class="btn btn-default btn-sm" href="{{ url('/appointments?doctor=' . $d->id) }}">Today</a> <a class="btn btn-default btn-sm" href="{{ url('/doctors/' . $d->id . '/slots') }}">Slots</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="10" class="text-muted">No doctors registered.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                        </div>
                    </div>

                    <div class="ihx-grid-2">
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-home"></i> Department activity</div>
                            @if ($departments->isEmpty())<div class="ihx-empty">No appointments in this period.</div>@else
                            <table class="table table-bordered table-striped" style="margin:0"><thead><tr><th>Department</th><th>Doctors</th><th>Total</th><th>Completed</th><th>Cancelled</th><th>No-show</th></tr></thead><tbody>
                                @foreach ($departments as $d)<tr><td>{{ $d->department }}</td><td>{{ $d->doctors }}</td><td>{{ $d->total }}</td><td>{{ $d->completed }}</td><td>{{ $d->cancelled }}</td><td>{{ $d->no_show }}</td></tr>@endforeach
                            </tbody></table>@endif
                        </div>
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-bed"></i> Bed and ward occupancy <a href="{{ url('/beds') }}" style="margin-left:auto;font-size:13px;font-weight:500">Ward board</a></div>
                            <p class="text-muted" style="font-size:13px">{{ $beds['occupied'] }} of {{ $beds['total'] }} beds occupied ({{ $beds['occupancy'] }}%). {{ $beds['admitted_in_range'] }} admissions and {{ $beds['discharged_in_range'] }} discharges in period.</p>
                            @if ($wards->isEmpty())<div class="ihx-empty">No beds set up.</div>@else
                            <table class="table table-bordered table-striped" style="margin:0"><thead><tr><th>Ward</th><th>Beds</th><th>Occupied</th><th>Free</th><th>Occupancy</th></tr></thead><tbody>
                                @foreach ($wards as $w)<tr><td>{{ $w->ward }}</td><td>{{ $w->total }}</td><td>{{ $w->occupied }}</td><td>{{ $w->available }}</td>
                                    <td style="min-width:120px"><div class="ihx-bar {{ $w->occupancy >= 90 ? 'bad' : ($w->occupancy >= 70 ? 'warn' : '') }}"><span style="width:{{ min(100, $w->occupancy) }}%"></span></div><small>{{ $w->occupancy }}%</small></td></tr>@endforeach
                            </tbody></table>@endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop
