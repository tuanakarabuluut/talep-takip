<ul class="rows">
    @foreach ($items as $item)
        <li>
            <a href="{{ route('requests.show', $item) }}">
                <span>
                    <b>{{ $item->title }}</b>
                    <span class="muted small">{{ $item->user->name }} · {{ $item->type->label() }} · {{ $item->created_at->translatedFormat('j F') }}</span>
                </span>
                @include('partials.status')
            </a>
        </li>
    @endforeach
</ul>
