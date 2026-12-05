<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Book an appointment') · {{ optional(\App\Models\Institute::query()->first())->name ?: 'ICTHospital' }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/svg+xml" href="{{ asset('img/brand/icthospital-mark.svg') }}">
    <link href="{{ asset('assets/vendor/fontawesome-5.15/css/all.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/icthospital-portal.css') }}?v=2026.11" rel="stylesheet">
</head>
<body>
@php($account = auth('patient')->user())
<header class="pt-top">
    <div class="pt-wrap">
        <a class="pt-brand" href="{{ url('/portal') }}"><img src="{{ asset('img/brand/icthospital-logo.svg') }}" alt="ICTHospital"></a>
        <nav class="pt-nav" aria-label="Patient portal">
            <a href="{{ url('/portal') }}" class="{{ request()->is('portal') || request()->is('portal/doctors/*') ? 'active' : '' }}"><i class="fas fa-user-md"></i> Find a doctor</a>
            @if ($account)
                <a href="{{ url('/portal/appointments') }}" class="{{ request()->is('portal/appointments*') ? 'active' : '' }}"><i class="fas fa-calendar-check"></i> My appointments</a>
                <form method="post" action="{{ url('/portal/logout') }}" style="display:inline">
                    {{ csrf_field() }}
                    <button type="submit"><i class="fas fa-sign-out-alt"></i> Sign out</button>
                </form>
            @else
                <a href="{{ url('/portal/login') }}" class="{{ request()->is('portal/login') ? 'active' : '' }}"><i class="fas fa-sign-in-alt"></i> Sign in</a>
                <a href="{{ url('/portal/register') }}" class="{{ request()->is('portal/register') ? 'active' : '' }}"><i class="fas fa-user-plus"></i> Register</a>
            @endif
        </nav>
    </div>
</header>

@hasSection('hero')
    <section class="pt-hero"><div class="pt-wrap">@yield('hero')</div></section>
@endif

<main class="pt-main">
    <div class="pt-wrap">
        @if (session('success'))
            <div class="pt-alert ok" role="status"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="pt-alert err" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="pt-alert err" role="alert">
                <strong>Please check the following:</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </div>
</main>

<footer class="pt-foot">
    {{ optional(\App\Models\Institute::query()->first())->name ?: 'ICTHospital' }} patient portal &middot; Your details are used only to manage your appointments.
</footer>
@yield('script')
</body>
</html>
