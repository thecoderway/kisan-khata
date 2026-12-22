@extends('admin.layout')
@section('title', 'Admin OTP Verification')
@section('body')
<main class="admin-auth-wrap">
    <a class="admin-brand admin-auth-brand" href="{{ route('admin.login') }}"><span class="admin-brand-mark"><i class="ti ti-leaf"></i></span><span><strong>Kisan Khata</strong><small>Platform Administration</small></span></a>
    <section class="admin-auth-card">
        <div class="admin-auth-heading"><span class="admin-eyebrow">TWO-FACTOR AUTHENTICATION</span><h1>ईमेल OTP सत्यापन</h1><p>आपके registered email पर 6 अंकों का OTP भेजा गया है। सुरक्षा के लिए OTP केवल 5 मिनट तक मान्य है।</p></div>
        @if ($errors->any()) <div class="admin-error" role="alert">{{ $errors->first() }}</div> @endif
        @if (session('status')) <div class="admin-status" role="status">{{ session('status') }}</div> @endif
        <form method="POST" action="{{ route('admin.otp.verify') }}" class="admin-auth-form">
            @csrf
            <div class="admin-form-group"><label for="code">6 अंकों का OTP</label><input class="form-control admin-form-control text-center" style="font-size:22px!important;letter-spacing:8px;font-weight:750" id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required autofocus></div>
            <button class="btn btn-primary w-100 admin-primary" type="submit">सत्यापित करें <i class="ti ti-shield-check ms-1"></i></button>
        </form>
        <form method="POST" action="{{ route('admin.otp.resend') }}" class="mt-3">@csrf<button class="btn w-100 admin-primary admin-button-secondary" type="submit">नया OTP भेजें</button></form>
        <form method="POST" action="{{ route('admin.otp.cancel') }}" class="mt-2">@csrf<button class="btn w-100 btn-link text-secondary" type="submit">Login रद्द करें</button></form>
    </section>
    <p class="admin-auth-footer">OTP किसी के साथ साझा न करें। Kisan Khata टीम आपसे OTP नहीं माँगेगी।</p>
</main>
@endsection
