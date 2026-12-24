@if ($item->activeStep?->isOverdue())
    <span class="pill late">Süresi geçti</span>
@else
    <span class="pill {{ $item->status->value }}">{{ $item->status->label() }}</span>
@endif
