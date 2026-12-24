<?php

namespace App\Http\Controllers;

use App\Enums\ApproverType;
use App\Enums\RequestType;
use App\Models\ApprovalRule;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApprovalRuleController extends Controller
{
    public function index(): View
    {
        return view('rules.index', [
            'rules' => ApprovalRule::with('user')->orderBy('position')->orderBy('id')->get()
                ->groupBy(fn (ApprovalRule $rule) => $rule->type->value),
            'users' => User::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::enum(RequestType::class)],
            'approver' => ['required', Rule::enum(ApproverType::class)],
            'user_id' => ['nullable', 'required_if:approver,user', Rule::exists('users', 'id')->where('is_active', true)],
            'min_amount' => ['nullable', 'numeric', 'between:0,9999999', 'decimal:0,2'],
            'sla_hours' => ['required', 'integer', 'between:1,720'],
        ]);

        // Anlamsız alanlar kaydedilmesin
        if ($data['approver'] !== ApproverType::User->value) {
            $data['user_id'] = null;
        }
        if ($data['type'] !== RequestType::Material->value) {
            $data['min_amount'] = null;
        }

        ApprovalRule::create([
            ...$data,
            'position' => (int) ApprovalRule::where('type', $data['type'])->max('position') + 1,
        ]);

        return back()->with('status', 'Adım eklendi. Yeni açılan taleplerde geçerli olacak.');
    }

    /** Adımı bir üsttekiyle yer değiştirir. */
    public function moveUp(ApprovalRule $rule): RedirectResponse
    {
        DB::transaction(function () use ($rule) {
            $above = ApprovalRule::where('type', $rule->type)
                ->where('position', '<', $rule->position)
                ->orderByDesc('position')->lockForUpdate()->first();

            if ($above) {
                [$from, $to] = [$rule->position, $above->position];
                $above->update(['position' => $from]);
                $rule->update(['position' => $to]);
            }
        });

        return back()->with('status', 'Sıra değiştirildi.');
    }

    public function destroy(ApprovalRule $rule): RedirectResponse
    {
        $rule->delete();

        return back()->with('status', 'Adım silindi. Açık taleplerin akışı değişmedi.');
    }
}
