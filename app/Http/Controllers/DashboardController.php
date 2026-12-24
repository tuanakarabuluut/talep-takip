<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Models\WorkRequest;
use App\Services\LeaveService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, LeaveService $leave): View
    {
        $user = $request->user();

        return view('dashboard', [
            'awaiting' => WorkRequest::query()->awaiting($user)->with(['user', 'activeStep'])->oldest()->limit(6)->get(),
            'recent' => WorkRequest::query()->visibleTo($user)
                ->when($user->role === Role::Employee, fn ($q) => $q->where('user_id', $user->id))
                ->with(['user', 'activeStep'])->latest()->latest('id')->limit(6)->get(),
            'openCount' => $user->workRequests()->where('status', RequestStatus::Pending)->count(),
            'overdue' => WorkRequest::query()->awaiting($user)
                ->whereHas('activeStep', fn ($q) => $q->where('due_at', '<', now()))->count(),
            'toComplete' => $user->isAdmin()
                ? WorkRequest::query()->where('status', RequestStatus::Approved)->where('type', '!=', 'leave')->count()
                : 0,
            'leaveLeft' => $leave->remainingDays($user, now()->year),
        ]);
    }
}
