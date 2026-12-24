<?php

namespace App\Http\Controllers;

use App\Models\Holiday;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class HolidayController extends Controller
{
    public function index(): View
    {
        return view('settings.holidays', [
            'years' => Holiday::orderBy('date')->whereYear('date', '>=', now()->year)->get()->groupBy(fn ($h) => $h->date->year),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'date' => ['bail', 'required', 'date_format:Y-m-d'],
            'until' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
        ]);

        // Bayramlar birkaç gün sürebilir
        $day = Carbon::parse($data['date']);
        $until = Carbon::parse($data['until'] ?? $data['date']);

        if ($day->diffInDays($until) > 14) {
            return back()->withInput()->withErrors(['until' => 'Bir tatil en fazla 15 gün olabilir.']);
        }

        for (; $day <= $until; $day->addDay()) {
            $this->add($day->toDateString(), $data['name']);
        }

        return back()->with('status', 'Tatil eklendi.');
    }

    public function storeFixed(Request $request): RedirectResponse
    {
        $year = $request->validate(['year' => ['required', 'integer', 'between:2020,2100']])['year'];

        foreach (Holiday::FIXED as $day => $name) {
            $this->add("{$year}-{$day}", $name);
        }

        return back()->with('status', "{$year} için sabit resmî tatiller eklendi. Dinî bayramları ayrıca ekle.");
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back()->with('status', 'Tatil silindi.');
    }

    private function add(string $date, string $name): void
    {
        if (! Holiday::whereDate('date', $date)->exists()) {
            Holiday::create(['date' => $date, 'name' => $name]);
        }
    }
}
