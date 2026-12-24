@extends('layouts.app')
@section('title', 'Kullanıcılar')
@section('content')
    @include('partials.settings-nav')
    <div class="head">
        <h1>Kullanıcılar</h1>
        <div class="actions flat">
            <a class="btn plain" href="{{ route('users.import') }}">Toplu ekle (Excel)</a>
            <a class="btn" href="{{ route('users.create') }}">Kullanıcı ekle</a>
        </div>
    </div>
    <div class="panel">
        <div class="table">
            <table class="stack">
                <thead><tr><th>Ad soyad</th><th>Departman</th><th>Rol</th><th>Hesap</th><th></th></tr></thead>
                <tbody>
                @foreach ($users as $user)
                    <tr>
                        <td><span class="title">{{ $user->name }}</span><br><span class="muted small">{{ $user->email }}</span></td>
                        <td>{{ $user->department->name }}</td>
                        <td>{{ $user->role->label() }}</td>
                        <td><span class="pill {{ $user->is_active ? 'approved' : '' }}">{{ $user->is_active ? 'Açık' : 'Kapalı' }}</span></td>
                        <td><a href="{{ route('users.edit', $user) }}" aria-label="{{ $user->name }} düzenle">Düzenle</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $users->links() }}
    </div>
@endsection
