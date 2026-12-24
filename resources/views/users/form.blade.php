@extends('layouts.app')
@section('title', $user->exists ? $user->name : 'Kullanıcı ekle')
@section('content')
    @include('partials.settings-nav')
    <div class="narrow">
        <div class="head"><h1>{{ $user->exists ? $user->name : 'Kullanıcı ekle' }}</h1></div>
        <form class="panel" method="post" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}">
            @csrf
            @if ($user->exists) @method('put') @endif
            <div class="field">
                <label for="name">Ad soyad</label>
                <input id="name" name="name" value="{{ old('name', $user->name) }}" required>
                @error('name')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="email">E-posta</label>
                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required>
                @error('email')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="pair">
                <div class="field">
                    <label for="department_id">Departman</label>
                    <select id="department_id" name="department_id" required>
                        <option value="">Seç</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected((int) old('department_id', $user->department_id) === $department->id)>{{ $department->name }}</option>
                        @endforeach
                    </select>
                    @error('department_id')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="role">Rol</label>
                    <select id="role" name="role">
                        @foreach (App\Enums\Role::cases() as $role)
                            <option value="{{ $role->value }}" @selected(old('role', $user->role->value) === $role->value)>{{ $role->label() }}</option>
                        @endforeach
                    </select>
                    @error('role')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="pair">
                <div class="field">
                    <label for="annual_leave_days">Yıllık izin hakkı (gün)</label>
                    <input id="annual_leave_days" name="annual_leave_days" type="number" min="0" max="60" value="{{ old('annual_leave_days', $user->annual_leave_days) }}" required>
                    @error('annual_leave_days')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="password">{{ $user->exists ? 'Yeni şifre (değişmeyecekse boş bırak)' : 'İlk şifre' }}</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" @required(! $user->exists)>
                    @error('password')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
            <label class="field check"><input type="checkbox" name="is_active" value="1" @checked($errors->any() ? old('is_active') : $user->is_active)> Hesap açık</label>
            <div class="actions">
                <button class="btn">Kaydet</button>
                <a class="btn plain" href="{{ route('users.index') }}">Vazgeç</a>
            </div>
        </form>
    </div>
@endsection
