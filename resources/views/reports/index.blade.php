@extends('layouts.app')
@section('title', 'Raporlar')
@php
    $duration = function ($minutes) {
        if ($minutes === null) return '–';
        $hours = $minutes / 60;
        return $hours < 24
            ? number_format($hours, 1, ',', '.').' saat'
            : number_format($hours / 24, 1, ',', '.').' gün';
    };
    $peak = max(1, (int) $byMonth->max('total'));
@endphp
@section('content')
    <div class="head">
        <div>
            <h1>Raporlar</h1>
            <p class="muted">{{ auth()->user()->isAdmin() ? 'Tüm departmanlar' : auth()->user()->department->name.' departmanı' }}</p>
        </div>
        <a class="btn plain" href="{{ route('reports.export', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">CSV indir (Excel)</a>
    </div>

    <form class="filters" method="get">
        <div><label for="from">Başlangıç</label><input id="from" name="from" type="date" value="{{ $from->toDateString() }}"></div>
        <div><label for="to">Bitiş</label><input id="to" name="to" type="date" value="{{ $to->toDateString() }}"></div>
        <button class="btn plain">Göster</button>
    </form>
    @if ($errors->any())<p class="flash bad" role="alert">{{ $errors->first() }}</p>@endif

    <div class="facts">
        <div><b class="num">{{ $summary->total }}</b><span class="muted">talep</span></div>
        <div><b class="num">{{ (int) $summary->approved }}</b><span class="muted">onaylandı</span></div>
        <div><b class="num">{{ (int) $summary->rejected }}</b><span class="muted">reddedildi</span></div>
        <div><b class="num">{{ (int) $summary->waiting }}</b><span class="muted">bekliyor</span></div>
        <div><b class="num">{{ $duration($summary->avg_minutes) }}</b><span class="muted">ortalama karar süresi</span></div>
    </div>

    @foreach (['Departmanlara göre' => $byDepartment, 'Talep türüne göre' => $byType] as $heading => $rows)
        <section class="panel">
            <h2>{{ $heading }}</h2>
            <div class="table">
                <table>
                    <thead><tr><th>{{ $loop->first ? 'Departman' : 'Tür' }}</th><th class="num">Toplam</th><th class="num">Onay</th><th class="num">Ret</th><th class="num">Bekleyen</th><th class="num">Ort. karar</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td>{{ $row->name ?? App\Enums\RequestType::from($row->type)->label() }}</td>
                            <td class="num">{{ $row->total }}</td><td class="num">{{ $row->approved }}</td>
                            <td class="num">{{ $row->rejected }}</td><td class="num">{{ $row->waiting }}</td>
                            <td class="num">{{ $duration($row->avg_minutes) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted">Bu tarihlerde talep yok.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach

    @if ($byApprover->isNotEmpty())
        <section class="panel">
            <h2>Kararını zamanında verenler</h2>
            <div class="table">
                <table>
                    <thead><tr><th>Onaylayan</th><th class="num">Karar</th><th class="num">Zamanında</th><th class="num">Oran</th></tr></thead>
                    <tbody>
                    @foreach ($byApprover as $row)
                        <tr><td>{{ $row->name }}</td><td class="num">{{ $row->total }}</td><td class="num">{{ $row->on_time }}</td><td class="num">%{{ round($row->on_time / $row->total * 100) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if ($byMonth->isNotEmpty())
        <section class="panel">
            <h2>Aylara göre talep sayısı</h2>
            <table>
                <tbody>
                @foreach ($byMonth as $row)
                    <tr>
                        <td>{{ Illuminate\Support\Carbon::parse($row->month.'-01')->translatedFormat('F Y') }}</td>
                        <td class="bar-cell"><span class="bar" style="width: {{ round($row->total / $peak * 100) }}%"></span></td>
                        <td class="num">{{ $row->total }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endif
@endsection
