@extends('layouts.auth')
@section('title', 'ईमेल सत्यापन')
@section('content')
<div class="auth-heading">
    <span class="eyebrow">एक छोटा सा कदम बाकी है</span>
    <h1>अपना ईमेल सत्यापित करें</h1>
    <p>आपके ईमेल पते पर सत्यापन लिंक भेजा गया है। Mailtrap Inbox में ईमेल खोलकर बटन पर क्लिक करें।</p>
</div>
@if (session('status')) <div class="alert alert-success">{{ session('status') }}</div> @endif
<form method="POST" action="{{ route('verification.send') }}" class="auth-form">
    @csrf
    <button class="btn btn-primary w-100 auth-submit" type="submit">सत्यापन ईमेल दोबारा भेजें</button>
</form>
<form method="POST" action="{{ route('logout') }}" class="auth-form">
    @csrf
    <button class="btn btn-outline-secondary w-100" type="submit">लॉगआउट करें</button>
</form>
@endsection
