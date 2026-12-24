@extends('layouts.app')
@section('title', 'Vekâlet')
@section('content')
    <div class="narrow">
        <div class="head">
            <div>
                <h1>Vekâlet</h1>
                <p class="muted">İzindeyken onaylarını senin yerine verecek kişiyi seç.</p>
            </div>
        </div>
        @if ($delegations->isNotEmpty())
            <section class="panel">
                <h2>Vekillerin</h2>
                <ol class="flow plain">
                    @foreach ($delegations as $item)
                        <li>
                            <div>
                                <b>{{ $item->delegate->name }}</b>
                                <div class="muted small">{{ $item->starts_on->translatedFormat('j F') }} – {{ $item->ends_on->translatedFormat('j F Y') }}</div>
                            </div>
                            <form class="mini" method="post" action="{{ route('delegations.destroy', $item) }}">@csrf @method('delete')<button>Kaldır</button></form>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
        <form class="panel" method="post" action="{{ route('delegations.store') }}">
            @csrf
            <h2>Vekil ata</h2>
            <div class="field">
                <label for="delegate_id">Kişi</label>
                <select id="delegate_id" name="delegate_id" required>
                    <option value="">Seç</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected((int) old('delegate_id') === $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
                @error('delegate_id')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="pair">
                @foreach (['starts_on' => 'İlk gün', 'ends_on' => 'Son gün'] as $name => $label)
                    <div class="field">
                        <label for="{{ $name }}">{{ $label }}</label>
                        <input id="{{ $name }}" name="{{ $name }}" type="date" min="{{ today()->toDateString() }}" value="{{ old($name) }}" required>
                        @error($name)<p class="error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
            <button class="btn">Vekil ata</button>
        </form>
    </div>
@endsection
