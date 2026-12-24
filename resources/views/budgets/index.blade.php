@extends('layouts.app')
@section('title', 'Bütçe')
@php
    $admin = auth()->user()->isAdmin();
    $tl = fn (float $value) => number_format($value, 0, ',', '.').' TL';
@endphp
@section('content')
    <div class="head">
        <div>
            <h1>Bütçe</h1>
            <p class="muted">Harcama, malzeme talebinin kesin onaylandığı aya yazılır. Bütçeyi aşan talep sistem yöneticisinin onayına gider.</p>
        </div>
        @if ($admin)
            <form method="post" action="{{ route('budgets.copy') }}">@csrf<input type="hidden" name="ay" value="{{ $month }}"><button class="btn plain">Önceki aydan kopyala</button></form>
        @endif
    </div>
    <form class="filters" method="get">
        <div><label for="ay">Ay</label><input id="ay" name="ay" type="month" value="{{ $month }}" required></div>
        <button class="btn plain">Göster</button>
    </form>
    @if ($errors->any())<p class="flash bad" role="alert">{{ $errors->first() }}</p>@endif

    <form class="panel" method="post" action="{{ route('budgets.update') }}">
        @csrf @method('put')
        <input type="hidden" name="ay" value="{{ $month }}">
        <h2>{{ Illuminate\Support\Carbon::createFromFormat('!Y-m', $month)->translatedFormat('F Y') }}</h2>
        <div class="table">
            <table>
                <thead><tr><th>Departman</th><th>Bütçe (TL)</th><th>Kullanım</th><th class="num">Harcanan</th><th class="num">Kalan</th><th class="num">Onay bekleyen</th></tr></thead>
                <tbody>
                @foreach ($rows as $row)
                    @php($percent = $row->limit > 0 ? round($row->spent / $row->limit * 100) : null)
                    <tr>
                        <td>{{ $row->name }}</td>
                        <td>
                            @if ($admin)
                                <input class="money" name="amounts[{{ $row->id }}]" type="number" min="0" step="0.01" value="{{ old('amounts.'.$row->id, $row->limit) }}" placeholder="Sınırsız" aria-label="{{ $row->name }} bütçesi">
                            @else
                                {{ $row->limit === null ? 'Sınırsız' : $tl($row->limit) }}
                            @endif
                        </td>
                        <td class="meter-cell">
                            @if ($percent !== null)
                                <span class="meter"><span class="{{ $percent > 100 ? 'over' : ($percent >= 80 ? 'near' : '') }}" style="width: {{ min(100, $percent) }}%"></span></span>
                                <span class="small num">%{{ $percent }}</span>
                            @endif
                        </td>
                        <td class="num">{{ $tl($row->spent) }}</td>
                        <td class="num">{{ $row->limit === null ? '–' : $tl($row->limit - $row->spent) }}</td>
                        <td class="num">{{ $tl($row->pending) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if ($admin)<div class="actions"><button class="btn">Bütçeleri kaydet</button></div>@endif
    </form>
@endsection
