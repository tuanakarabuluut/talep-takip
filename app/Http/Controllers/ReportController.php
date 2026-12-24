<?php

namespace App\Http\Controllers;

use App\Models\WorkRequest;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /** Tek satırda toplam, onay, ret ve ortalama karar süresi */
    private const SUMMARY = "
        COUNT(*) AS total,
        SUM(CASE WHEN r.status IN ('approved', 'completed') THEN 1 ELSE 0 END) AS approved,
        SUM(CASE WHEN r.status = 'rejected' THEN 1 ELSE 0 END) AS rejected,
        SUM(CASE WHEN r.status IN ('pending') THEN 1 ELSE 0 END) AS waiting,
        AVG(r.decision_minutes) AS avg_minutes
    ";

    public function index(Request $request): View
    {
        [$from, $to] = $this->range($request);

        return view('reports.index', [
            'from' => $from,
            'to' => $to,
            'summary' => $this->base($request)->selectRaw(self::SUMMARY)->first(),
            'byDepartment' => $this->base($request)
                ->join('departments AS d', 'd.id', '=', 'r.department_id')
                ->selectRaw('d.name, '.self::SUMMARY)
                ->groupBy('d.id', 'd.name')
                ->orderByDesc('total')->orderBy('d.name')
                ->get(),
            'byType' => $this->base($request)
                ->selectRaw('r.type, '.self::SUMMARY)
                ->groupBy('r.type')
                ->orderByDesc('total')
                ->get(),
            // Kim kararlarını zamanında veriyor?
            'byApprover' => $this->base($request)
                ->join('request_steps AS s', 's.work_request_id', '=', 'r.id')
                ->join('users AS u', 'u.id', '=', 's.decided_by')
                ->selectRaw('u.name, COUNT(*) AS total, SUM(CASE WHEN s.decided_at <= s.due_at THEN 1 ELSE 0 END) AS on_time')
                ->groupBy('u.id', 'u.name')
                ->orderByDesc('total')->orderBy('u.name')
                ->get(),
            'byMonth' => $this->base($request)
                ->selectRaw('SUBSTR(r.created_at, 1, 7) AS month, COUNT(*) AS total')
                ->groupByRaw('SUBSTR(r.created_at, 1, 7)')
                ->orderBy('month')
                ->get(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);

        $query = WorkRequest::query()
            ->when(! $request->user()->isAdmin(), fn ($q) => $q->where('department_id', $request->user()->department_id))
            ->with(['user', 'department'])
            ->whereBetween('created_at', [$from, $to]);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel Türkçe karakterleri doğru göstersin
            $write = fn (array $row) => fputcsv($out, array_map($this->safeCell(...), $row), ';', '"', '');

            $write(['No', 'Tarih', 'Çalışan', 'Departman', 'Tür', 'Başlık', 'Durum', 'İş günü', 'Adet', 'Tutar (TL)']);

            foreach ($query->lazyById(200) as $item) {
                $write([
                    $item->code(),
                    $item->created_at->format('d.m.Y H:i'),
                    $item->user->name,
                    $item->department->name,
                    $item->type->label(),
                    $item->title,
                    $item->status->label(),
                    $item->leave_days,
                    $item->quantity,
                    $item->amount === null ? null : number_format((float) $item->amount, 2, ',', ''),
                ]);
            }

            fclose($out);
        }, "talepler-{$from->format('Ymd')}-{$to->format('Ymd')}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Yönetici yalnızca kendi departmanını, sistem yöneticisi herkesi görür. */
    private function base(Request $request): Builder
    {
        $user = $request->user();

        return DB::table('work_requests AS r')
            ->whereBetween('r.created_at', $this->range($request))
            ->when(! $user->isAdmin(), fn (Builder $q) => $q->where('r.department_id', $user->department_id));
    }

    /** @return array{Carbon, Carbon} */
    private function range(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);

        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : now()->endOfDay();
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : $to->copy()->startOfMonth()->subMonths(5);

        return [$from, $to];
    }

    /** "=" gibi karakterlerle başlayan metinleri Excel'in formül olarak çalıştırmasını engeller. */
    private function safeCell(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
