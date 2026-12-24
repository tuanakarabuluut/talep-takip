<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Http\Requests\StoreWorkRequest;
use App\Models\WorkRequest;
use App\Services\ApprovalService;
use App\Services\BudgetService;
use App\Services\LeaveService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class WorkRequestController extends Controller
{
    public function index(Request $request): View
    {
        $status = RequestStatus::tryFrom($request->string('durum')->toString());
        $type = RequestType::tryFrom($request->string('tur')->toString());
        $search = $request->string('ara')->trim()->limit(100, '')->toString();
        $awaiting = $request->boolean('bekleyen');

        $items = WorkRequest::query()
            ->visibleTo($request->user())
            ->with(['user', 'department', 'activeStep'])
            ->when($awaiting, fn (Builder $q) => $q->awaiting($request->user()))
            ->when($status, fn (Builder $q) => $q->where('status', $status))
            ->when($type, fn (Builder $q) => $q->where('type', $type))
            ->when($search !== '', fn (Builder $q) => $this->search($q, $search))
            ->latest()->latest('id')
            ->paginate(12)
            ->withQueryString();

        return view('requests.index', compact('items', 'status', 'type', 'search', 'awaiting'));
    }

    public function create(Request $request, LeaveService $leave): View
    {
        Gate::authorize('create', WorkRequest::class);

        return view('requests.create', [
            'leaveLeft' => $leave->remainingDays($request->user(), now()->year),
        ]);
    }

    public function store(StoreWorkRequest $request, ApprovalService $approvals): RedirectResponse
    {
        $item = $approvals->submit(
            $request->user(), $request->safe()->except('files'), $request->file('files', []),
        );

        return redirect()->route('requests.show', $item)->with('status', 'Talebin gönderildi.');
    }

    public function show(WorkRequest $workRequest, BudgetService $budgets): View
    {
        Gate::authorize('view', $workRequest);

        return view('requests.show', [
            'budget' => $workRequest->status === RequestStatus::Pending ? $budgets->impact($workRequest) : null,
            'item' => $workRequest->load(['user', 'department', 'events.user', 'events.principal', 'steps.user', 'activeStep', 'attachments']),
        ]);
    }

    /** Başlıkta, talep sahibinin adında veya TLP-0012 biçimindeki numarada arar. */
    private function search(Builder $query, string $term): void
    {
        $query->where(function (Builder $q) use ($term) {
            $q->whereLike('title', "%{$term}%")
                ->orWhereHas('user', fn (Builder $u) => $u->whereLike('name', "%{$term}%"));

            if (preg_match('/^(?:TLP-)?0*(\d{1,9})$/i', $term, $match)) {
                $q->orWhere('work_requests.id', (int) $match[1]);
            }
        });
    }
}
