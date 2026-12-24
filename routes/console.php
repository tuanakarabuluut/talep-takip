<?php

use App\Enums\Role;
use App\Models\Department;
use App\Models\User;
use App\Services\ApprovalService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('talep:hatirlat', function (ApprovalService $approvals) {
    $count = $approvals->chaseOverdue();
    $this->info("{$count['reminded']} hatırlatma, {$count['escalated']} üst makama iletme.");
})->purpose('Süresi dolan onayları hatırlatır ve gerekirse sistem yöneticisine iletir');

Schedule::command('talep:hatirlat')->hourly()->withoutOverlapping();

// Örnek veri olmadan, gerçek kurulum için
Artisan::command('talep:kur', function () {
    $data = [
        'name' => $this->ask('Sistem yöneticisinin adı soyadı'),
        'email' => $this->ask('E-posta adresi'),
        'password' => $this->secret('Şifre (en az 8 karakter)'),
        'department' => $this->ask('İlk departmanın adı', 'Yönetim'),
    ];

    $check = Validator::make($data, [
        'name' => 'required|max:100', 'email' => 'required|email|unique:users', 'password' => 'required|min:8', 'department' => 'required',
    ]);

    if ($check->fails()) {
        $this->error($check->errors()->first());

        return 1;
    }

    User::create([
        'name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'role' => Role::Admin,
        'department_id' => Department::firstOrCreate(['name' => $data['department']])->id,
    ]);
    $this->info('Hazır. Bu hesapla giriş yapabilirsin.');
})->purpose('İlk sistem yöneticisini oluşturur');
