<?php

namespace App\Services;

use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** İş günü hesabı. Hafta sonları ve resmî tatiller iş günü sayılmaz. */
class WorkClock
{
    /** İki tarih arasındaki (ikisi de dahil) iş günü sayısı */
    public function workingDays(CarbonInterface $start, CarbonInterface $end): int
    {
        $holidays = $this->holidays($start, $end);
        $count = 0;

        for ($day = $start->toImmutable()->startOfDay(); $day <= $end; $day = $day->addDay()) {
            $count += $this->isWorkday($day, $holidays) ? 1 : 0;
        }

        return $count;
    }

    /** Tatilleri atlayarak saat ekler. Cuma 15:00 + 24 saat = Pazartesi 15:00. */
    public function addHours(CarbonInterface $from, int $hours): CarbonImmutable
    {
        $time = $from->toImmutable();
        $holidays = $this->holidays($time, $time->addDays(intdiv($hours, 24) * 3 + 60));

        if (! $this->isWorkday($time, $holidays)) {
            $time = $this->nextWorkday($time, $holidays)->startOfDay();
        }

        for ($i = 0; $i < intdiv($hours, 24); $i++) {
            $time = $this->nextWorkday($time, $holidays);
        }

        $end = $time->addHours($hours % 24);

        return $this->isWorkday($end, $holidays) ? $end : $this->nextWorkday($end, $holidays);
    }

    /** @param array<string, true> $holidays */
    private function nextWorkday(CarbonImmutable $day, array $holidays): CarbonImmutable
    {
        do {
            $day = $day->addDay();
        } while (! $this->isWorkday($day, $holidays));

        return $day;
    }

    /** @param array<string, true> $holidays */
    private function isWorkday(CarbonImmutable $day, array $holidays): bool
    {
        return $day->isWeekday() && ! isset($holidays[$day->toDateString()]);
    }

    /** @return array<string, true> tarih => true */
    private function holidays(CarbonInterface $from, CarbonInterface $to): array
    {
        return Holiday::query()
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->get()
            ->mapWithKeys(fn (Holiday $holiday) => [$holiday->date->toDateString() => true])
            ->all();
    }
}
