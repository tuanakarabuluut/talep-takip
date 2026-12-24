@extends('layouts.guest')
@section('title', 'Şifremi unuttum')
@section('content')
    <h1>Şifremi unuttum</h1>
    <p class="muted">E-posta adresini yaz, şifre belirleme bağlantısı gönderelim.</p>
    <form method="post" action="{{ route('password.email') }}">
        @csrf
        <div class="field">
            <label for="email">E-posta</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
            @error('email')<p class="error" role="alert">{{ $message }}</p>@enderror
        </div>
        <button class="btn">Bağlantı gönder</button>
    </form>
    <p class="after"><a href="{{ route('login') }}">Girişe dön</a></p>
@endsection
