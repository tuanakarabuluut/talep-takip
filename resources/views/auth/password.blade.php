@extends('layouts.app')
@section('title', 'Şifre değiştir')
@section('content')
    <div class="narrow">
        <div class="head"><h1>Şifre değiştir</h1></div>
        <form class="panel" method="post" action="{{ route('password.update') }}">
            @csrf @method('put')
            @foreach (['current_password' => 'Mevcut şifre', 'password' => 'Yeni şifre', 'password_confirmation' => 'Yeni şifre (tekrar)'] as $name => $label)
                <div class="field">
                    <label for="{{ $name }}">{{ $label }}</label>
                    <input id="{{ $name }}" name="{{ $name }}" type="password" autocomplete="{{ $name === 'current_password' ? 'current-password' : 'new-password' }}" required>
                    @error($name)<p class="error">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <button class="btn">Şifreyi değiştir</button>
        </form>
        <p class="after">Başka bir programı bağlamak için <a href="{{ route('tokens.index') }}">API anahtarları</a></p>
    </div>
@endsection
