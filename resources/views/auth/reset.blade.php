@extends('layouts.guest')
@section('title', 'Şifre belirle')
@section('content')
    <h1>Şifre belirle</h1>
    <form method="post" action="{{ route('password.store') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="field">
            <label for="email">E-posta</label>
            <input id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="username" required>
            @error('email')<p class="error" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="password">Yeni şifre</label>
            <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required autofocus>
            @error('password')<p class="error" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="password_confirmation">Yeni şifre (tekrar)</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        </div>
        <button class="btn">Şifreyi kaydet</button>
    </form>
@endsection
