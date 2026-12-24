@extends('layouts.app')
@section('title', 'Resmî tatiller')
@section('content')
    @include('partials.settings-nav')
    <div class="head">
        <div>
            <h1>Resmî tatiller</h1>
            <p class="muted">İzin günlerinden ve karar sürelerinden düşülür. Açık taleplerin hesabı değişmez.</p>
        </div>
    </div>
    <div class="grid split">
        <div>
            @foreach ([now()->year, now()->year + 1] as $year)
                <section class="panel">
                    <h2>{{ $year }}</h2>
                    @if ($list = $years->get($year))
                        <ol class="flow plain">
                            @foreach ($list as $holiday)
                                <li>
                                    <div><b>{{ $holiday->name }}</b><div class="muted small">{{ $holiday->date->translatedFormat('j F, l') }}</div></div>
                                    <form class="mini" method="post" action="{{ route('holidays.destroy', $holiday) }}">@csrf @method('delete')<button aria-label="{{ $holiday->name }} tatilini sil">Sil</button></form>
                                </li>
                            @endforeach
                        </ol>
                    @else
                        <p class="muted">Henüz tatil eklenmedi.</p>
                    @endif
                    <form class="actions" method="post" action="{{ route('holidays.fixed') }}">
                        @csrf<input type="hidden" name="year" value="{{ $year }}">
                        <button class="btn plain">Sabit resmî tatilleri ekle</button>
                    </form>
                </section>
            @endforeach
        </div>
        <form class="panel" method="post" action="{{ route('holidays.store') }}">
            @csrf
            <h2>Tatil ekle</h2>
            <div class="field">
                <label for="name">Ad</label>
                <input id="name" name="name" value="{{ old('name') }}" maxlength="100" placeholder="Ramazan Bayramı" required>
                @error('name')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="date">İlk gün</label>
                <input id="date" name="date" type="date" value="{{ old('date') }}" required>
                @error('date')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="until">Son gün <span class="muted">(tek günse boş bırak)</span></label>
                <input id="until" name="until" type="date" value="{{ old('until') }}">
                @error('until')<p class="error">{{ $message }}</p>@enderror
            </div>
            <button class="btn">Ekle</button>
        </form>
    </div>
@endsection
