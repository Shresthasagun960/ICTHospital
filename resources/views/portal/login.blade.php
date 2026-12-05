@extends('portal.layout')
@section('title', 'Sign in')
@section('content')
    <div class="pt-auth">
        <div class="pt-card">
            <h2><i class="fas fa-sign-in-alt"></i> Patient sign in</h2>
            <form method="post" action="{{ url('/portal/login') }}" novalidate>
                {{ csrf_field() }}
                <div class="pt-field">
                    <label for="email">Email address</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email" maxlength="191">
                </div>
                <div class="pt-field">
                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" required autocomplete="current-password">
                </div>
                <label class="pt-check" style="margin-bottom:14px"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
                <button type="submit" class="pt-btn block">Sign in</button>
            </form>
        </div>
        <div class="pt-card">
            <p style="margin-top:0"><strong>New here?</strong> <a href="{{ url('/portal/register') }}">Create an account</a> to book appointments.</p>
            <p style="margin-bottom:0"><strong>Already a patient at the hospital?</strong> <a href="{{ url('/portal/link') }}">Link your hospital record</a> using your hospital number.</p>
        </div>
    </div>
@endsection
