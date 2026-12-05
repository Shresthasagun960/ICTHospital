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
                    <h2><i class="glyphicon glyphicon-star"></i> Patient feedback and ratings</h2>
                    <div class="box-icon">
                        <a class="btn btn-default btn-sm" href="{{ url('/feedback/export?' . http_build_query(array_merge(request()->query(), $range->query()))) }}"><i class="glyphicon glyphicon-download-alt"></i> Export CSV</a>
                    </div>
                </div>
                <div class="box-content">
                    <form method="get" action="{{ url('/feedback') }}" class="ihx-filter">
                        <input type="hidden" name="range" value="custom">
                        <div class="form-group"><label>From</label><input type="date" name="from" class="form-control" value="{{ $range->fromDate() }}"></div>
                        <div class="form-group"><label>To</label><input type="date" name="to" class="form-control" value="{{ $range->toDate() }}"></div>
                        <div class="form-group"><label>Doctor</label><select name="doctor" class="form-control"><option value="">All</option>@foreach ($doctors as $d)<option value="{{ $d->id }}" {{ $filters['doctor'] === (string) $d->id ? 'selected' : '' }}>{{ $d->name }}</option>@endforeach</select></div>
                        <div class="form-group"><label>Department</label><select name="department" class="form-control"><option value="">All</option>@foreach ($departments as $d)<option value="{{ $d }}" {{ $filters['department'] === $d ? 'selected' : '' }}>{{ $d }}</option>@endforeach</select></div>
                        @if ($branches->isNotEmpty())
                            <div class="form-group"><label>Branch</label><select name="branch" class="form-control"><option value="">All</option>@foreach ($branches as $b)<option value="{{ $b->id }}" {{ $filters['branch'] === (string) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>@endforeach</select></div>
                        @endif
                        <div class="form-group" style="min-width:110px"><label>Rating</label><select name="rating" class="form-control"><option value="">Any</option>@for ($i = 5; $i >= 1; $i--)<option value="{{ $i }}" {{ $filters['rating'] === (string) $i ? 'selected' : '' }}>{{ $i }} star{{ $i > 1 ? 's' : '' }}</option>@endfor</select></div>
                        <div class="form-group" style="min-width:120px"><label>Status</label><select name="status" class="form-control"><option value="">Any</option><option value="new" {{ $filters['status'] === 'new' ? 'selected' : '' }}>New</option><option value="reviewed" {{ $filters['status'] === 'reviewed' ? 'selected' : '' }}>Reviewed</option><option value="hidden" {{ $filters['status'] === 'hidden' ? 'selected' : '' }}>Hidden</option></select></div>
                        <div class="form-group" style="min-width:auto"><label>&nbsp;</label><label style="font-weight:500"><input type="checkbox" name="attention" value="1" {{ $filters['attention'] === '1' ? 'checked' : '' }}> Needs attention only</label></div>
                        <div class="form-group" style="min-width:auto"><button class="btn btn-primary" type="submit">Filter</button></div>
                    </form>

                    <div class="ihx-kpis">
                        <div class="ihx-kpi is-ok"><div class="ihx-kpi-label">Average rating</div><div class="ihx-kpi-value">{{ $stats->n ? number_format($stats->overall, 2) : '-' }}</div><div class="ihx-kpi-note">@include('app.partials._stars', ['value' => $stats->n ? $stats->overall : null])</div></div>
                        <div class="ihx-kpi"><div class="ihx-kpi-label">Responses</div><div class="ihx-kpi-value">{{ (int) $stats->n }}</div><div class="ihx-kpi-note">{{ $range->label() }}</div></div>
                        <div class="ihx-kpi"><div class="ihx-kpi-label">Doctor experience</div><div class="ihx-kpi-value">{{ $stats->doctor ? number_format($stats->doctor, 2) : '-' }}</div></div>
                        <div class="ihx-kpi"><div class="ihx-kpi-label">Staff behaviour</div><div class="ihx-kpi-value">{{ $stats->staff ? number_format($stats->staff, 2) : '-' }}</div></div>
                        <div class="ihx-kpi"><div class="ihx-kpi-label">Waiting time</div><div class="ihx-kpi-value">{{ $stats->waiting ? number_format($stats->waiting, 2) : '-' }}</div></div>
                        <a class="ihx-kpi is-danger" href="{{ url('/feedback?' . http_build_query(array_merge($range->query(), ['attention' => 1, 'status' => 'new']))) }}"><div class="ihx-kpi-label">Needs attention</div><div class="ihx-kpi-value">{{ $attention }}</div><div class="ihx-kpi-note">Low ratings not yet reviewed</div></a>
                    </div>

                    <div class="ihx-grid-2">
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-signal"></i> Rating distribution</div>
                            @php($maxDist = max(1, max($distribution)))
                            <table class="table" style="margin:0">
                                @foreach ($distribution as $stars => $n)
                                    <tr><td style="width:90px">@include('app.partials._stars', ['value' => $stars])</td>
                                        <td><div class="ihx-bar {{ $stars <= 2 ? 'bad' : ($stars === 3 ? 'warn' : '') }}"><span style="width:{{ round($n / $maxDist * 100) }}%"></span></div></td>
                                        <td style="width:60px;text-align:right">{{ $n }}</td></tr>
                                @endforeach
                            </table>
                        </div>
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-stats"></i> Weekly satisfaction trend</div>
                            @if ($trend->isEmpty())
                                <div class="ihx-empty">No ratings in this period.</div>
                            @else
                                <div class="ihx-chart small"><canvas id="trendChart" aria-label="Average rating per week"></canvas></div>
                            @endif
                        </div>
                    </div>

                    <div class="ihx-grid-2">
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-user"></i> By doctor</div>
                            @if ($byDoctor->isEmpty())<div class="ihx-empty">No feedback yet.</div>@else
                            <table class="table table-bordered table-striped" style="margin:0"><thead><tr><th>Doctor</th><th>Responses</th><th>Average</th><th>Low (1-2)</th></tr></thead><tbody>
                                @foreach ($byDoctor as $row)<tr><td>{{ $row->name }}</td><td>{{ $row->n }}</td><td>@include('app.partials._stars', ['value' => $row->avg, 'showNumber' => true])</td><td>{{ $row->low }}</td></tr>@endforeach
                            </tbody></table>@endif
                        </div>
                        <div class="ihx-panel">
                            <div class="ihx-section-title"><i class="glyphicon glyphicon-home"></i> By department</div>
                            @if ($byDepartment->isEmpty())<div class="ihx-empty">No feedback yet.</div>@else
                            <table class="table table-bordered table-striped" style="margin:0"><thead><tr><th>Department</th><th>Responses</th><th>Average</th><th>Low (1-2)</th></tr></thead><tbody>
                                @foreach ($byDepartment as $row)<tr><td>{{ $row->name }}</td><td>{{ $row->n }}</td><td>@include('app.partials._stars', ['value' => $row->avg, 'showNumber' => true])</td><td>{{ $row->low }}</td></tr>@endforeach
                            </tbody></table>@endif
                        </div>
                    </div>

                    <div class="ihx-section-title"><i class="glyphicon glyphicon-comment"></i> Responses</div>
                    @if ($items->isEmpty())
                        <div class="ihx-empty"><i class="glyphicon glyphicon-star-empty"></i>No feedback matches these filters.</div>
                    @else
                        <div class="table-responsive">
                        <table class="table table-striped table-bordered">
                            <thead><tr><th>Submitted</th><th>Patient</th><th>Doctor</th><th>Overall</th><th>Doctor / Staff / Wait</th><th>Comment</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($items as $f)
                                <tr class="{{ $f->needs_attention && $f->status === 'new' ? 'danger' : '' }}">
                                    <td style="white-space:nowrap">{{ $f->created_at->format('Y-m-d H:i') }}</td>
                                    <td>{{ optional($f->patient)->name }}<br><small class="text-muted">{{ optional($f->patient)->patient_id }}</small></td>
                                    <td>{{ optional($f->doctor)->name ?? '-' }}<br><small class="text-muted">{{ $f->department }}</small></td>
                                    <td>@include('app.partials._stars', ['value' => $f->overall_rating])</td>
                                    <td style="white-space:nowrap">{{ $f->doctor_rating ?: '-' }} / {{ $f->staff_rating ?: '-' }} / {{ $f->waiting_rating ?: '-' }}</td>
                                    <td style="max-width:320px">{{ \Illuminate\Support\Str::limit($f->comments, 120) ?: '-' }}</td>
                                    <td>
                                        @if ($f->needs_attention)<span class="ihx-pill red">Needs attention</span>@endif
                                        <span class="ihx-pill {{ $f->status === 'reviewed' ? 'green' : 'amber' }}">{{ ucfirst($f->status) }}</span>
                                        @if ($f->is_hidden)<span class="ihx-pill grey">Hidden</span>@endif
                                    </td>
                                    <td><a class="btn btn-default btn-sm" href="{{ url('/feedback/' . $f->id) }}">{{ $canModerate && $f->status === 'new' ? 'Review' : 'Open' }}</a></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                        </div>
                        {{ $items->links() }}
                    @endif
                </div>
            </div>
        </div>
    </div>
@stop
@section('script')
@include('app.partials._chart_js')
<script>
    ihChart('trendChart', 'line', {!! json_encode($trend->pluck('label')) !!}, [{ label: 'Average rating', data: {!! json_encode($trend->pluck('avg')) !!} }], { scales: { yAxes: [{ ticks: { beginAtZero: true, max: 5 } }] } });
</script>
@stop
