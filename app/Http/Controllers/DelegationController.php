<?php

namespace App\Http\Controllers;

use App\Models\Delegation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DelegationController extends Controller
{
    public function index(Request $request): View
    {
        return view('delegations.index', [
            'delegations' => Delegation::with('delegate')
                ->where('user_id', $request->user()->id)
                ->whereDate('ends_on', '>=', today())
                ->orderBy('starts_on')->get(),
            'users' => User::where('is_active', true)->whereKeyNot($request->user()->id)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'delegate_id' => ['required', Rule::exists('users', 'id')->where('is_active', true), Rule::notIn([$user->id])],
            'starts_on' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'ends_on' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ]);

        $overlaps = Delegation::where('user_id', $user->id)
            ->whereDate('starts_on', '<=', $data['ends_on'])
            ->whereDate('ends_on', '>=', $data['starts_on'])
            ->exists();

        if ($overlaps) {
            throw ValidationException::withMessages(['starts_on' => 'Bu tarihlerde zaten bir vekilin var.']);
        }

        Delegation::create([...$data, 'user_id' => $user->id]);

        return back()->with('status', 'Vekil atandı.');
    }

    public function destroy(Request $request, Delegation $delegation): RedirectResponse
    {
        abort_unless($delegation->user_id === $request->user()->id, 403);
        $delegation->delete();

        return back()->with('status', 'Vekâlet kaldırıldı.');
    }
}
