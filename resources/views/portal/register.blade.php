@extends('portal.layout')
@section('title', 'Create an account')
@section('content')
    <div class="pt-auth" style="max-width:560px">
        <div class="pt-card">
            <h2><i class="fas fa-user-plus"></i> Create your patient account</h2>
            <p style="color:#64748b;margin-top:0">Already have a hospital number? <a href="{{ url('/portal/link') }}">Link your existing record</a> instead, so your history stays in one place.</p>
            <form method="post" action="{{ url('/portal/register') }}">
                {{ csrf_field() }}
                <div class="pt-hp" aria-hidden="true"><label>Leave this empty<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                <div class="pt-field">
                    <label for="name">Full name</label>
                    <input id="name" name="name" value="{{ old('name') }}" required maxlength="100" autocomplete="name">
                </div>
                <div class="pt-row">
                    <div class="pt-field">
                        <label for="birthdate">Date of birth</label>
                        <input id="birthdate" type="date" name="birthdate" value="{{ old('birthdate') }}" required max="{{ now()->subDay()->toDateString() }}">
                    </div>
                    <div class="pt-field">
                        <label for="sex">Sex</label>
                        <select id="sex" name="sex">
                            <option value="">Prefer not to say</option>
                            @foreach (['Male', 'Female', 'Other'] as $s)
                                <option value="{{ $s }}" {{ old('sex') === $s ? 'selected' : '' }}>{{ $s }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="pt-row">
                    <div class="pt-field">
                        <label for="phone">Mobile number</label>
                        <input id="phone" type="tel" name="phone" value="{{ old('phone') }}" required maxlength="30" autocomplete="tel">
                        <div class="pt-hint">Used for appointment reminders.</div>
                    </div>
                    <div class="pt-field">
                        <label for="email">Email address</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" required maxlength="191" autocomplete="email">
                    </div>
                </div>
                <div class="pt-row">
                    <div class="pt-field">
                        <label for="password">Password</label>
                        <input id="password" type="password" name="password" required minlength="8" autocomplete="new-password">
                        <div class="pt-hint">At least 8 characters with letters and numbers.</div>
                    </div>
                    <div class="pt-field">
                        <label for="password_confirmation">Confirm password</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
                    </div>
                </div>
                <label class="pt-check" style="margin-bottom:16px">
                    <input type="checkbox" name="consent" value="1" {{ old('consent') ? 'checked' : '' }} required>
                    <span>I agree that the hospital may store these details to manage my appointments and send me reminders.</span>
                </label>
                <button type="submit" class="pt-btn block">Create account</button>
            </form>
        </div>
    </div>
@endsection
