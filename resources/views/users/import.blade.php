@extends('layouts.app')
@section('title', 'Toplu kullanıcı ekle')
@section('content')
    @include('partials.settings-nav')
    <div class="head">
        <div>
            <h1>Toplu kullanıcı ekle</h1>
            <p class="muted">Kaydetmeden önce listeyi ve hataları göreceksin.</p>
        </div>
    </div>

    @if ($rows)
        @php($bad = $rows->filter(fn ($row) => $row['errors'] !== [])->count())
        <section class="panel">
            <h2>{{ $rows->count() }} satır, {{ $bad ? $bad.' hatalı' : 'hepsi doğru' }}</h2>
            <div class="table">
                <table>
                    <thead><tr><th>Satır</th>@foreach (App\Services\UserImporter::COLUMNS as $column)<th>{{ $column }}</th>@endforeach<th>Sonuç</th></tr></thead>
                    <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td class="muted">{{ $row['line'] }}</td>
                            @foreach (array_pad(array_slice($row['cells'], 0, 5), 5, '') as $cell)<td>{{ $cell }}</td>@endforeach
                            <td>@if ($row['errors'])<span class="error">{{ implode(' ', $row['errors']) }}</span>@else<span class="pill approved">Uygun</span>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @unless ($bad)
                <form class="actions" method="post" action="{{ route('users.import.store') }}">
                    @csrf<textarea name="text" hidden>{{ "\n".$text }}</textarea>
                    <button class="btn">{{ $rows->count() }} kullanıcıyı ekle</button>
                </form>
            @endunless
        </section>
    @endif

    <form class="panel" method="post" action="{{ route('users.import.preview') }}" enctype="multipart/form-data">
        @csrf
        <h2>{{ $rows ? 'Listeyi düzelt' : 'Listeyi ver' }}</h2>
        <p>Sütun sırası: <b>{{ implode(', ', App\Services\UserImporter::COLUMNS) }}</b></p>
        <p class="muted small field">Rol boşsa “Çalışan”, izin boşsa {{ config('requests.default_leave_days') }} gün yazılır. Roller: {{ collect(App\Enums\Role::cases())->map->label()->implode(', ') }}.</p>
        <div class="field">
            <label for="text">Excel’de satırları seç, kopyala ve buraya yapıştır</label>
            <textarea id="text" name="text" rows="8" placeholder="Ayşe Demir&#9;ayse@sirket.com&#9;Satış&#9;Çalışan&#9;14">{{ old('text', $text) }}</textarea>
            @error('text')<p class="error" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="file">ya da CSV dosyası seç</label>
            <input id="file" name="file" type="file" accept=".csv,.txt">
            @error('file')<p class="error" role="alert">{{ $message }}</p>@enderror
        </div>
        <button class="btn {{ $rows && ! $bad ? 'plain' : '' }}">Listeyi kontrol et</button>
    </form>
@endsection
