<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Models\WorkRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_sent_to_login(): void
    {
        foreach (['/', '/talepler', '/raporlar', '/kullanicilar'] as $url) {
            $this->get($url)->assertRedirect('/giris');
        }
    }

    public function test_login_logout_and_throttle(): void
    {
        $user = User::factory()->create(['email' => 'a@ornek.test']);

        $this->post('/giris', ['email' => 'a@ornek.test', 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->post('/cikis')->assertRedirect('/giris');
        $this->assertGuest();

        foreach (range(1, 5) as $ignored) {
            $this->post('/giris', ['email' => 'a@ornek.test', 'password' => 'yanlis'])->assertSessionHasErrors('email');
        }
        // Sınır dolunca doğru şifre de bir süre kabul edilmez
        $this->post('/giris', ['email' => 'a@ornek.test', 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_closed_account_cannot_log_in_or_continue(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->post('/giris', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->actingAs($user)->get('/')->assertRedirect('/giris');
        $this->assertGuest();
    }

    public function test_pages_by_role(): void
    {
        $this->seed();
        $expected = [
            'calisan@ornek.test' => ['/' => 200, '/talepler' => 200, '/talepler/yeni' => 200, '/raporlar' => 403, '/raporlar/csv' => 403, '/kullanicilar' => 403, '/onay-akislari' => 403, '/vekalet' => 403, '/bildirimler' => 200],
            'yonetici@ornek.test' => ['/' => 200, '/talepler?bekleyen=1' => 200, '/talepler/yeni' => 200, '/raporlar' => 200, '/kullanicilar' => 403],
            'admin@ornek.test' => ['/' => 200, '/talepler/yeni' => 403, '/raporlar' => 200, '/kullanicilar' => 200, '/onay-akislari' => 200, '/vekalet' => 200, '/bildirimler' => 200, '/kullanicilar/create' => 200, '/kullanicilar/'.User::firstWhere('email', 'yonetici@ornek.test')->id.'/edit' => 200, '/sifre' => 200],
        ];

        foreach ($expected as $email => $pages) {
            $this->actingAs(User::firstWhere('email', $email));
            foreach ($pages as $url => $status) {
                $this->assertSame($status, $this->get($url)->status(), "{$email} {$url}");
            }
        }

        // Her durumdaki talep sayfası açılabiliyor
        WorkRequest::pluck('id')->each(fn ($id) => $this->get("/talepler/{$id}")->assertOk());
    }

    public function test_search_and_filters(): void
    {
        $this->seed();
        $this->actingAs(User::firstWhere('email', 'admin@ornek.test'));

        $this->get('/talepler?ara=TLP-0001')->assertSee('TLP-0001')->assertDontSee('TLP-0002');
        $this->get('/talepler?ara=Toz+emme')->assertSee('Toz emme ünitesi');
        $this->get('/talepler?tur=leave')->assertDontSee('Akülü matkap');
        $this->get('/talepler?durum=yok&tur=yok')->assertOk();
    }

    public function test_manager_report_covers_only_own_department(): void
    {
        $this->seed();
        $this->actingAs(User::firstWhere('email', 'yonetici@ornek.test'));

        $this->get('/raporlar')->assertViewHas('byDepartment', fn ($rows) => $rows->pluck('name')->all() === ['Üretim']);
        $csv = $this->get('/raporlar/csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Üretim', $csv);
        $this->assertStringNotContainsString('Muhasebe;', $csv);
        $this->get('/raporlar?from=2026-05-01&to=2026-01-01')->assertSessionHasErrors('to');
    }

    public function test_csv_neutralises_formulas(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/talepler', ['type' => 'it', 'title' => '=1+1']);

        $csv = $this->actingAs(User::factory()->admin()->create())->get('/raporlar/csv')->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
    }

    public function test_admin_manages_users_but_cannot_lock_self_out(): void
    {
        $admin = User::factory()->admin()->create();
        $data = ['name' => 'Yeni Kişi', 'email' => 'yeni@ornek.test', 'department_id' => Department::first()->id,
            'role' => 'employee', 'annual_leave_days' => 14, 'is_active' => 1];

        $this->actingAs($admin)->post('/kullanicilar', $data)->assertSessionHasErrors('password');
        $this->post('/kullanicilar', $data + ['password' => 'uzun-sifre-1'])->assertRedirect('/kullanicilar');

        $new = User::firstWhere('email', 'yeni@ornek.test');
        $hash = $new->password;
        $this->put("/kullanicilar/{$new->id}", ['name' => 'Yeni Ad', 'password' => ''] + $data)->assertRedirect();
        $this->assertSame('Yeni Ad', $new->refresh()->name);
        $this->assertSame($hash, $new->password);

        $this->put("/kullanicilar/{$admin->id}", ['email' => $admin->email] + $data)->assertSessionHasErrors('role');
        $this->assertTrue($admin->refresh()->isAdmin());
    }

    public function test_password_change(): void
    {
        $user = User::factory()->create();
        $new = ['password' => 'yeni-sifre-1', 'password_confirmation' => 'yeni-sifre-1'];

        $this->actingAs($user)->put('/sifre', $new + ['current_password' => 'yanlis'])->assertSessionHasErrors('current_password');
        $this->put('/sifre', $new + ['current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertTrue(password_verify('yeni-sifre-1', $user->refresh()->password));
    }
}
