@extends('admin.layout')
@section('title', 'Admin Verification')
@section('body')
<main class="platform-login platform-card">
    <a class="platform-brand" href="{{ route('admin.login') }}">Kisan Khata</a>
    <h1 style="font-size:24px;margin:24px 0 6px">ईमेल OTP सत्यापन</h1>
    <p class="platform-muted">आपके registered email पर 6 अंकों का OTP भेजा गया है। यह 5 मिनट तक मान्य है।</p>
    @if ($errors->any())
        <p class="platform-error" role="alert">{{ $errors->first() }}</p>
    @endif
    @if (session('status'))
        <p role="status" class="platform-muted">{{ session('status') }}</p>
    @endif
    <form method="POST" action="{{ route('admin.otp.verify') }}">
        @csrf
        <label for="code">6 अंकों का OTP</label>
        <input class="platform-field" id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required autofocus>
        <button class="platform-button" type="submit" style="width:100%">सत्यापित करें</button>
    </form>
    <form method="POST" action="{{ route('admin.otp.resend') }}" style="margin-top:12px">
        @csrf
        <button class="platform-button" type="submit" style="width:100%">नया OTP भेजें</button>
    </form>
    <form method="POST" action="{{ route('admin.otp.cancel') }}" style="margin-top:12px">
        @csrf
        <button type="submit" style="width:100%;border:0;background:transparent;color:#667085;padding:8px;cursor:pointer">Login रद्द करें</button>
    </form>
</main>
@endsection
