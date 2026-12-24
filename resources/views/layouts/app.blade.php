<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="top">
    <div class="top-in">
        <a class="logo" href="{{ route('dashboard') }}">{{ config('app.name') }}</a>
        <nav class="nav" aria-label="Ana menü">
            <a href="{{ route('requests.index') }}" @if (request()->routeIs('requests.*') && ! request()->boolean('bekleyen')) aria-current="page" @endif>Talepler</a>
            @if ($awaitingCount || auth()->user()->can('delegate'))
                <a href="{{ route('requests.index', ['bekleyen' => 1]) }}" @if (request()->boolean('bekleyen')) aria-current="page" @endif>Onayımı bekleyen @if ($awaitingCount)<span class="count">{{ $awaitingCount }}</span>@endif</a>
            @endif
            @can('view-reports')
                <a href="{{ route('reports.index') }}" @if (request()->routeIs('reports.*')) aria-current="page" @endif>Raporlar</a>
                <a href="{{ route('budgets.index') }}" @if (request()->routeIs('budgets.*')) aria-current="page" @endif>Bütçe</a>
            @endcan
            @can('manage-users')
                <a href="{{ route('users.index') }}" @if (request()->routeIs('users.*', 'departments.*', 'rules.*', 'holidays.*')) aria-current="page" @endif>Ayarlar</a>
            @endcan
        </nav>
        <div class="who">
            <a href="{{ route('notifications.index') }}">Bildirimler @if ($unreadCount)<span class="count">{{ $unreadCount }}</span>@endif</a>
            @can('delegate')<a href="{{ route('delegations.index') }}">Vekâlet</a>@endcan
            <a href="{{ route('password.edit') }}" title="Şifre ve API anahtarları">{{ auth()->user()->name }}</a>
            <form method="post" action="{{ route('logout') }}">@csrf<button>Çıkış</button></form>
        </div>
    </div>
</header>
<main class="wrap">
    @if (session('status'))
        <p class="flash" role="status">{{ session('status') }}</p>
    @endif
    @yield('content')
</main>
</body>
</html>
