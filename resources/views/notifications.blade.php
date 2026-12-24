@extends('layouts.app')
@section('title', 'Bildirimler')
@section('content')
    <div class="narrow">
        <div class="head">
            <h1>Bildirimler</h1>
            @if ($unreadCount)
                <form method="post" action="{{ route('notifications.readAll') }}">@csrf<button class="btn plain">Tümünü okundu yap</button></form>
            @endif
        </div>
        <div class="panel">
            @if ($items->isEmpty())
                <p class="muted">Bildirimin yok.</p>
            @else
                <ul class="rows">
                    @foreach ($items as $item)
                        <li>
                            <a href="{{ route('notifications.open', $item->id) }}">
                                <span>
                                    @if ($item->read_at === null)<b>{{ $item->data['text'] }}</b>@else{{ $item->data['text'] }}@endif
                                    <span class="muted small">{{ $item->created_at->diffForHumans() }}</span>
                                </span>
                                @if ($item->read_at === null)<span class="pill pending">Yeni</span>@endif
                            </a>
                        </li>
                    @endforeach
                </ul>
                {{ $items->links() }}
            @endif
        </div>
    </div>
@endsection
