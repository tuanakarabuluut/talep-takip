@extends('layouts.app')
@section('title', 'Yeni talep')
@section('content')
    <div class="narrow">
        <div class="head"><h1>Yeni talep</h1></div>
        <form class="panel" method="post" action="{{ route('requests.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="field" role="radiogroup" aria-labelledby="type-label">
                <span class="label" id="type-label">Ne istiyorsun?</span>
                <div class="types">
                    @foreach (App\Enums\RequestType::cases() as $case)
                        <label>
                            <input type="radio" name="type" value="{{ $case->value }}" @checked(old('type', 'leave') === $case->value)>
                            <b>{{ $case->label() }}</b><span class="muted small">{{ $case->hint() }}</span>
                        </label>
                    @endforeach
                </div>
                @error('type')<p class="error">{{ $message }}</p>@enderror
            </div>

            <div class="field">
                <label for="title">Başlık</label>
                <input id="title" name="title" value="{{ old('title') }}" maxlength="120" required>
                @error('title')<p class="error">{{ $message }}</p>@enderror
            </div>

            <fieldset data-for="leave" style="border:0;padding:0;margin:0">
                <div class="pair">
                    <div class="field">
                        <label for="start_date">İlk izin günü</label>
                        <input id="start_date" name="start_date" type="date" min="{{ now()->toDateString() }}" value="{{ old('start_date') }}" required>
                        @error('start_date')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="end_date">Son izin günü</label>
                        <input id="end_date" name="end_date" type="date" min="{{ now()->toDateString() }}" value="{{ old('end_date') }}" required>
                        @error('end_date')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <p class="muted small field">{{ now()->year }} için kalan hakkın: {{ $leaveLeft }} iş günü. Hafta sonları ve resmî tatiller sayılmaz.</p>
            </fieldset>

            <fieldset data-for="material" style="border:0;padding:0;margin:0">
                <div class="pair">
                    <div class="field">
                        <label for="quantity">Adet</label>
                        <input id="quantity" name="quantity" type="number" min="1" max="10000" value="{{ old('quantity', 1) }}" required>
                        @error('quantity')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="amount">Tahmini toplam (TL)</label>
                        <input id="amount" name="amount" type="number" min="0" max="9999999" step="0.01" value="{{ old('amount') }}" required>
                        @error('amount')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <p class="muted small field">Yüksek tutarlı talepler ek onaydan geçebilir.</p>
            </fieldset>

            <div class="field">
                <label for="description">Açıklama <span class="muted">(isteğe bağlı)</span></label>
                <textarea id="description" name="description" maxlength="2000">{{ old('description') }}</textarea>
                @error('description')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="files">Dosyalar <span class="muted">(isteğe bağlı)</span></label>
                <input id="files" name="files[]" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx">
                <p class="muted small">En fazla 5 dosya, her biri 5 MB. PDF, resim, Word veya Excel.</p>
                @foreach ($errors->get('files*') as $messages)<p class="error">{{ is_array($messages) ? $messages[0] : $messages }}</p>@endforeach
            </div>
            <div class="actions">
                <button class="btn">Talebi gönder</button>
                <a class="btn plain" href="{{ route('requests.index') }}">Vazgeç</a>
            </div>
        </form>
    </div>
    <script>
        // Yalnızca seçili türün alanlarını göster. Kapalı fieldset sunucuya gönderilmez.
        const radios = document.querySelectorAll('input[name=type]');
        const sync = () => {
            const type = document.querySelector('input[name=type]:checked')?.value;
            document.querySelectorAll('fieldset[data-for]').forEach((set) => {
                set.disabled = set.hidden = set.dataset.for !== type;
            });
        };
        radios.forEach((radio) => radio.addEventListener('change', sync));
        sync();
    </script>
@endsection
