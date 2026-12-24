<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Models\WorkRequest;
use App\Services\ApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Yetki kontrolü ApprovalService içinde, talep kilitliyken yapılır. */
class DecisionController extends Controller
{
    public function __construct(private ApprovalService $approvals) {}

    public function approve(Request $request, WorkRequest $workRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $item = $this->approvals->approve($workRequest, $request->user(), $data['note'] ?? null);

        return $this->back($item, $item->status === RequestStatus::Pending
            ? 'Onayladın. Talep sonraki adıma geçti.'
            : 'Talep onaylandı.');
    }

    public function reject(Request $request, WorkRequest $workRequest): RedirectResponse
    {
        $data = $request->validate(
            ['note' => ['required', 'string', 'max:500']],
            ['note.required' => 'Reddetmek için gerekçe yazmalısın.'],
        );

        return $this->back($this->approvals->reject($workRequest, $request->user(), $data['note']), 'Talep reddedildi.');
    }

    public function cancel(Request $request, WorkRequest $workRequest): RedirectResponse
    {
        return $this->back($this->approvals->cancel($workRequest, $request->user()), 'Talep iptal edildi.');
    }

    public function complete(Request $request, WorkRequest $workRequest): RedirectResponse
    {
        return $this->back($this->approvals->complete($workRequest, $request->user()), 'Talep tamamlandı.');
    }

    private function back(WorkRequest $item, string $message): RedirectResponse
    {
        return redirect()->route('requests.show', $item)->with('status', $message);
    }
}
