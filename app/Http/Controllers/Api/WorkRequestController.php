<?php

namespace App\Http\Controllers\Api;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWorkRequest;
use App\Http\Resources\WorkRequestResource;
use App\Models\WorkRequest;
use App\Services\ApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Web ekranlarıyla aynı servis ve yetki kurallarını kullanır, yalnızca yanıt JSON'dur. */
class WorkRequestController extends Controller
{
    private const RELATIONS = ['user', 'department', 'steps.user', 'activeStep'];

    public function __construct(private ApprovalService $approvals) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::enum(RequestStatus::class)],
            'type' => ['nullable', Rule::enum(RequestType::class)],
            'awaiting_me' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        return WorkRequestResource::collection(
            WorkRequest::query()
                ->visibleTo($request->user())
                ->with(self::RELATIONS)
                ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                ->when($data['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
                ->when($request->boolean('awaiting_me'), fn ($q) => $q->awaiting($request->user()))
                ->latest('id')
                ->paginate($data['per_page'] ?? 20)
                ->withQueryString()
        );
    }

    public function show(WorkRequest $workRequest): WorkRequestResource
    {
        Gate::authorize('view', $workRequest);

        return $this->resource($workRequest);
    }

    public function store(StoreWorkRequest $request): JsonResponse
    {
        $item = $this->approvals->submit($request->user(), $request->safe()->except('files'), $request->file('files', []));

        return $this->resource($item)->response()->setStatusCode(201);
    }

    public function approve(Request $request, WorkRequest $workRequest): WorkRequestResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return $this->resource($this->approvals->approve($workRequest, $request->user(), $data['note'] ?? null));
    }

    public function reject(Request $request, WorkRequest $workRequest): WorkRequestResource
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        return $this->resource($this->approvals->reject($workRequest, $request->user(), $data['note']));
    }

    private function resource(WorkRequest $item): WorkRequestResource
    {
        return new WorkRequestResource($item->load(self::RELATIONS));
    }
}
