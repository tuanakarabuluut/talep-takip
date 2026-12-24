@extends('layouts.app')
@section('title', $item->code())
@php
    use App\Enums\RequestStatus as S;
    use App\Enums\RequestType as T;

    use App\Enums\StepStatus;

    // Talebin geçtiği ve geçeceği adımlar: [etiket, sınıf, alt satır]
    $steps = [['Açıldı', 'done', $item->created_at->translatedFormat('j M H:i')]];
    foreach ($item->steps->where('status', '!=', StepStatus::Skipped) as $step) {
        $steps[] = [$step->label(), match ($step->status) {
            StepStatus::Approved => 'done',
            StepStatus::Rejected => 'stop',
            StepStatus::Active => 'now',
            default => '',
        }, match (true) {
            $step->decided_at !== null => $step->decided_at->translatedFormat('j M H:i'),
            $step->isOverdue() => 'Süresi '.$step->due_at->translatedFormat('j M H:i').' idi',
            $step->due_at !== null && $step->status === StepStatus::Active => 'Son: '.$step->due_at->translatedFormat('j M H:i'),
            default => $step->sla_hours.' saat',
        }];
    }
    if ($item->status === S::Cancelled) {
        $steps[] = ['İptal edildi', 'stop', ''];
    } elseif ($item->status !== S::Rejected) {
        $steps[] = ['Onaylandı', $item->status === S::Pending ? '' : 'done', ''];
        if ($item->type !== T::Leave) {
            $steps[] = ['Tamamlandı', $item->status === S::Completed ? 'done' : '', ''];
        }
    }
    $principal = app(App\Services\ApproverResolver::class)->principalFor(auth()->user(), $item);
@endphp
@section('content')
    <div class="head">
        <div>
            <p class="muted num">{{ $item->code() }}</p>
            <h1>{{ $item->title }}</h1>
        </div>
        @include('partials.status')
    </div>

    <ol class="route" aria-label="Talebin aşamaları">
        @foreach ($steps as [$label, $class, $when])
            <li class="{{ $class }}" @if ($class === 'now') aria-current="step" @endif>{{ $label }}@if ($when)<span class="muted small num">{{ $when }}</span>@endif</li>
        @endforeach
    </ol>

    <div class="grid split">
        <div>
            <section class="panel">
                <h2>Talep bilgileri</h2>
                <dl class="info">
                    <dt>Açan</dt><dd>{{ $item->user->name }}, {{ $item->department->name }}</dd>
                    <dt>Tür</dt><dd>{{ $item->type->label() }}</dd>
                    <dt>Açılış</dt><dd>{{ $item->created_at->translatedFormat('j F Y, H:i') }}</dd>
                    @if ($item->type === T::Leave)
                        <dt>Tarihler</dt><dd>{{ $item->start_date->translatedFormat('j F') }} – {{ $item->end_date->translatedFormat('j F Y') }}</dd>
                        <dt>Süre</dt><dd>{{ $item->leave_days }} iş günü</dd>
                    @elseif ($item->type === T::Material)
                        <dt>Adet</dt><dd>{{ number_format($item->quantity, 0, ',', '.') }}</dd>
                        <dt>Tahmini toplam</dt><dd>{{ number_format((float) $item->amount, 2, ',', '.') }} TL</dd>
                    @endif
                    @if ($item->description)
                        <dt>Açıklama</dt><dd>{{ $item->description }}</dd>
                    @endif
                    @if ($item->attachments->isNotEmpty())
                        <dt>Dosyalar</dt>
                        <dd>@foreach ($item->attachments as $file)<a href="{{ route('attachments.show', $file) }}">{{ $file->name }}</a> <span class="muted small">{{ Number::fileSize($file->size) }}</span>@if (! $loop->last)<br>@endif @endforeach</dd>
                    @endif
                </dl>
                @can('cancel', $item)
                    <form class="actions" method="post" action="{{ route('requests.cancel', $item) }}" onsubmit="return confirm('Talep iptal edilsin mi?')">
                        @csrf<button class="btn danger">{{ $item->status === S::Approved ? 'İzinden vazgeç' : 'Talebi iptal et' }}</button>
                    </form>
                @endcan
                @can('complete', $item)
                    <form class="actions" method="post" action="{{ route('requests.complete', $item) }}">
                        @csrf<button class="btn">Tamamlandı olarak işaretle</button>
                    </form>
                @endcan
            </section>

            @can('decide', $item)
                <section class="panel">
                    <h2>Kararın</h2>
                    @if ($budget)
                        <p @class(['note', 'bad' => $budget->exceeds])>
                            {{ $item->department->name }} bütçesi bu ay {{ number_format($budget->limit, 0, ',', '.') }} TL, harcanan {{ number_format($budget->spent, 0, ',', '.') }} TL.
                            @if ($budget->exceeds)
                                <b>Bu talep bütçeyi {{ number_format($budget->after - $budget->limit, 0, ',', '.') }} TL aşıyor.</b>
                                @unless (auth()->user()->isAdmin()) Onaylarsan son karar sistem yöneticisinde olacak. @endunless
                            @else
                                Onaylanırsa {{ number_format($budget->limit - $budget->after, 0, ',', '.') }} TL kalır.
                            @endif
                        </p>
                    @endif
                    <form method="post" action="{{ route('requests.approve', $item) }}">
                        @csrf
                        <label class="small" for="note">Not (reddederken zorunlu)</label>
                        <textarea id="note" name="note" maxlength="500">{{ old('note') }}</textarea>
                        @error('note')<p class="error" role="alert">{{ $message }}</p>@enderror
                        @if ($principal && $principal->isNot(auth()->user()))
                            <p class="muted small">{{ $principal->name }} adına, vekil olarak karar veriyorsun.</p>
                        @endif
                        <div class="actions">
                            <button class="btn">Onayla</button>
                            <button class="btn danger" formaction="{{ route('requests.reject', $item) }}">Reddet</button>
                        </div>
                    </form>
                </section>
            @endcan
        </div>

        <section class="panel">
            <h2>Geçmiş</h2>
            <ol class="log">
                @foreach ($item->events as $event)
                    <li>
                        <b>{{ $event->user->name }}</b>@if ($event->principal)<span class="muted">, {{ $event->principal->name }} yerine</span>@endif<br>{{ $event->label() }}
                        <div class="muted small">{{ $event->created_at->translatedFormat('j F Y, H:i') }}</div>
                        @if ($event->note)<q>{{ $event->note }}</q>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
@endsection
