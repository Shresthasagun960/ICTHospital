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
                    <h2><i class="glyphicon glyphicon-stats"></i> Reporting and analytics</h2>
                    <div class="box-icon"><a href="{{ url('/reports') }}" class="btn btn-default btn-sm">Clinical reports</a></div>
                </div>
                <div class="box-content">
                    <p class="text-muted">Every figure is calculated from the records when the report opens, with date and branch filters, and each report exports to CSV for Excel.</p>
                    <div class="ihx-grid-2">
                        @foreach ($reports as $key => [$title, $description])
                            <a class="ihx-kpi" href="{{ url('/analytics/' . $key) }}" style="padding:16px">
                                <div style="font-size:16px;font-weight:600;color:#0B2B4A">{{ $title }}</div>
                                <div class="ihx-kpi-note" style="font-size:13.5px;margin-top:4px">{{ $description }}</div>
                            </a>
                        @endforeach
                        @if (\App\Support\Permissions::allows('patient_deposit'))
                            <a class="ihx-kpi" href="{{ url('/deposits/report') }}" style="padding:16px">
                                <div style="font-size:16px;font-weight:600;color:#0B2B4A">Patient deposits</div>
                                <div class="ihx-kpi-note" style="font-size:13.5px;margin-top:4px">Deposits received, applied and refunded, by payment mode.</div>
                            </a>
                        @endif
                        @if (\App\Support\Permissions::allows('feedback_view'))
                            <a class="ihx-kpi" href="{{ url('/feedback') }}" style="padding:16px">
                                <div style="font-size:16px;font-weight:600;color:#0B2B4A">Feedback by doctor and department</div>
                                <div class="ihx-kpi-note" style="font-size:13.5px;margin-top:4px">Rating breakdowns with the written comments behind them.</div>
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop
