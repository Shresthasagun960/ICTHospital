@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')
    <div class="row">
        <div class="box col-md-7">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-plus"></i> Record a patient deposit</h2>
                    <div class="box-icon"><a href="{{ url('/deposits') }}" class="btn btn-default btn-sm">All deposits</a></div>
                </div>
                <div class="box-content">
                    <form method="post" action="{{ url('/deposits') }}" onsubmit="this.querySelector('button[type=submit]').disabled=true;">
                        {{ csrf_field() }}
                        <div class="form-group">
                            <label for="patient">Patient</label>
                            <select id="patient" name="patient" class="form-control" required>
                                <option value="">Search or choose a patient</option>
                                @foreach ($patients as $p)
                                    <option value="{{ $p->id }}" {{ (string) old('patient', optional($patient)->id) === (string) $p->id ? 'selected' : '' }}>{{ $p->name }} ({{ $p->patient_id }}){{ $p->phone ? ' - ' . $p->phone : '' }}</option>
                                @endforeach
                            </select>
                            @if ($patient)<span class="help-block">Current deposit balance for {{ $patient->name }}: <strong>{{ number_format($balance, 2) }}</strong>. <a href="{{ url('/patients/' . $patient->id . '/deposits') }}">Statement</a></span>@endif
                        </div>
                        <div class="row">
                            <div class="col-sm-6 form-group"><label for="amount">Amount</label><input id="amount" type="number" step="0.01" min="0.01" name="amount" class="form-control" required value="{{ old('amount') }}"></div>
                            <div class="col-sm-6 form-group"><label for="method">Payment mode</label>
                                <select id="method" name="method" class="form-control" required>@foreach ($methods as $m)<option value="{{ $m }}" {{ old('method', 'Cash') === $m ? 'selected' : '' }}>{{ $m }}</option>@endforeach</select></div>
                            <div class="col-sm-6 form-group"><label for="received_at">Received on</label><input id="received_at" type="datetime-local" name="received_at" class="form-control" value="{{ old('received_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->format('Y-m-d\TH:i') }}"></div>
                            <div class="col-sm-6 form-group"><label for="transaction_reference">Bank / card reference</label><input id="transaction_reference" name="transaction_reference" class="form-control" maxlength="120" value="{{ old('transaction_reference') }}" placeholder="Optional"></div>
                        </div>
                        <div class="form-group"><label for="notes">Notes</label><input id="notes" name="notes" class="form-control" maxlength="500" value="{{ old('notes') }}" placeholder="e.g. advance for planned admission"></div>
                        <button type="submit" class="btn btn-primary">Record deposit and issue receipt</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="box col-md-5">
            <div class="box-inner">
                <div class="box-header well"><h2><i class="glyphicon glyphicon-info-sign"></i> How deposits work</h2></div>
                <div class="box-content">
                    <ul style="padding-left:18px">
                        <li>Each deposit gets a unique reference and a printable receipt.</li>
                        <li>A patient can hold several deposits; the balance is the total not yet used or refunded.</li>
                        <li>Deposits are applied to invoices from the invoice screen or the patient statement, oldest deposit first, and can be used in part.</li>
                        <li>Refunds need the <em>Deposit Refund</em> permission, a reason and confirmation, and can never exceed what is unused.</li>
                        <li>Every receipt, application and refund is written to the deposit ledger and the activity log.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@stop
