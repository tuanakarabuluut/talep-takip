<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Excel'den kopyalanan ya da CSV olarak kaydedilen çalışan listesini okur, denetler ve ekler. */
class UserImporter
{
    public const COLUMNS = ['Ad soyad', 'E-posta', 'Departman', 'Rol', 'Yıllık izin'];

    public const MAX_ROWS = 500;

    /** Türkçe Excel'in eski biçimde (Windows-1254) kaydettiği dosyaları da okur. */
    public function toUtf8(string $text): string
    {
        $text = mb_check_encoding($text, 'UTF-8') ? $text : iconv('CP1254', 'UTF-8//IGNORE', $text);

        return preg_replace('/^\x{FEFF}/u', '', $text);
    }

    /**
     * Her satırı alanlarına ayırır ve hatalarını yazar.
     *
     * @return Collection<int, array{line: int, cells: list<string>, data: array<string, mixed>, errors: list<string>}>
     */
    public function parse(string $text): Collection
    {
        $departments = Department::all()->mapWithKeys(fn ($d) => [$this->key($d->name) => $d->id]);
        $roles = collect(Role::cases())->mapWithKeys(fn (Role $role) => [$this->key($role->label()) => $role]);
        $roles['yönetici'] = Role::Manager;

        $lines = collect(preg_split('/\R/u', $text))->map(fn ($line) => trim($line, " \r\n"));
        $first = $lines->first(fn ($line) => trim($line) !== '', '');
        $separator = collect(["\t", ';', ','])->first(fn ($s) => str_contains($first, $s), ';');

        $rows = $lines
            ->map(fn ($line, $i) => ['line' => $i + 1, 'cells' => array_map('trim', str_getcsv($line, $separator, '"', ''))])
            ->filter(fn ($row) => implode('', $row['cells']) !== '')
            // Başlık satırını atla
            ->reject(fn ($row, $i) => $this->key($row['cells'][0]) === $this->key(self::COLUMNS[0]))
            ->values();

        $emails = $rows->map(fn ($row) => Str::lower($row['cells'][1] ?? ''))->countBy();
        $taken = User::whereIn('email', $emails->keys())->pluck('email')->map(fn ($email) => Str::lower($email))->flip();

        return $rows->map(function (array $row) use ($departments, $roles, $emails, $taken) {
            [$name, $email, $department, $role, $days] = array_pad($row['cells'], 5, '');
            $data = [
                'name' => $name,
                'email' => Str::lower($email),
                'department_id' => $departments[$this->key($department)] ?? null,
                'role' => $role === '' ? Role::Employee : ($roles[$this->key($role)] ?? null),
                'annual_leave_days' => $days === '' ? config('requests.default_leave_days') : $days,
            ];

            $errors = Validator::make($data, [
                'name' => ['required', 'string', 'max:100'],
                'email' => ['required', 'email', 'max:190'],
                'annual_leave_days' => ['integer', 'between:0,60'],
            ])->errors()->all();

            if ($data['department_id'] === null) {
                $errors[] = $department === '' ? 'Departman yazılmamış.' : "“{$department}” adında departman yok.";
            }
            if ($data['role'] === null) {
                $errors[] = "“{$role}” geçerli bir rol değil.";
            }
            if ($data['email'] !== '' && isset($taken[$data['email']])) {
                $errors[] = 'Bu e-posta zaten kayıtlı.';
            } elseif ($data['email'] !== '' && $emails[$data['email']] > 1) {
                $errors[] = 'Bu e-posta listede birden fazla kez geçiyor.';
            }

            return $row + ['data' => $data, 'errors' => $errors];
        });
    }

    /** Hepsini ekler ya da hiçbirini eklemez. Herkese şifresini belirlemesi için bağlantı gönderir. */
    public function import(Collection $rows): int
    {
        $users = DB::transaction(fn () => $rows->map(fn ($row) => User::create([
            ...$row['data'], 'password' => Str::random(40), 'is_active' => true,
        ])));

        $users->each(fn (User $user) => $user->sendPasswordResetNotification(Password::createToken($user)));

        return $users->count();
    }

    /** Büyük-küçük harf farkını Türkçe kurallarla yok sayar: "SATIŞ" = "Satış" */
    private function key(string $value): string
    {
        return mb_strtolower(strtr(trim($value), ['I' => 'ı', 'İ' => 'i']));
    }
}
