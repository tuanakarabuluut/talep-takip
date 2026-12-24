<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<main class="login">
    <div class="panel">
        @if (session('status'))<p class="flash" role="status">{{ session('status') }}</p>@endif
        @yield('content')
    </div>
</main>
</body>
</html>
