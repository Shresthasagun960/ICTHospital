@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')

    <div class="ihx-kpis">
        <a class="ihx-kpi is-danger" href="{{ url('/pharmacy/alerts?type=expired') }}"><div class="ihx-kpi-label">Expired in stock</div><div class="ihx-kpi-value">{{ $counts['expired'] }}</div><div class="ihx-kpi-note">{{ (int) ($openCounts['expired'] ?? 0) }} not yet acknowledged</div></a>
        <a class="ihx-kpi is-warning" href="{{ url('/pharmacy/alerts?type=expiring') }}"><div class="ihx-kpi-label">Expiring within {{ $warningDays }} days</div><div class="ihx-kpi-value">{{ $counts['expiring'] }}</div><div class="ihx-kpi-note">{{ (int) ($openCounts['expiring'] ?? 0) }} not yet acknowledged</div></a>
        <a class="ihx-kpi is-info" href="{{ url('/pharmacy/alerts?type=low_stock') }}"><div class="ihx-kpi-label">Low stock</div><div class="ihx-kpi-value">{{ $counts['low_stock'] }}</div><div class="ihx-kpi-note">{{ (int) ($openCounts['low_stock'] ?? 0) }} not yet acknowledged</div></a>
        <a class="ihx-kpi" href="{{ url('/pharmacy/expiry') }}"><div class="ihx-kpi-label">Batches by expiry</div><div class="ihx-kpi-value"><i class="glyphicon glyphicon-th-list"></i></div><div class="ihx-kpi-note">Grouped stock view</div></a>
    </div>

    <div class="row">
        <div class="box col-md-12">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-warning-sign"></i> Pharmacy alert dashboard</h2>
                    <div class="box-icon">
                        <a href="{{ url('/pharmacy/movements') }}" class="btn btn-default btn-sm"><i class="glyphicon glyphicon-transfer"></i> Stock movements</a>
                        <a href="{{ url('/analytics/stock') }}" class="btn btn-default btn-sm"><i class="glyphicon glyphicon-list-alt"></i> Stock report</a>
                        <form method="post" action="{{ url('/pharmacy/alerts/scan') }}" style="display:inline">{{ csrf_field() }}<button type="submit" class="btn btn-primary btn-sm"><i class="glyphicon glyphicon-refresh"></i> Scan stock now</button></form>
                    </div>
                </div>
                <div class="box-content">
                    <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:12px;align-items:flex-end">
                        <div class="ihx-tabs">
                            <a href="{{ url('/pharmacy/alerts?status=' . $status) }}" class="{{ $type === '' ? 'active' : '' }}">All types</a>
                            @foreach (\App\Models\PharmacyAlert::TYPES as $key => $label)
                                <a href="{{ url('/pharmacy/alerts?type=' . $key . '&status=' . $status) }}" class="{{ $type === $key ? 'active' : '' }}">{{ $label }} <span class="badge">{{ $counts[$key] }}</span></a>
                            @endforeach
                        </div>
                        <div class="ihx-tabs">
                            @foreach (['active' => 'Active', 'open' => 'Open', 'acknowledged' => 'Acknowledged', 'resolved' => 'Resolved'] as $key => $label)
                                <a href="{{ url('/pharmacy/alerts?status=' . $key . ($type ? '&type=' . $type : '')) }}" class="{{ $status === $key ? 'active' : '' }}">{{ $label }}</a>
                            @endforeach
                        </div>
                    </div>
                    <p class="text-muted" style="font-size:13px">Alerts are raised by the hourly scan and after every receipt, sale, return or adjustment. Each condition has at most one active alert; it closes by itself when the stock condition clears.
                        @if ($lastScan) Last detection: {{ \Carbon\Carbon::parse($lastScan)->format('j M Y H:i') }}.@endif</p>

                    @if ($alerts->isEmpty())
                        <div class="ihx-empty"><i class="glyphicon glyphicon-ok-circle"></i>No {{ $status === 'resolved' ? 'resolved' : 'active' }} alerts{{ $type ? ' of this type' : '' }}. Stock is within its limits.</div>
                    @else
                        <div class="table-responsive">
                        <table class="table table-bordered table-striped">
                            <thead><tr><th>Type</th><th>Medicine</th><th>Batch</th><th>Detail</th><th>Quantity</th><th>Minimum / expiry</th><th>Status</th><th>Actions</th></tr></thead>
                            <tbody>
                            @foreach ($alerts as $alert)
                                <tr>
                                    <td><span class="label label-{{ $alert->levelClass() }}">{{ \App\Models\PharmacyAlert::TYPES[$alert->type] }}</span></td>
                                    <td><a href="{{ url('/medicines/' . $alert->medicine_id . '/batches') }}">{{ optional($alert->medicine)->name }}</a><br><small class="text-muted">{{ optional($alert->medicine)->box }}</small></td>
                                    <td>{{ optional($alert->batch)->batch_no ?? '-' }}</td>
                                    <td style="min-width:220px;max-width:340px"><small>{{ $alert->message }}</small><br><small class="text-muted">First seen {{ $alert->first_detected_at->format('j M H:i') }}</small></td>
                                    <td>{{ $alert->quantity }}</td>
                                    <td>@if ($alert->type === 'low_stock') min {{ $alert->threshold }} @else {{ optional($alert->expires_on)->toDateString() }} @endif</td>
                                    <td>
                                        <span class="ihx-pill {{ ['open' => 'red', 'acknowledged' => 'amber', 'resolved' => 'green'][$alert->status] ?? 'grey' }}">{{ ucfirst($alert->status) }}</span>
                                        @if ($alert->acknowledged_at)<br><small class="text-muted">by {{ trim(optional($alert->acknowledger)->firstname . ' ' . optional($alert->acknowledger)->lastname) }} {{ $alert->acknowledged_at->format('j M H:i') }}</small>@endif
                                        @if ($alert->acknowledgement_note)<br><small>{{ $alert->acknowledgement_note }}</small>@endif
                                    </td>
                                    <td style="width:170px">
                                        @if ($alert->status === 'open' && $canAcknowledge)
                                            <form method="post" action="{{ url('/pharmacy/alerts/' . $alert->id . '/acknowledge') }}" style="display:flex;flex-direction:column;gap:4px">
                                                {{ csrf_field() }}
                                                <input type="text" name="note" class="form-control input-sm" placeholder="Note (optional)" maxlength="255">
                                                <button type="submit" class="btn btn-default btn-sm"><i class="glyphicon glyphicon-ok"></i> Acknowledge</button>
                                            </form>
                                        @endif
                                        @if ($alert->type === 'expired' && $canAdjust && $alert->batch && $alert->status !== 'resolved')
                                            <a class="btn btn-danger btn-sm" style="margin-top:4px" href="{{ url('/medicines/' . $alert->medicine_id . '/batches#batch-' . $alert->medicine_batch_id) }}">Write off</a>
                                        @elseif ($alert->type === 'low_stock' && $alert->status !== 'resolved')
                                            <a class="btn btn-default btn-sm" style="margin-top:4px" href="{{ url('/medicines/' . $alert->medicine_id . '/batches') }}">Receive stock</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                        </div>
                        {{ $alerts->links() }}
                    @endif

                    @if ($canConfigure)
                        <form method="post" action="{{ url('/pharmacy/alerts/settings') }}" class="ihx-filter" style="margin-top:18px">
                            {{ csrf_field() }}
                            <div class="form-group"><label>Expiry warning period (days)</label><input type="number" name="expiry_warning_days" min="1" max="730" class="form-control" value="{{ $warningDays }}"></div>
                            <div class="form-group" style="min-width:auto"><button type="submit" class="btn btn-default">Save and re-scan</button></div>
                            <div class="form-group"><span class="text-muted" style="font-size:13px">Minimum stock levels are set per medicine on the medicine form.</span></div>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
@stop
