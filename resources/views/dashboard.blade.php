@extends('layouts.app')
@section('title', 'Ana sayfa')
@php($user = auth()->user())
@section('content')
    <div class="head">
        <div>
            <h1>Merhaba, {{ Str::before($user->name, ' ') }}</h1>
            <p class="muted">{{ $user->department->name }} · {{ $user->role->label() }}</p>
        </div>
        @can('create', App\Models\WorkRequest::class)
            <a class="btn" href="{{ route('requests.create') }}">Yeni talep</a>
        @endcan
    </div>

    <div class="facts">
        @if ($awaiting->isNotEmpty() || $user->can('delegate'))
            <div><b class="num">{{ App\Models\WorkRequest::query()->awaiting($user)->count() }}</b><span class="muted">kararını bekliyor</span></div>
            <div><b class="num">{{ $overdue }}</b><span class="muted">kararının süresi geçti</span></div>
        @endif
        @if ($user->isAdmin())
            <div><b class="num">{{ $toComplete }}</b><span class="muted">onaylandı, yerine getirilecek</span></div>
        @else
            <div><b class="num">{{ $openCount }}</b><span class="muted">açık talebin</span></div>
            <div><b class="num">{{ $leaveLeft }} / {{ $user->annual_leave_days }}</b><span class="muted">kalan izin günü, {{ now()->year }}</span></div>
        @endif
    </div>

    <div @class(['grid' => $awaiting->isNotEmpty() || $user->can('delegate')])>
        @if ($awaiting->isNotEmpty() || $user->can('delegate'))
            <section class="panel">
                <h2>Kararını bekleyenler</h2>
                @if ($awaiting->isEmpty())
                    <p class="muted">Bekleyen talep yok.</p>
                @else
                    @include('partials.request-rows', ['items' => $awaiting])
                @endif
            </section>
        @endif
        <section class="panel">
            <h2>{{ $user->can('view-reports') ? 'Son talepler' : 'Son taleplerin' }}</h2>
            @if ($recent->isEmpty())
                <p class="muted">Henüz talep yok. İlkini “Yeni talep” ile açabilirsin.</p>
            @else
                @include('partials.request-rows', ['items' => $recent])
            @endif
        </section>
    </div>
@endsection
