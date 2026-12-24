@extends('layouts.app')
@section('title', 'Onay akışları')
@section('content')
    @include('partials.settings-nav')
    <div class="head">
        <div>
            <h1>Onay akışları</h1>
            <p class="muted">Değişiklikler yalnızca yeni taleplere uygulanır.</p>
        </div>
    </div>

    <div class="grid split">
        <div>
            @foreach (App\Enums\RequestType::cases() as $type)
                <section class="panel">
                    <h2>{{ $type->label() }}</h2>
                    <ol class="flow">
                        @forelse ($rules->get($type->value, []) as $rule)
                            <li>
                                <div>
                                    <b>{{ $rule->user?->name ?? $rule->approver->label() }}</b>
                                    <div class="muted small">
                                        {{ $rule->min_amount === null ? 'Her talepte' : number_format((float) $rule->min_amount, 0, ',', '.').' TL üzerinde' }} · süre {{ $rule->sla_hours }} saat
                                    </div>
                                </div>
                                <div class="mini">
                                    @unless ($loop->first)
                                        <form method="post" action="{{ route('rules.up', $rule) }}">@csrf<button aria-label="{{ $loop->iteration }}. adımı yukarı taşı">Yukarı</button></form>
                                    @endunless
                                    <form method="post" action="{{ route('rules.destroy', $rule) }}" onsubmit="return confirm('Bu adım silinsin mi?')">@csrf @method('delete')<button aria-label="{{ $loop->iteration }}. adımı sil">Sil</button></form>
                                </div>
                            </li>
                        @empty
                            <li class="muted">Adım yok. Talepler doğrudan sistem yöneticisine gider.</li>
                        @endforelse
                    </ol>
                </section>
            @endforeach
        </div>

        <form class="panel" method="post" action="{{ route('rules.store') }}">
            @csrf
            <h2>Adım ekle</h2>
            <div class="field">
                <label for="type">Talep türü</label>
                <select id="type" name="type">
                    @foreach (App\Enums\RequestType::cases() as $case)
                        <option value="{{ $case->value }}" @selected(old('type', 'material') === $case->value)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="approver">Onaylayacak</label>
                <select id="approver" name="approver">
                    @foreach (App\Enums\ApproverType::cases() as $case)
                        <option value="{{ $case->value }}" @selected(old('approver') === $case->value)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field" data-when="approver=user">
                <label for="user_id">Kişi</label>
                <select id="user_id" name="user_id">
                    <option value="">Seç</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected((int) old('user_id') === $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
                @error('user_id')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field" data-when="type=material">
                <label for="min_amount">Yalnızca şu tutarın üzerinde (TL)</label>
                <input id="min_amount" name="min_amount" type="number" min="0" step="0.01" value="{{ old('min_amount') }}" placeholder="Boş: her talepte">
                @error('min_amount')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="sla_hours">Karar süresi (saat)</label>
                <input id="sla_hours" name="sla_hours" type="number" min="1" max="720" value="{{ old('sla_hours', 24) }}" required>
                <p class="muted small">Hafta sonu ve resmî tatiller sayılmaz.</p>
                @error('sla_hours')<p class="error">{{ $message }}</p>@enderror
            </div>
            <button class="btn">Ekle</button>
        </form>
    </div>
    <script>
        // İlgisiz alanları gizle
        const sync = () => document.querySelectorAll('[data-when]').forEach((box) => {
            const [name, value] = box.dataset.when.split('=');
            box.hidden = document.getElementById(name).value !== value;
        });
        document.querySelectorAll('#type, #approver').forEach((el) => el.addEventListener('change', sync));
        sync();
    </script>
@endsection
