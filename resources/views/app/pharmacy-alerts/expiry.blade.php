@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')
    @php($titles = ['expired' => ['Expired, cannot be dispensed', 'danger'], 'expiring' => ['Expiring within ' . $warningDays . ' days', 'warning'], 'ok' => ['In date', 'ok'], 'no-expiry' => ['No expiry date recorded', 'info']])

    <div class="ihx-kpis">
        @foreach ($titles as $key => [$label, $tone])
            <a class="ihx-kpi is-{{ $tone }}" href="#group-{{ $key }}"><div class="ihx-kpi-label">{{ $label }}</div><div class="ihx-kpi-value">{{ $groups[$key]->count() }}</div><div class="ihx-kpi-note">{{ number_format($groups[$key]->sum('quantity_available')) }} units</div></a>
        @endforeach
    </div>

    <div class="row">
        <div class="box col-md-12">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-time"></i> Medicines grouped by expiry status</h2>
                    <div class="box-icon">
                        <a href="{{ url('/analytics/expiry?format=csv') }}" class="btn btn-default btn-sm"><i class="glyphicon glyphicon-download-alt"></i> Expiry report CSV</a>
                        <a href="{{ url('/pharmacy/alerts') }}" class="btn btn-primary btn-sm">Alert dashboard</a>
                    </div>
                </div>
                <div class="box-content">
                    @foreach ($titles as $key => [$label, $tone])
                        <h4 id="group-{{ $key }}" class="ihx-section-title">{{ $label }} <span class="badge">{{ $groups[$key]->count() }}</span></h4>
                        @if ($groups[$key]->isEmpty())
                            <p class="text-muted">None.</p>
                        @else
                            <div class="table-responsive">
                            <table class="table table-bordered table-striped">
                                <thead><tr><th>Medicine</th><th>Batch</th><th>Expires</th><th>Days left</th><th>Units</th><th>Supplier</th><th></th></tr></thead>
                                <tbody>
                                @foreach ($groups[$key] as $b)
                                    <tr>
                                        <td><a href="{{ url('/medicines/' . $b->medicine_id . '/batches') }}">{{ optional($b->medicine)->name }}</a></td>
                                        <td>{{ $b->batch_no }}</td>
                                        <td>{{ optional($b->expires_on)->toDateString() ?: '-' }}</td>
                                        <td>{{ $b->expires_on ? (int) now()->startOfDay()->diffInDays($b->expires_on, false) : '-' }}</td>
                                        <td>{{ $b->quantity_available }}</td>
                                        <td>{{ $b->supplier ?: '-' }}</td>
                                        <td>@if ($key === 'expired' && $canAdjust)<a class="btn btn-danger btn-sm" href="{{ url('/medicines/' . $b->medicine_id . '/batches#batch-' . $b->id) }}">Write off</a>@endif</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </div>
    </div>
@stop
