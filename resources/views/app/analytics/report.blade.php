@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')
    @php($q = $range->query(array_filter(['branch' => $branchId])))
    <div class="row">
        <div class="box col-md-12">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-stats"></i> {{ $title }}</h2>
                    <div class="box-icon">
                        <a href="{{ url('/analytics/' . $key . '?' . http_build_query(array_merge($q, ['format' => 'csv']))) }}" class="btn btn-default btn-sm"><i class="glyphicon glyphicon-download-alt"></i> Export CSV</a>
                        <a href="{{ url('/analytics') }}" class="btn btn-default btn-sm">All reports</a>
                    </div>
                </div>
                <div class="box-content">
                    <p class="text-muted">{{ $description }}</p>
                    @if (empty($dateless))
                        @include('app.partials._range_filter', ['action' => url('/analytics/' . $key)])
                    @else
                        <p class="text-muted" style="font-size:13px">Stock as it stands now, {{ now()->format('j M Y H:i') }}.</p>
                    @endif

                    <div class="ihx-kpis">
                        @foreach ($summary as [$label, $value])
                            <div class="ihx-kpi"><div class="ihx-kpi-label">{{ $label }}</div><div class="ihx-kpi-value">{{ $value }}</div></div>
                        @endforeach
                    </div>

                    @if (! empty($chart) && count(array_filter($chart['values'], fn ($v) => $v !== null)) > 0)
                        <div class="ihx-panel"><div class="ihx-chart"><canvas id="reportChart" aria-label="{{ $title }} chart"></canvas></div></div>
                    @endif

                    @if (empty($rows))
                        <div class="ihx-empty"><i class="glyphicon glyphicon-stats"></i>No records in this period.</div>
                    @else
                        <div class="table-responsive">
                        <table class="table table-striped table-bordered">
                            <thead><tr>@foreach ($headings as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
                            <tbody>
                            @foreach ($rows as $row)
                                <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
                            @endforeach
                            </tbody>
                        </table>
                        </div>
                        <p class="text-muted">{{ count($rows) }} row(s).</p>
                    @endif

                    @if (! empty($links))
                        <p>Investigate further:
                            @foreach ($links as [$label, $href])<a href="{{ $href }}" class="btn btn-default btn-sm" style="margin:2px">{{ $label }}</a>@endforeach
                        </p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@stop
@section('script')
@if (! empty($chart))
    @include('app.partials._chart_js')
    <script>
        ihChart('reportChart', {!! json_encode($chart['type']) !!}, {!! json_encode($chart['labels']) !!}, [{ label: {!! json_encode($chart['label']) !!}, data: {!! json_encode($chart['values']) !!} }]);
    </script>
@endif
@stop
