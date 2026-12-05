@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')

    @php($held = round((float) $totals->deposited - (float) $totals->applied - (float) $totals->refunded, 2))
    <div class="ihx-kpis">
        <div class="ihx-kpi is-ok"><div class="ihx-kpi-label">Deposited</div><div class="ihx-kpi-value">{{ number_format((float) $totals->deposited, 2) }}</div><div class="ihx-kpi-note">Matching the filters</div></div>
        <div class="ihx-kpi is-info"><div class="ihx-kpi-label">Applied to invoices</div><div class="ihx-kpi-value">{{ number_format((float) $totals->applied, 2) }}</div></div>
        <div class="ihx-kpi is-warning"><div class="ihx-kpi-label">Refunded</div><div class="ihx-kpi-value">{{ number_format((float) $totals->refunded, 2) }}</div></div>
        <div class="ihx-kpi"><div class="ihx-kpi-label">Balance held</div><div class="ihx-kpi-value">{{ number_format($held, 2) }}</div></div>
    </div>

    <div class="row">
        <div class="box col-md-12">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-piggy-bank"></i> Patient deposits</h2>
                    <div class="box-icon">
                        <a href="{{ url('/deposits/report') }}" class="btn btn-default btn-sm"><i class="glyphicon glyphicon-stats"></i> Deposit report</a>
                        <a href="{{ url('/deposits/create') }}" class="btn btn-primary btn-sm"><i class="glyphicon glyphicon-plus"></i> Record deposit</a>
                    </div>
                </div>
                <div class="box-content">
                    <form method="get" action="{{ url('/deposits') }}" class="ihx-filter">
                        <div class="form-group" style="min-width:220px"><label>Patient or reference</label><input type="search" name="q" class="form-control" value="{{ $filters['q'] }}" placeholder="Name, MR number, phone, DEP-..."></div>
                        <div class="form-group"><label>Payment mode</label><select name="method" class="form-control"><option value="">Any</option>@foreach ($methods as $m)<option value="{{ $m }}" {{ $filters['method'] === $m ? 'selected' : '' }}>{{ $m }}</option>@endforeach</select></div>
                        <div class="form-group"><label>Received from</label><input type="date" name="from" class="form-control" value="{{ $filters['from'] }}"></div>
                        <div class="form-group"><label>to</label><input type="date" name="to" class="form-control" value="{{ $filters['to'] }}"></div>
                        <div class="form-group"><label>Balance</label><select name="state" class="form-control"><option value="">Any</option><option value="available" {{ $filters['state'] === 'available' ? 'selected' : '' }}>Has balance left</option><option value="used" {{ $filters['state'] === 'used' ? 'selected' : '' }}>Fully used or refunded</option></select></div>
                        @if ($filters['with'] === 'outstanding')<input type="hidden" name="with" value="outstanding">@endif
                        <div class="form-group" style="min-width:auto"><button class="btn btn-primary" type="submit">Filter</button></div>
                        @if (array_filter($filters))<div class="form-group" style="min-width:auto"><a href="{{ url('/deposits') }}" class="btn btn-default">Clear</a></div>@endif
                    </form>
                    @if ($filters['with'] === 'outstanding')
                        <div class="alert alert-info">Showing deposits with a balance for patients who also have unpaid invoices. Open the patient statement to apply the deposit.</div>
                    @endif

                    @if ($deposits->isEmpty())
                        <div class="ihx-empty"><i class="glyphicon glyphicon-piggy-bank"></i>No deposits match. <a href="{{ url('/deposits/create') }}">Record the first deposit</a>.</div>
                    @else
                        <div class="table-responsive">
                        <table class="table table-striped table-bordered">
                            <thead><tr><th>Reference</th><th>Received</th><th>Patient</th><th>Mode</th><th class="text-right">Amount</th><th class="text-right">Used</th><th class="text-right">Refunded</th><th class="text-right">Remaining</th><th>State</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($deposits as $d)
                                <tr>
                                    <td><a href="{{ url('/deposits/' . $d->id) }}">{{ $d->reference }}</a></td>
                                    <td style="white-space:nowrap">{{ optional($d->received_at)->format('Y-m-d H:i') }}</td>
                                    <td>@if ($d->patientRecord)<a href="{{ url('/patients/' . $d->patient_id . '/deposits') }}">{{ $d->patientRecord->name }}</a><br><small class="text-muted">{{ $d->patientRecord->patient_id }}</small>@else - @endif</td>
                                    <td>{{ $d->method }}</td>
                                    <td class="text-right">{{ number_format((float) $d->amount, 2) }}</td>
                                    <td class="text-right">{{ number_format((float) $d->applied_amount, 2) }}</td>
                                    <td class="text-right">{{ number_format((float) $d->refunded_amount, 2) }}</td>
                                    <td class="text-right"><strong>{{ number_format($d->remaining(), 2) }}</strong></td>
                                    <td><span class="ihx-pill {{ ['available' => 'green', 'partly used' => 'teal', 'used' => 'grey', 'refunded' => 'amber'][$d->state()] }}">{{ ucfirst($d->state()) }}</span></td>
                                    <td style="white-space:nowrap"><a class="btn btn-default btn-sm" href="{{ url('/deposits/' . $d->id . '/receipt') }}" title="Receipt"><i class="glyphicon glyphicon-print"></i></a></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                        </div>
                        {{ $deposits->links() }}
                    @endif
                </div>
            </div>
        </div>
    </div>
@stop
