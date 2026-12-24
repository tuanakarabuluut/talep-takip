@extends('layouts.app')
@section('title', 'API anahtarları')
@section('content')
    <div class="narrow">
        <div class="head">
            <div>
                <h1>API anahtarları</h1>
                <p class="muted">Başka bir programın taleplere senin yetkilerinle erişmesini sağlar.</p>
            </div>
        </div>
        @if (session('plain_token'))
            <section class="panel">
                <h2>Yeni anahtarın</h2>
                <p>Şimdi kopyala, bir daha gösterilmeyecek.</p>
                <code class="token">{{ session('plain_token') }}</code>
            </section>
        @endif
        @if ($tokens->isNotEmpty())
            <section class="panel">
                <h2>Kayıtlı anahtarlar</h2>
                <ol class="flow plain">
                    @foreach ($tokens as $token)
                        <li>
                            <div>
                                <b>{{ $token->name }}</b>
                                <div class="muted small">
                                    {{ $token->can_write ? 'Okuma ve yazma' : 'Yalnızca okuma' }} ·
                                    {{ $token->expires_at->isPast() ? 'süresi doldu' : 'son gün '.$token->expires_at->translatedFormat('j F Y') }} ·
                                    {{ $token->last_used_at ? 'son kullanım '.$token->last_used_at->diffForHumans() : 'hiç kullanılmadı' }}
                                </div>
                            </div>
                            <form class="mini" method="post" action="{{ route('tokens.destroy', $token) }}" onsubmit="return confirm('Anahtar silinsin mi?')">@csrf @method('delete')<button aria-label="{{ $token->name }} anahtarını sil">Sil</button></form>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
        <form class="panel" method="post" action="{{ route('tokens.store') }}">
            @csrf
            <h2>Anahtar oluştur</h2>
            <div class="pair">
                <div class="field">
                    <label for="name">Nerede kullanılacak?</label>
                    <input id="name" name="name" maxlength="60" value="{{ old('name') }}" placeholder="Muhasebe programı" required>
                    @error('name')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="days">Geçerlilik</label>
                    <select id="days" name="days"><option value="30">30 gün</option><option value="90">90 gün</option><option value="365">1 yıl</option></select>
                </div>
            </div>
            <label class="field check"><input type="checkbox" name="can_write" value="1"> Talep açabilsin ve karar verebilsin</label>
            <button class="btn">Oluştur</button>
        </form>
    </div>
@endsection
