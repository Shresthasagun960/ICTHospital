@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    <div class="ihx-noprint" style="margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap">
        <a href="{{ url('/deposits/' . $deposit->id) }}" class="btn btn-default"><i class="glyphicon glyphicon-arrow-left"></i> Back to deposit</a>
        <button type="button" class="btn btn-primary" onclick="window.print()"><i class="glyphicon glyphicon-print"></i> Print receipt</button>
    </div>
    <div class="ihx-receipt">
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;border-bottom:2px solid #0f766e;padding-bottom:12px;margin-bottom:16px">
            <div>
                <h3 style="margin:0;color:#0B2B4A">{{ optional($hospital)->name ?: 'ICTHospital' }}</h3>
                <div class="text-muted" style="font-size:13px">{{ optional($hospital)->address }} {{ optional($hospital)->phoneNo }}</div>
            </div>
            <div style="text-align:right">
                <div style="font-size:18px;font-weight:700;color:#0f766e">DEPOSIT RECEIPT</div>
                <div style="font-family:Consolas,monospace">{{ $deposit->reference }}</div>
            </div>
        </div>
        <dl class="ihx-dl">
            <dt>Date received</dt><dd>{{ optional($deposit->received_at)->format('j F Y, H:i') }}</dd>
            <dt>Patient</dt><dd>{{ optional($deposit->patientRecord)->name }}</dd>
            <dt>Hospital number</dt><dd>{{ optional($deposit->patientRecord)->patient_id }}</dd>
            <dt>Payment mode</dt><dd>{{ $deposit->method }}{{ $deposit->transaction_reference ? ' (' . $deposit->transaction_reference . ')' : '' }}</dd>
            @if ($deposit->notes)<dt>For</dt><dd>{{ $deposit->notes }}</dd>@endif
            <dt>Received by</dt><dd>{{ trim(optional($deposit->receiver)->firstname . ' ' . optional($deposit->receiver)->lastname) ?: '-' }}</dd>
        </dl>
        <div style="margin:20px 0;padding:14px;background:#f0fdfa;border-radius:10px;display:flex;justify-content:space-between;align-items:center">
            <span style="font-weight:600">Amount deposited</span>
            <span style="font-size:24px;font-weight:700;color:#0B2B4A">{{ number_format((float) $deposit->amount, 2) }}</span>
        </div>
        <p class="text-muted" style="font-size:13px">Patient deposit balance after this receipt (all deposits, net of use and refunds): <strong>{{ number_format($patientBalance, 2) }}</strong>.
            The deposit will be set against hospital invoices on request; any unused amount can be refunded on presentation of this receipt.</p>
        <div style="display:flex;justify-content:space-between;margin-top:40px;font-size:13px;color:#64748b">
            <span>Cashier signature ______________________</span>
            <span>Printed {{ now()->format('j M Y H:i') }}</span>
        </div>
    </div>
@stop
