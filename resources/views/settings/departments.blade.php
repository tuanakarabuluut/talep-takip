@extends('layouts.app')
@section('title', 'Departmanlar')
@section('content')
    @include('partials.settings-nav')
    <div class="narrow">
        <div class="head"><h1>Departmanlar</h1></div>
        @error('name')<p class="flash bad" role="alert">{{ $message }}</p>@enderror
        <section class="panel">
            <ol class="flow plain">
                @foreach ($departments as $department)
                    <li>
                        <form class="inline" method="post" action="{{ route('departments.update', $department) }}">
                            @csrf @method('put')
                            <input name="name" value="{{ $department->name }}" maxlength="100" aria-label="{{ $department->name }} departmanının adı" required>
                            <button class="btn plain">Kaydet</button>
                        </form>
                        <span class="muted small num">{{ $department->users_count }} kişi</span>
                        <form class="mini" method="post" action="{{ route('departments.destroy', $department) }}" onsubmit="return confirm('Departman silinsin mi?')">@csrf @method('delete')<button aria-label="{{ $department->name }} departmanını sil">Sil</button></form>
                    </li>
                @endforeach
            </ol>
        </section>
        <form class="panel" method="post" action="{{ route('departments.store') }}">
            @csrf
            <h2>Departman ekle</h2>
            <div class="inline"><input name="name" maxlength="100" aria-label="Yeni departmanın adı" required><button class="btn">Ekle</button></div>
        </form>
    </div>
@endsection
