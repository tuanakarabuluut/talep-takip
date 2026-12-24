<nav class="tabs" aria-label="Ayarlar">
    @foreach (['users.index' => 'Kullanıcılar', 'departments.index' => 'Departmanlar', 'rules.index' => 'Onay akışları', 'holidays.index' => 'Resmî tatiller'] as $name => $label)
        <a href="{{ route($name) }}" @if (request()->routeIs(Str::before($name, '.').'.*')) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
