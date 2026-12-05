@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')
    <div class="row">
        <div class="box col-md-12">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-stats"></i> Deposit report</h2>
                    <div class="box-icon">
                        <a href="{{ url('/deposits/report?' . http_build_query(array_merge($range->query(), ['method' => $method, 'format' => 'csv']))) }}" class="btn btn-default btn-sm"><i class="glyphicon glyphicon-download-alt"></i> CSV</a>
                        <a href="{{ url('/deposits') }}" class="btn btn-default btn-sm">All deposits</a>
                    </div>
                </div>
                <div class="box-content">
                    @include('app.partials._range_filter', ['action' => url('/deposits/report'), 'extras' => array_filter(['method' => $method])])
                    <form method="get" action="{{ url('/deposits/report') }}" class="form-inline" style="margin:-8px 0 16px">
                        @foreach ($range->query() as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                        <label>Payment mode</label>
                        <select name="method" class="form-control" onchange="this.form.submit()"><option value="">Any</option>@foreach ($methods as $m)<option value="{{ $m }}" {{ $method === $m ? 'selected' : '' }}>{{ $m }}</option>@endforeach</select>
                    </form>

                    <div class="ihx-kpis">
                        <div class="ihx-kpi is-ok"><div class="ihx-kpi-label">Deposits received</div><div class="ihx-kpi-value">{{ number_format($byType['deposit']['total'] ?? 0, 2) }}</div><div class="ihx-kpi-note">{{ $byType['deposit']['n'] ?? 0 }} receipt(s)</div></div>
                        <div class="ihx-kpi is-info"><div class="ihx-kpi-label">Applied to invoices</div><div class="ihx-kpi-value">{{ number_format($byType['application']['total'] ?? 0, 2) }}</div><div class="ihx-kpi-note">{{ $byType['application']['n'] ?? 0 }} application(s)</div></div>
                        <div class="ihx-kpi is-warning"><div class="ihx-kpi-label">Refunded</div><div class="ihx-kpi-value">{{ number_format($byType['refund']['total'] ?? 0, 2) }}</div><div class="ihx-kpi-note">{{ $byType['refund']['n'] ?? 0 }} refund(s)</div></div>
                        <div class="ihx-kpi"><div class="ihx-kpi-label">Held for all patients now</div><div class="ihx-kpi-value">{{ number_format($held, 2) }}</div></div>
                        @foreach ($byMethod as $m => $total)
                            <div class="ihx-kpi"><div class="ihx-kpi-label">Received by {{ $m }}</div><div class="ihx-kpi-value">{{ number_format($total, 2) }}</div></div>
                        @endforeach
                    </div>

                    @if ($transactions->isEmpty())
                        <div class="ihx-empty">No deposit activity in this period.</div>
                    @else
                        <div class="table-responsive">
                        <table class="table table-striped table-bordered">
                            <thead><tr><th>Date</th><th>Reference</th><th>Patient</th><th>Entry</th><th class="text-right">Amount</th><th>Mode</th><th>Invoice</th><th>Staff</th><th>Note</th></tr></thead>
                            <tbody>
                            @foreach ($transactions as $t)
                                <tr>
                                    <td style="white-space:nowrap">{{ $t->created_at->format('Y-m-d H:i') }}</td>
                                    <td><a href="{{ url('/deposits/' . $t->patient_deposit_id) }}"><small>{{ $t->reference }}</small></a></td>
                                    <td><a href="{{ url('/patients/' . $t->patient_id . '/deposits') }}">{{ optional($patients->get($t->patient_id))->name }}</a></td>
                                    <td>{{ \App\Models\PatientDepositTransaction::TYPES[$t->type] ?? $t->type }}</td>
                                    <td class="text-right">{{ number_format((float) $t->amount, 2) }}</td>
                                    <td>{{ $t->method }}</td>
                                    <td>@if ($t->payment_id)<a href="{{ url('/invoices/' . $t->payment_id) }}">#{{ $t->payment_id }}</a>@endif</td>
                                    <td>{{ trim(optional($t->user)->firstname . ' ' . optional($t->user)->lastname) ?: '-' }}</td>
                                    <td><small>{{ $t->reason }}</small></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@stop
