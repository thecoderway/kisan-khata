@extends('admin.layout')
@section('title', 'Admin Login')
@section('body')
<main class="platform-login platform-card">
    <a class="platform-brand" href="{{ route('admin.login') }}">Kisan Khata</a>
    <h1 style="font-size:24px;margin:24px 0 6px">Platform Admin Login</h1>
    <p class="platform-muted">केवल अधिकृत Platform Administrator के लिए।</p>
    @if ($errors->any())
        <p class="platform-error" role="alert">{{ $errors->first() }}</p>
    @endif
    <form method="POST" action="{{ route('admin.login.store') }}">
        @csrf
        <label for="email">ईमेल पता</label>
        <input class="platform-field" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
        <label for="password">पासवर्ड</label>
        <input class="platform-field" id="password" name="password" type="password" autocomplete="current-password" required>
        <button class="platform-button" type="submit" style="width:100%">Admin Login</button>
    </form>
</main>
@endsection
