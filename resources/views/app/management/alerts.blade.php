@extends('layouts.master')
@section('style')
<link href="{{ asset('css/icthospital-enhancements.css') }}?v=2026.11" rel="stylesheet">
@stop
@section('content')
    @include('app.partials._alerts')
    @php($levels = ['danger' => 'Needs action', 'warning' => 'Warnings', 'info' => 'For information'])
    <div class="row">
        <div class="box col-md-12">
            <div class="box-inner">
                <div class="box-header well">
                    <h2><i class="glyphicon glyphicon-bell"></i> Alert centre</h2>
                    <div class="box-icon"><span class="text-muted" style="font-size:13px">Worked out live from the records &middot; {{ now()->format('j M Y H:i') }}</span></div>
                </div>
                <div class="box-content">
                    <div class="ihx-kpis">
                        @foreach ($levels as $level => $label)
                            @php($n = count(array_filter($alerts, fn ($a) => $a['level'] === $level)))
                            <div class="ihx-kpi is-{{ $level === 'danger' ? 'danger' : ($level === 'warning' ? 'warning' : 'info') }}"><div class="ihx-kpi-label">{{ $label }}</div><div class="ihx-kpi-value">{{ $n }}</div></div>
                        @endforeach
                    </div>
                    @if (empty($alerts))
                        <div class="ihx-empty"><i class="glyphicon glyphicon-ok-circle"></i>Nothing needs attention right now in the areas you can see.</div>
                    @else
                        @foreach ($levels as $level => $label)
                            @php($group = array_values(array_filter($alerts, fn ($a) => $a['level'] === $level)))
                            @continue(empty($group))
                            <div class="ihx-section-title">{{ $label }}</div>
                            @foreach ($group as $a)
                                <div class="ihx-alert-row {{ $a['level'] }}">
                                    <div class="ihx-alert-count">{{ $a['count'] }}</div>
                                    <div style="flex:1"><div class="ihx-alert-area">{{ $a['area'] }}</div><h5>{{ $a['title'] }}</h5><p>{{ $a['detail'] }}</p></div>
                                    <a class="btn btn-default btn-sm" href="{{ $a['link'] }}">Investigate</a>
                                </div>
                            @endforeach
                        @endforeach
                    @endif
                    <p class="text-muted" style="font-size:13px;margin-top:14px">You only see alerts for the areas your role has permission to open.</p>
                </div>
            </div>
        </div>
    </div>
@stop
