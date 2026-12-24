<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApiTokenController extends Controller
{
    public function index(Request $request): View
    {
        return view('auth.tokens', [
            'tokens' => ApiToken::where('user_id', $request->user()->id)->latest('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'days' => ['required', Rule::in(['30', '90', '365'])],
        ]);
        $plain = 'tlp_'.Str::random(48);

        ApiToken::create([
            'user_id' => $request->user()->id,
            'name' => $data['name'],
            'hash' => hash('sha256', $plain),
            'can_write' => $request->boolean('can_write'),
            'expires_at' => now()->addDays((int) $data['days']),
        ]);

        // Açık hali yalnızca bir kez, bir sonraki sayfada gösterilir.
        return redirect()->route('tokens.index')->with('plain_token', $plain);
    }

    public function destroy(Request $request, ApiToken $token): RedirectResponse
    {
        abort_unless($token->user_id === $request->user()->id, 403);
        $token->delete();

        return back()->with('status', 'Anahtar silindi. Bu anahtarı kullanan uygulamalar artık bağlanamaz.');
    }
}
