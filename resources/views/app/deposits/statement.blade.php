@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')

    <div class="ihx-kpis">
        <div class="ihx-kpi is-ok"><div class="ihx-kpi-label">Total deposited</div><div class="ihx-kpi-value">{{ number_format($totals['deposited'], 2) }}</div><div class="ihx-kpi-note">{{ $deposits->count() }} deposit(s)</div></div>
        <div class="ihx-kpi is-info"><div class="ihx-kpi-label">Applied to invoices</div><div class="ihx-kpi-value">{{ number_format($totals['applied'], 2) }}</div></div>
        <div class="ihx-kpi is-warning"><div class="ihx-kpi-label">Refunded</div><div class="ihx-kpi-value">{{ number_format($totals['refunded'], 2) }}</div></div>
        <div class="ihx-kpi"><div class="ihx-kpi-label">Available balance</div><div class="ihx-kpi-value">{{ number_format($totals['balance'], 2) }}</div></div>
    </div>

    <div class="row">
        <div class="box col-md-12">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-list-alt"></i> Deposit statement: {{ $patient->name }} <small>{{ $patient->patient_id }}</small></h2>
                    <div class="box-icon">
                        <a href="{{ url('/patients/' . $patient->id) }}" class="btn btn-default btn-sm">Patient record</a>
                        <a href="{{ url('/patients/' . $patient->id . '/deposits?format=csv') }}" class="btn btn-default btn-sm"><i class="glyphicon glyphicon-download-alt"></i> CSV</a>
                        <button type="button" class="btn btn-default btn-sm" onclick="window.print()"><i class="glyphicon glyphicon-print"></i> Print</button>
                        <a href="{{ url('/deposits/create?patient=' . $patient->id) }}" class="btn btn-primary btn-sm"><i class="glyphicon glyphicon-plus"></i> New deposit</a>
                    </div>
                </div>
                <div class="box-content">
                    @if ($openInvoices->isNotEmpty())
                        <h4 class="ihx-section-title"><i class="glyphicon glyphicon-file"></i> Unpaid invoices</h4>
                        <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead><tr><th>Invoice</th><th>Date</th><th class="text-right">Total</th><th class="text-right">Paid</th><th class="text-right">Balance</th><th>Apply deposit</th></tr></thead>
                            <tbody>
                            @foreach ($openInvoices as $inv)
                                @php($owed = round((float) $inv->gross_total - (float) $inv->paid_so_far, 2))
                                <tr>
                                    <td><a href="{{ url('/invoices/' . $inv->id) }}">#{{ $inv->id }}</a></td>
                                    <td>{{ $inv->date }}</td>
                                    <td class="text-right">{{ number_format((float) $inv->gross_total, 2) }}</td>
                                    <td class="text-right">{{ number_format((float) $inv->paid_so_far, 2) }}</td>
                                    <td class="text-right"><strong>{{ number_format($owed, 2) }}</strong></td>
                                    <td>
                                        @if ($canApply && $totals['balance'] > 0 && \App\Support\Permissions::allows('payment_add'))
                                            <form method="post" action="{{ url('/invoices/' . $inv->id . '/apply-deposit') }}" class="ihx-inline-form" onsubmit="this.querySelector('button').disabled=true;">
                                                {{ csrf_field() }}
                                                <input type="number" step="0.01" min="0.01" max="{{ min($owed, $totals['balance']) }}" name="amount" class="form-control input-sm" style="width:120px" value="{{ number_format(min($owed, $totals['balance']), 2, '.', '') }}">
                                                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                                            </form>
                                        @else
                                            <span class="text-muted">{{ $totals['balance'] > 0 ? 'Not permitted' : 'No balance' }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                        </div>
                    @endif

                    <h4 class="ihx-section-title"><i class="glyphicon glyphicon-piggy-bank"></i> Deposits</h4>
                    @if ($deposits->isEmpty())
                        <div class="ihx-empty">No deposits for this patient yet.</div>
                    @else
                        <table class="table table-bordered table-striped">
                            <thead><tr><th>Reference</th><th>Received</th><th>Mode</th><th class="text-right">Amount</th><th class="text-right">Used</th><th class="text-right">Refunded</th><th class="text-right">Remaining</th></tr></thead>
                            <tbody>
                            @foreach ($deposits as $d)
                                <tr><td><a href="{{ url('/deposits/' . $d->id) }}">{{ $d->reference }}</a></td><td>{{ optional($d->received_at)->format('Y-m-d') }}</td><td>{{ $d->method }}</td>
                                    <td class="text-right">{{ number_format((float) $d->amount, 2) }}</td><td class="text-right">{{ number_format((float) $d->applied_amount, 2) }}</td>
                                    <td class="text-right">{{ number_format((float) $d->refunded_amount, 2) }}</td><td class="text-right"><strong>{{ number_format($d->remaining(), 2) }}</strong></td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endif

                    <h4 class="ihx-section-title"><i class="glyphicon glyphicon-transfer"></i> Transaction history</h4>
                    @if ($transactions->isEmpty())
                        <div class="ihx-empty">No transactions yet.</div>
                    @else
                        <div class="table-responsive">
                        <table class="table table-bordered table-striped">
                            <thead><tr><th>Date</th><th>Reference</th><th>Deposit</th><th>Entry</th><th class="text-right">In</th><th class="text-right">Out</th><th class="text-right">Balance</th><th>Invoice</th><th>Note</th><th>By</th></tr></thead>
                            <tbody>
                            @foreach ($transactions as $t)
                                <tr>
                                    <td style="white-space:nowrap">{{ $t->created_at->format('Y-m-d H:i') }}</td>
                                    <td><small>{{ $t->reference }}</small></td>
                                    <td><small>{{ optional($t->deposit)->reference }}</small></td>
                                    <td>{{ \App\Models\PatientDepositTransaction::TYPES[$t->type] ?? $t->type }}</td>
                                    <td class="text-right">{{ $t->type === 'deposit' ? number_format((float) $t->amount, 2) : '' }}</td>
                                    <td class="text-right">{{ $t->type !== 'deposit' ? number_format((float) $t->amount, 2) : '' }}</td>
                                    <td class="text-right">{{ number_format((float) $t->balance_after, 2) }}</td>
                                    <td>@if ($t->payment_id)<a href="{{ url('/invoices/' . $t->payment_id) }}">#{{ $t->payment_id }}</a>@endif</td>
                                    <td><small>{{ $t->reason }}</small></td>
                                    <td>{{ trim(optional($t->user)->firstname . ' ' . optional($t->user)->lastname) ?: '-' }}</td>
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
