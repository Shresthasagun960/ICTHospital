@extends('portal.layout')
@section('title', 'Link your hospital record')
@section('content')
    <div class="pt-auth" style="max-width:560px">
        <div class="pt-card">
            <h2><i class="fas fa-link"></i> Link your hospital record</h2>
            <p style="color:#64748b;margin-top:0">Enter the details the hospital holds for you. All three must match before an online account can be linked to your record.</p>
            <form method="post" action="{{ url('/portal/link') }}">
                {{ csrf_field() }}
                <div class="pt-hp" aria-hidden="true"><label>Leave this empty<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                <div class="pt-field">
                    <label for="patient_id">Hospital (MR) number</label>
                    <input id="patient_id" name="patient_id" value="{{ old('patient_id') }}" required maxlength="30" placeholder="e.g. 000123">
                    <div class="pt-hint">Printed on your health card or invoice.</div>
                </div>
                <div class="pt-row">
                    <div class="pt-field">
                        <label for="phone">Phone number on your record</label>
                        <input id="phone" type="tel" name="phone" value="{{ old('phone') }}" required maxlength="30">
                    </div>
                    <div class="pt-field">
                        <label for="birthdate">Date of birth</label>
                        <input id="birthdate" type="date" name="birthdate" value="{{ old('birthdate') }}" required>
                    </div>
                </div>
                <div class="pt-field">
                    <label for="email">Email address for signing in</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required maxlength="191">
                </div>
                <div class="pt-row">
                    <div class="pt-field">
                        <label for="password">Password</label>
                        <input id="password" type="password" name="password" required minlength="8" autocomplete="new-password">
                    </div>
                    <div class="pt-field">
                        <label for="password_confirmation">Confirm password</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
                    </div>
                </div>
                <button type="submit" class="pt-btn block">Link my record</button>
            </form>
        </div>
    </div>
@endsection
