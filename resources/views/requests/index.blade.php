@extends('layouts.app')
@section('title', $awaiting ? 'Onayımı bekleyen' : 'Talepler')
@section('content')
    <div class="head">
        <h1>{{ $awaiting ? 'Onayımı bekleyen talepler' : 'Talepler' }}</h1>
        @can('create', App\Models\WorkRequest::class)
            <a class="btn" href="{{ route('requests.create') }}">Yeni talep</a>
        @endcan
    </div>

    <form class="filters" method="get" action="{{ route('requests.index') }}">
        @if ($awaiting)<input type="hidden" name="bekleyen" value="1">@endif
        <div class="grow">
            <label for="ara">Ara</label>
            <input id="ara" name="ara" value="{{ $search }}" placeholder="Başlık, kişi veya TLP-0012">
        </div>
        @unless ($awaiting)
            <div>
                <label for="durum">Durum</label>
                <select id="durum" name="durum">
                    <option value="">Hepsi</option>
                    @foreach (App\Enums\RequestStatus::cases() as $case)
                        <option value="{{ $case->value }}" @selected($status === $case)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
        @endunless
        <div>
            <label for="tur">Tür</label>
            <select id="tur" name="tur">
                <option value="">Hepsi</option>
                @foreach (App\Enums\RequestType::cases() as $case)
                    <option value="{{ $case->value }}" @selected($type === $case)>{{ $case->label() }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn plain">Filtrele</button>
    </form>

    <div class="panel">
        @if ($items->isEmpty())
            <p class="muted">{{ $search !== '' || $status || $type ? 'Bu filtrelere uyan talep yok.' : 'Burada gösterilecek talep yok.' }}</p>
        @else
            <div class="table">
                <table class="stack">
                    <thead><tr><th>Talep</th><th>Açan</th><th>Tür</th><th>Tarih</th><th>Durum</th></tr></thead>
                    <tbody>
                    @foreach ($items as $item)
                        <tr>
                            <td><a class="title" href="{{ route('requests.show', $item) }}">{{ $item->title }}</a><br><span class="muted small num">{{ $item->code() }}</span></td>
                            <td>{{ $item->user->name }}<br><span class="muted small">{{ $item->department->name }}</span></td>
                            <td>{{ $item->type->label() }}</td>
                            <td>{{ $item->created_at->translatedFormat('j M Y') }}</td>
                            <td>@include('partials.status')</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $items->links() }}
        @endif
    </div>
@endsection
