@extends('layouts.guest')
@section('title', 'Giriş')
@section('content')
    <h1>{{ config('app.name') }}</h1>
    <p class="muted">Şirket hesabınla giriş yap.</p>
    <form method="post" action="{{ route('login') }}">
        @csrf
        <div class="field">
            <label for="email">E-posta</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
            @error('email')<p class="error" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="password">Şifre</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            @error('password')<p class="error" role="alert">{{ $message }}</p>@enderror
        </div>
        <label class="field check"><input type="checkbox" name="remember" value="1"> Beni hatırla</label>
        <button class="btn">Giriş yap</button>
    </form>
    <p class="after"><a href="{{ route('password.request') }}">Şifremi unuttum</a></p>
@endsection
