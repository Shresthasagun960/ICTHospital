@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')

    <div class="ihx-kpis">
        <div class="ihx-kpi is-ok"><div class="ihx-kpi-label">Deposit amount</div><div class="ihx-kpi-value">{{ number_format((float) $deposit->amount, 2) }}</div></div>
        <div class="ihx-kpi is-info"><div class="ihx-kpi-label">Applied</div><div class="ihx-kpi-value">{{ number_format((float) $deposit->applied_amount, 2) }}</div></div>
        <div class="ihx-kpi is-warning"><div class="ihx-kpi-label">Refunded</div><div class="ihx-kpi-value">{{ number_format((float) $deposit->refunded_amount, 2) }}</div></div>
        <div class="ihx-kpi"><div class="ihx-kpi-label">Remaining on this deposit</div><div class="ihx-kpi-value">{{ number_format($deposit->remaining(), 2) }}</div><div class="ihx-kpi-note">Patient balance overall {{ number_format($patientBalance, 2) }}</div></div>
    </div>

    <div class="row">
        <div class="box col-md-7">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-piggy-bank"></i> Deposit {{ $deposit->reference }}</h2>
                    <div class="box-icon">
                        <a href="{{ url('/deposits/' . $deposit->id . '/receipt') }}" class="btn btn-primary btn-sm"><i class="glyphicon glyphicon-print"></i> Receipt</a>
                        <a href="{{ url('/patients/' . $deposit->patient_id . '/deposits') }}" class="btn btn-default btn-sm">Patient statement</a>
                    </div>
                </div>
                <div class="box-content">
                    <dl class="ihx-dl">
                        <dt>Patient</dt><dd><a href="{{ url('/patients/' . $deposit->patient_id) }}">{{ optional($deposit->patientRecord)->name }}</a> ({{ optional($deposit->patientRecord)->patient_id }})</dd>
                        <dt>Received</dt><dd>{{ optional($deposit->received_at)->format('l j F Y, H:i') }}</dd>
                        <dt>Payment mode</dt><dd>{{ $deposit->method }}</dd>
                        @if ($deposit->transaction_reference)<dt>Transaction ref.</dt><dd>{{ $deposit->transaction_reference }}</dd>@endif
                        <dt>Received by</dt><dd>{{ trim(optional($deposit->receiver)->firstname . ' ' . optional($deposit->receiver)->lastname) ?: '-' }}</dd>
                        @if ($deposit->notes)<dt>Notes</dt><dd>{{ $deposit->notes }}</dd>@endif
                        <dt>State</dt><dd>{{ ucfirst($deposit->state()) }}</dd>
                    </dl>

                    <h4 class="ihx-section-title" style="margin-top:20px">Ledger entries</h4>
                    <table class="table table-bordered table-striped">
                        <thead><tr><th>When</th><th>Reference</th><th>Entry</th><th class="text-right">Amount</th><th>Invoice</th><th>Note</th><th>By</th></tr></thead>
                        <tbody>
                        @foreach ($deposit->transactions->sortBy('id') as $t)
                            <tr>
                                <td style="white-space:nowrap">{{ $t->created_at->format('Y-m-d H:i') }}</td>
                                <td><small>{{ $t->reference }}</small></td>
                                <td>{{ \App\Models\PatientDepositTransaction::TYPES[$t->type] ?? $t->type }}</td>
                                <td class="text-right">{{ $t->type === 'deposit' ? '' : '-' }}{{ number_format((float) $t->amount, 2) }}</td>
                                <td>@if ($t->payment_id)<a href="{{ url('/invoices/' . $t->payment_id) }}">#{{ $t->payment_id }}</a>@else - @endif</td>
                                <td><small>{{ $t->reason }}</small></td>
                                <td>{{ trim(optional($t->user)->firstname . ' ' . optional($t->user)->lastname) ?: '-' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="box col-md-5">
            <div class="box-inner">
                <div class="box-header well"><h2><i class="glyphicon glyphicon-share-alt"></i> Refund</h2></div>
                <div class="box-content">
                    @if (! $canRefund)
                        <p class="text-muted">Refunds need the <em>Deposit Refund</em> permission.</p>
                    @elseif ($deposit->remaining() <= 0)
                        <p class="text-muted">Nothing left on this deposit to refund.</p>
                    @else
                        <form method="post" action="{{ url('/deposits/' . $deposit->id . '/refund') }}" onsubmit="return confirm('Record this refund? It cannot be undone.');">
                            {{ csrf_field() }}
                            <div class="form-group"><label>Amount (up to {{ number_format($deposit->remaining(), 2) }})</label><input type="number" step="0.01" min="0.01" max="{{ $deposit->remaining() }}" name="amount" class="form-control" required value="{{ old('amount', $deposit->remaining()) }}"></div>
                            <div class="form-group"><label>Refunded by</label><select name="method" class="form-control">@foreach ($methods as $m)<option value="{{ $m }}" {{ old('method', $deposit->method) === $m ? 'selected' : '' }}>{{ $m }}</option>@endforeach</select></div>
                            <div class="form-group"><label>Reason</label><textarea name="reason" class="form-control" rows="3" required minlength="5" maxlength="500">{{ old('reason') }}</textarea></div>
                            <div class="checkbox"><label><input type="checkbox" name="confirm" value="1" required> I confirm this refund has been authorised and the money returned to the patient.</label></div>
                            <button type="submit" class="btn btn-danger">Record refund</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
@stop
