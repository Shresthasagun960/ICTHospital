@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')

    <div class="ihx-kpis">
        <div class="ihx-kpi is-ok"><div class="ihx-kpi-label">Usable stock</div><div class="ihx-kpi-value">{{ $usable }}</div><div class="ihx-kpi-note">In-date batches, dispensed first-expiry-first-out</div></div>
        <div class="ihx-kpi {{ $expired > 0 ? 'is-danger' : '' }}"><div class="ihx-kpi-label">Expired in stock</div><div class="ihx-kpi-value">{{ $expired }}</div><div class="ihx-kpi-note">Blocked from sale</div></div>
        <div class="ihx-kpi {{ $medicine->isLowStock($usable) ? 'is-warning' : '' }}"><div class="ihx-kpi-label">Minimum level</div><div class="ihx-kpi-value">{{ (int) $medicine->reorder_level ?: '-' }}</div><div class="ihx-kpi-note">{{ $medicine->isLowStock($usable) ? 'Reorder needed' : ((int) $medicine->reorder_level ? 'Above minimum' : 'No minimum set') }}</div></div>
        <div class="ihx-kpi"><div class="ihx-kpi-label">Total units</div><div class="ihx-kpi-value">{{ (int) $medicine->quantity }}</div><div class="ihx-kpi-note">Sum of all batches</div></div>
    </div>

    <div class="row">
        <div class="box col-md-12">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="fas fa-pills"></i> {{ $medicine->name }} <small>{{ $medicine->box }}</small></h2>
                    <div class="box-icon">
                        <a href="{{ url('/medicines') }}" class="btn btn-default btn-sm">Catalogue</a>
                        @if (\App\Support\Permissions::allows('medicine_update'))<a href="{{ url('/medicines/' . $medicine->id . '/edit') }}" class="btn btn-default btn-sm">Edit medicine and minimum level</a>@endif
                    </div>
                </div>
                <div class="box-content">
                    <h4 class="ihx-section-title"><i class="glyphicon glyphicon-th-list"></i> Batches</h4>
                    @if ($batches->isEmpty())
                        <div class="ihx-empty"><i class="glyphicon glyphicon-inbox"></i>No batches recorded. Receive stock below to start tracking expiry.</div>
                    @else
                        <div class="table-responsive">
                        <table class="table table-bordered table-striped">
                            <thead><tr><th>Batch</th><th>Manufactured</th><th>Expires</th><th>Status</th><th>Received</th><th>Available</th><th>Supplier</th>@if ($canAdjust)<th style="min-width:330px">Adjust or write off</th>@endif</tr></thead>
                            <tbody>
                            @foreach ($batches as $b)
                                @php($st = (int) $b->quantity_available > 0 ? $b->expiryStatus($warningDays) : 'empty')
                                <tr id="batch-{{ $b->id }}" class="{{ $st === 'expired' ? 'danger' : ($st === 'expiring' ? 'warning' : '') }}">
                                    <td><strong>{{ $b->batch_no }}</strong></td>
                                    <td>{{ optional($b->manufactured_on)->toDateString() ?: '-' }}</td>
                                    <td>{{ optional($b->expires_on)->toDateString() ?: '-' }}</td>
                                    <td><span class="ihx-pill {{ ['expired' => 'red', 'expiring' => 'amber', 'ok' => 'green', 'no-expiry' => 'blue', 'empty' => 'grey'][$st] }}">{{ ['expired' => 'Expired', 'expiring' => 'Expiring soon', 'ok' => 'In date', 'no-expiry' => 'No expiry', 'empty' => 'Used up'][$st] }}</span></td>
                                    <td>{{ $b->quantity_received }} <small class="text-muted">{{ optional($b->received_on)->toDateString() }}</small></td>
                                    <td><strong>{{ $b->quantity_available }}</strong></td>
                                    <td>{{ $b->supplier ?: '-' }}</td>
                                    @if ($canAdjust)
                                        <td>
                                            @if ((int) $b->quantity_available > 0 || $st !== 'empty')
                                            <form method="post" action="{{ url('/batches/' . $b->id . '/adjust') }}" class="ihx-inline-form" onsubmit="return confirm('Record this stock change for batch {{ $b->batch_no }}?');">
                                                {{ csrf_field() }}
                                                <select name="type" class="form-control input-sm" style="width:auto">
                                                    <option value="wastage" {{ $st === 'expired' ? 'selected' : '' }}>Write off</option>
                                                    <option value="adjustment" {{ $st !== 'expired' ? 'selected' : '' }}>Count correction</option>
                                                </select>
                                                <input type="number" name="quantity" min="0" class="form-control input-sm" style="width:80px" value="{{ $st === 'expired' ? 0 : $b->quantity_available }}" title="New quantity">
                                                <input type="text" name="reason" class="form-control input-sm" style="width:140px" placeholder="Reason" required minlength="3" maxlength="255" value="{{ $st === 'expired' ? 'Expired stock removed' : '' }}">
                                                <button type="submit" class="btn btn-{{ $st === 'expired' ? 'danger' : 'default' }} btn-sm">Save</button>
                                            </form>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                        </div>
                    @endif

                    @if ($canReceive)
                        <h4 class="ihx-section-title" style="margin-top:20px"><i class="glyphicon glyphicon-plus"></i> Receive a new batch</h4>
                        <form method="post" action="{{ url('/medicines/' . $medicine->id . '/batches') }}" class="ihx-filter">
                            {{ csrf_field() }}
                            <div class="form-group"><label>Batch number</label><input name="batch_no" class="form-control" required maxlength="60" value="{{ old('batch_no') }}"></div>
                            <div class="form-group" style="min-width:110px"><label>Quantity</label><input type="number" name="quantity" min="1" class="form-control" required value="{{ old('quantity') }}"></div>
                            <div class="form-group"><label>Manufactured</label><input type="date" name="manufactured_on" class="form-control" max="{{ now()->toDateString() }}" value="{{ old('manufactured_on') }}"></div>
                            <div class="form-group"><label>Expires</label><input type="date" name="expires_on" class="form-control" required min="{{ now()->addDay()->toDateString() }}" value="{{ old('expires_on') }}"></div>
                            <div class="form-group" style="min-width:110px"><label>Unit cost</label><input type="number" step="0.01" min="0" name="cost_price" class="form-control" value="{{ old('cost_price') }}"></div>
                            <div class="form-group"><label>Supplier</label><input name="supplier" class="form-control" maxlength="120" value="{{ old('supplier') }}"></div>
                            <div class="form-group" style="min-width:auto"><button type="submit" class="btn btn-primary">Receive stock</button></div>
                        </form>
                    @endif

                    <h4 class="ihx-section-title" style="margin-top:20px"><i class="glyphicon glyphicon-transfer"></i> Recent stock movements</h4>
                    @if ($movements->isEmpty())
                        <p class="text-muted">No movements yet.</p>
                    @else
                        <div class="table-responsive">
                        <table class="table table-bordered table-condensed">
                            <thead><tr><th>When</th><th>Batch</th><th>Movement</th><th class="text-right">Change</th><th class="text-right">Stock after</th><th>Reason</th><th>By</th></tr></thead>
                            <tbody>
                            @foreach ($movements as $m)
                                <tr>
                                    <td style="white-space:nowrap">{{ $m->created_at->format('Y-m-d H:i') }}</td>
                                    <td>{{ optional($m->batch)->batch_no ?? '-' }}</td>
                                    <td>{{ \App\Models\StockMovement::TYPES[$m->type] ?? $m->type }}</td>
                                    <td class="text-right" style="color:{{ $m->quantity < 0 ? '#b91c1c' : '#166534' }}">{{ $m->quantity > 0 ? '+' : '' }}{{ $m->quantity }}</td>
                                    <td class="text-right">{{ $m->balance_after }}</td>
                                    <td><small>{{ $m->reason }}</small></td>
                                    <td>{{ trim(optional($m->user)->firstname . ' ' . optional($m->user)->lastname) ?: '-' }}</td>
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
