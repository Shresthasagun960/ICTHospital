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
                    <h2><i class="glyphicon glyphicon-transfer"></i> Inventory adjustment history</h2>
                    <div class="box-icon"><a href="{{ url('/pharmacy/alerts') }}" class="btn btn-default btn-sm">Alert dashboard</a></div>
                </div>
                <div class="box-content">
                    <div class="ihx-tabs">
                        <a href="{{ url('/pharmacy/movements') }}" class="{{ $type === '' ? 'active' : '' }}">All</a>
                        @foreach (\App\Models\StockMovement::TYPES as $key => $label)
                            <a href="{{ url('/pharmacy/movements?type=' . $key) }}" class="{{ $type === $key ? 'active' : '' }}">{{ $label }}</a>
                        @endforeach
                    </div>
                    @if ($movements->isEmpty())
                        <div class="ihx-empty"><i class="glyphicon glyphicon-transfer"></i>No stock movements recorded yet.</div>
                    @else
                        <div class="table-responsive">
                        <table class="table table-bordered table-striped">
                            <thead><tr><th>When</th><th>Medicine</th><th>Batch</th><th>Movement</th><th class="text-right">Change</th><th class="text-right">Stock after</th><th>Reason</th><th>By</th></tr></thead>
                            <tbody>
                            @foreach ($movements as $m)
                                <tr>
                                    <td style="white-space:nowrap">{{ $m->created_at->format('Y-m-d H:i') }}</td>
                                    <td><a href="{{ url('/medicines/' . $m->medicine_id . '/batches') }}">{{ optional($m->medicine)->name }}</a></td>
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
                        {{ $movements->links() }}
                    @endif
                </div>
            </div>
        </div>
    </div>
@stop
