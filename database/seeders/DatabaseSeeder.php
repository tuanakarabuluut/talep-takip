<?php

namespace Database\Seeders;

use App\Enums\ApproverType;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\Role;
use App\Models\ApprovalRule;
use App\Models\Budget;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkRequest;
use App\Services\ApprovalService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Denemek için hayali bir şirket kurar. Gerçek kullanımda çalıştırılmamalı. */
class DatabaseSeeder extends Seeder
{
    private User $admin;

    public function run(ApprovalService $approvals): void
    {
        mt_srand(2026); // Her kurulumda aynı örnek veri oluşsun

        $departments = collect(['Yönetim', 'Üretim', 'Satış', 'Muhasebe'])
            ->mapWithKeys(fn ($name) => [$name => Department::firstOrCreate(['name' => $name])]);

        $people = [
            ['Selin Aksoy', 'admin@ornek.test', 'Yönetim', Role::Admin],
            ['Murat Demirel', 'yonetici@ornek.test', 'Üretim', Role::Manager],
            ['Elif Yaman', 'calisan@ornek.test', 'Üretim', Role::Employee],
            ['Kerem Uslu', 'kerem@ornek.test', 'Üretim', Role::Employee],
            ['Derya Koçak', 'derya@ornek.test', 'Satış', Role::Manager],
            ['Onur Şahin', 'onur@ornek.test', 'Satış', Role::Employee],
            ['Ceren Bulut', 'ceren@ornek.test', 'Satış', Role::Employee],
            ['Hakan Tuncel', 'hakan@ornek.test', 'Muhasebe', Role::Manager],
            ['Melis Ergin', 'melis@ornek.test', 'Muhasebe', Role::Employee],
        ];

        $users = collect($people)->map(fn ($p) => User::create([
            'name' => $p[0],
            'email' => $p[1],
            'department_id' => $departments[$p[2]]->id,
            'role' => $p[3],
            'password' => 'password',
        ]));

        $by = $users->keyBy('email');
        $this->admin = $by['admin@ornek.test'];
        $managers = $users->where('role', Role::Manager)->keyBy('department_id');
        $staff = $users->where('role', Role::Employee)->values();

        // Üç aşamalı örnek akış: yönetici → 5.000 TL üzerinde muhasebe → 10.000 TL üzerinde sistem yöneticisi
        ApprovalRule::where('type', 'material')->where('position', 2)->update(['position' => 3]);
        ApprovalRule::create([
            'type' => 'material', 'position' => 2, 'approver' => 'user',
            'user_id' => $by['hakan@ornek.test']->id, 'min_amount' => 5000, 'sla_hours' => 24,
        ]);

        $material = [
            ['Zımpara kâğıdı, 120 kum', 200, 1800], ['Akülü matkap', 2, 9400], ['Ofis sandalyesi', 4, 18600],
            ['Yazıcı toneri', 3, 4200], ['İş güvenliği eldiveni', 50, 2750], ['Fuar standı baskısı', 1, 24500],
            ['A4 kâğıt', 20, 3100], ['Vernik, 15 litre', 6, 13200],
        ];
        $it = [
            'Muhasebe programı açılmıyor', 'Yeni çalışan için e-posta hesabı', 'Depo bilgisayarı çok yavaş',
            'VPN erişimi', 'Yazıcı ağda görünmüyor', 'CRM için kullanıcı yetkisi', 'Ekran değişimi',
        ];
        $leaveTitles = ['Yaz tatili', 'Aile ziyareti', 'Taşınma', 'Kişisel işler'];

        $now = now();
        config(['requests.notify' => false]);

        // Geçmiş, gerçek onay motoru kullanılarak oluşturulur: saat geriye alınır, talepler işletilir.
        try {
            for ($i = 0; $i < 46; $i++) {
                $owner = $staff[$i % $staff->count()];
                $at = $now->copy()->subDays((int) (178 * (1 - $i / 46) ** 1.25))->setTime(mt_rand(8, 17), mt_rand(0, 59));
                Carbon::setTestNow($at = $at->min($now));
                $type = ['material', 'it', 'leave', 'it', 'material'][($i + intdiv($i, 5)) % 5];
                $data = ['type' => $type];

                if ($type === 'material') {
                    [$data['title'], $data['quantity'], $data['amount']] = $material[$i % count($material)];
                } elseif ($type === 'it') {
                    $data['title'] = $it[$i % count($it)];
                } else {
                    $start = $at->copy()->addDays(12)->startOfWeek();
                    $data += [
                        'title' => $leaveTitles[$i % count($leaveTitles)],
                        'start_date' => $start->toDateString(),
                        'end_date' => $start->copy()->addDays(mt_rand(0, 2))->toDateString(),
                    ];
                }

                $isOpen = $i >= 41;
                config(['requests.notify' => $isOpen]);

                try {
                    $item = $approvals->submit($owner, $data);
                } catch (ValidationException) {
                    continue; // çakışan örnek izin
                }

                if (! $isOpen) {
                    $this->decide($approvals, $item, $managers[$owner->department_id], $by['hakan@ornek.test'], $i % 9 === 4, $now);
                }
            }

            Carbon::setTestNow($now->copy()->subHours(5));
            $approvals->submit($by['yonetici@ornek.test'], [
                'type' => 'material', 'title' => 'Toz emme ünitesi', 'quantity' => 1, 'amount' => 42000,
                'description' => 'Mevcut ünite sık arıza veriyor. İki tedarikçiden teklif alındı.',
            ]);
        } finally {
            Carbon::setTestNow();
            config(['requests.notify' => true]);
        }

        $this->companyData($departments);
    }

    private function companyData(Collection $departments): void
    {
        foreach ([now()->year, now()->year + 1] as $year) {
            foreach (Holiday::FIXED as $day => $name) {
                Holiday::create(['date' => "{$year}-{$day}", 'name' => $name]);
            }
        }

        foreach (['Üretim' => 40000, 'Satış' => 35000, 'Muhasebe' => 15000] as $name => $amount) {
            foreach ([now()->startOfMonth()->subMonth(), now()] as $month) {
                Budget::create(['department_id' => $departments[$name]->id, 'month' => $month->format('Y-m'), 'amount' => $amount]);
            }
        }
    }

    private function decide(ApprovalService $approvals, WorkRequest $item, User $manager, User $accountant, bool $reject, Carbon $now): void
    {
        while ($item->status === RequestStatus::Pending) {
            $approver = match ($item->activeStep()->first()->approver) {
                ApproverType::Manager => $manager,
                ApproverType::User => $accountant,
                ApproverType::Admin => $this->admin,
            };
            Carbon::setTestNow(now()->addMinutes(mt_rand(40, 2600)));

            $item = $reject
                ? $approvals->reject($item, $approver, 'Bu ay için bütçe veya ekip planı uygun değil.')
                : $approvals->approve($item, $approver);
        }

        // Eski malzeme ve IT talepleri yerine getirilmiş olsun
        if ($item->status === RequestStatus::Approved && $item->type !== RequestType::Leave && now()->lt($now->copy()->subDays(45))) {
            Carbon::setTestNow(now()->addDays(2));
            $approvals->complete($item, $this->admin);
        }
    }
}
