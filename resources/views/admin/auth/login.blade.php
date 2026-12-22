@extends('admin.layout')
@section('title', 'Admin Login')
@section('body')
<main class="admin-auth-wrap">
    <a class="admin-brand admin-auth-brand" href="{{ route('admin.login') }}">
        <span class="admin-brand-mark"><i class="ti ti-leaf"></i></span>
        <span><strong>Kisan Khata</strong><small>Platform Administration</small></span>
    </a>
    <section class="admin-auth-card">
        <div class="admin-auth-heading"><span class="admin-eyebrow">SECURE ADMIN ACCESS</span><h1>Platform Admin Login</h1><p>केवल अधिकृत Platform Administrator के लिए। लॉगिन के बाद ईमेल OTP सत्यापन आवश्यक है।</p></div>
        @if ($errors->any()) <div class="admin-error" role="alert">{{ $errors->first() }}</div> @endif
        <form method="POST" action="{{ route('admin.login.store') }}" class="admin-auth-form">
            @csrf
            <div class="admin-form-group"><label for="email">ईमेल पता</label><input class="form-control admin-form-control" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus></div>
            <div class="admin-form-group"><label for="password">पासवर्ड</label><input class="form-control admin-form-control" id="password" name="password" type="password" autocomplete="current-password" required></div>
            <button class="btn btn-primary w-100 admin-primary" type="submit">आगे बढ़ें <i class="ti ti-arrow-right ms-1"></i></button>
        </form>
    </section>
    <p class="admin-auth-footer">Kisan Khata · सुरक्षित प्रशासनिक क्षेत्र</p>
</main>
@endsection
