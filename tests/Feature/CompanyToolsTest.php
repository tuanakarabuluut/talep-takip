<?php

namespace Tests\Feature;

use App\Enums\ApproverType;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Models\ApprovalRule;
use App\Models\Budget;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkRequest;
use App\Notifications\PasswordLink;
use App\Services\ApprovalService;
use App\Services\WorkClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CompanyToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    private User $manager;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-02 09:00'); // Pazartesi
        $this->employee = User::factory()->create();
        $this->manager = User::factory()->manager()->create();
        $this->admin = User::factory()->admin()->create();
    }

    private function material(float $amount): WorkRequest
    {
        return app(ApprovalService::class)->submit($this->employee, [
            'type' => 'material', 'title' => 'Toner', 'quantity' => 1, 'amount' => $amount,
        ]);
    }

    private function budget(float $amount): void
    {
        Budget::create(['department_id' => $this->employee->department_id, 'month' => '2026-03', 'amount' => $amount]);
    }

    // Bütçe

    public function test_request_over_budget_goes_to_admin(): void
    {
        $this->budget(1000);
        [$first, $exact, $over] = [$this->material(600), $this->material(400), $this->material(1)];

        $this->actingAs($this->manager)->post("/talepler/{$first->id}/onayla");
        $this->post("/talepler/{$exact->id}/onayla"); // tam sınırda: aşım yok
        $this->assertSame(RequestStatus::Approved, $exact->refresh()->status);

        $this->get("/talepler/{$over->id}")->assertSee('bütçeyi 1 TL aşıyor');
        $this->post("/talepler/{$over->id}/onayla");
        $this->assertSame(RequestStatus::Pending, $over->refresh()->status);
        $this->assertSame(ApproverType::Admin, $over->activeStep->approver);

        $this->actingAs($this->admin)->post("/talepler/{$over->id}/onayla");
        $this->assertSame(RequestStatus::Approved, $over->refresh()->status);
    }

    public function test_budget_step_is_not_added_twice(): void
    {
        $this->budget(1000);
        $item = $this->material(20000); // kuralda zaten sistem yöneticisi var
        $this->actingAs($this->manager)->post("/talepler/{$item->id}/onayla");

        $this->assertCount(2, $item->steps()->get());
    }

    public function test_budget_counts_only_its_own_month(): void
    {
        $this->budget(1000);
        $this->actingAs($this->manager)->post('/talepler/'.$this->material(900)->id.'/onayla');

        $this->travelTo('2026-04-01 09:00');
        Budget::create(['department_id' => $this->employee->department_id, 'month' => '2026-04', 'amount' => 1000]);
        $item = $this->material(900);
        $this->post("/talepler/{$item->id}/onayla");
        $this->assertSame(RequestStatus::Approved, $item->refresh()->status);

        $this->get('/butce?ay=2026-03')->assertViewHas('rows', fn ($rows) => $rows->sole()->spent === 900.0);
    }

    public function test_budget_screen(): void
    {
        $id = $this->employee->department_id;
        $this->actingAs($this->manager)->get('/butce')->assertOk()->assertDontSee('Bütçeleri kaydet');
        $this->put('/butce', ['ay' => '2026-03', 'amounts' => [$id => 5]])->assertForbidden();
        $this->actingAs($this->employee)->get('/butce')->assertForbidden();

        $this->actingAs($this->admin)->put('/butce', ['ay' => '2026-03', 'amounts' => [$id => 5000]])->assertSessionHasNoErrors();
        $this->post('/butce/kopyala', ['ay' => '2026-04']);
        $this->assertSame(['2026-03', '2026-04'], Budget::orderBy('month')->pluck('month')->all());

        $this->put('/butce', ['ay' => '2026-03', 'amounts' => [$id => '']]);
        $this->assertSame(['2026-04'], Budget::pluck('month')->all());
    }

    // Tatil ve departman

    public function test_holidays_affect_leave_and_deadlines(): void
    {
        $this->actingAs($this->admin)->post('/tatiller', ['name' => 'Bayram', 'date' => '2026-03-19', 'until' => '2026-03-22'])->assertSessionHasNoErrors();
        $this->assertSame(4, Holiday::count());

        // 18 Mart çarşamba - 24 Mart salı: 5 hafta içi gün, 2'si tatil
        $clock = app(WorkClock::class);
        $this->assertSame(3, $clock->workingDays(Carbon::parse('2026-03-18'), Carbon::parse('2026-03-24')));
        $this->assertSame('2026-03-23 15:00', $clock->addHours(Carbon::parse('2026-03-18 15:00'), 24)->format('Y-m-d H:i'));

        $this->post('/tatiller/sabit', ['year' => 2026]);
        $this->post('/tatiller/sabit', ['year' => 2026]); // ikinci kez basmak çoğaltmaz
        $this->assertSame(4 + count(Holiday::FIXED), Holiday::count());
    }

    public function test_department_management(): void
    {
        $this->actingAs($this->admin)->post('/departmanlar', ['name' => 'Lojistik'])->assertSessionHasNoErrors();
        $this->post('/departmanlar', ['name' => 'Lojistik'])->assertSessionHasErrors('name');
        $new = Department::firstWhere('name', 'Lojistik');

        $this->put("/departmanlar/{$new->id}", ['name' => 'Depo']);
        $this->delete('/departmanlar/'.$this->employee->department_id)->assertSessionHasErrors('name');
        $this->delete("/departmanlar/{$new->id}")->assertSessionHasNoErrors();
        $this->assertSame(['Satış'], Department::pluck('name')->all());
    }

    public function test_approved_leave_can_be_withdrawn_before_it_starts(): void
    {
        $item = app(ApprovalService::class)->submit($this->employee, [
            'type' => 'leave', 'title' => 'İzin', 'start_date' => '2026-03-05', 'end_date' => '2026-03-06',
        ]);
        app(ApprovalService::class)->approve($item, $this->manager);

        $this->travelTo('2026-03-05 08:00'); // izin başladı
        $this->actingAs($this->employee)->post("/talepler/{$item->id}/iptal")->assertForbidden();

        $this->travelTo('2026-03-04 17:00');
        $this->post("/talepler/{$item->id}/iptal")->assertRedirect();
        $this->get('/')->assertSee('14 / 14');
        $this->assertStringContainsString('vazgeçti', $this->manager->notifications()->get()->pluck('data.text')->implode(' '));
    }

    // Toplu aktarma ve şifre

    public function test_import_from_excel_paste(): void
    {
        Notification::fake();
        $text = "Ad soyad\tE-posta\tDepartman\tRol\tYıllık izin\nAyşe Demir\tayse@ornek.test\tSATIŞ\tDEPARTMAN YÖNETİCİSİ\t20\nAli Kaya\tALI@ornek.test\tsatış\t\t";
        $this->actingAs($this->admin)->post('/kullanicilar/toplu/kontrol', ['text' => $text])->assertOk()->assertSee('2 satır, hepsi doğru');
        $this->assertNull(User::firstWhere('email', 'ayse@ornek.test')); // önizleme kaydetmez

        $this->post('/kullanicilar/toplu', ['text' => $text])->assertRedirect('/kullanicilar');
        $ayse = User::firstWhere('email', 'ayse@ornek.test');
        $ali = User::firstWhere('email', 'ali@ornek.test');
        $this->assertSame([Role::Manager, 20, Role::Employee, 14], [$ayse->role, $ayse->annual_leave_days, $ali->role, $ali->annual_leave_days]);
        Notification::assertSentTo([$ayse, $ali], PasswordLink::class);
    }

    public function test_import_is_all_or_nothing(): void
    {
        $before = User::count();
        $text = "Ayşe Demir;ayse@ornek.test;Satış\nBozuk;adres;Yokdepartman;Patron;99\nTekrar;ayse@ornek.test;Satış\nVar;{$this->employee->email};Satış";
        $this->actingAs($this->admin)->post('/kullanicilar/toplu/kontrol', ['text' => $text])->assertOk()
            ->assertSee('4 satır, 4 hatalı')->assertSee('Yokdepartman')->assertSee('Patron')->assertSee('zaten kayıtlı')->assertSee('birden fazla');
        $this->post('/kullanicilar/toplu', ['text' => $text])->assertSessionHasErrors('text');
        $this->assertSame($before, User::count());
        $this->actingAs($this->manager)->post('/kullanicilar/toplu', ['text' => $text])->assertForbidden();
    }

    public function test_import_reads_old_turkish_excel_files(): void
    {
        $csv = iconv('UTF-8', 'CP1254', "Işıl Güneş;isil@ornek.test;Satış\r\n");
        $this->actingAs($this->admin)
            ->post('/kullanicilar/toplu/kontrol', ['file' => UploadedFile::fake()->createWithContent('liste.csv', $csv)])
            ->assertOk()->assertSee('Işıl Güneş')->assertSee('hepsi doğru');
    }

    public function test_password_reset(): void
    {
        Notification::fake();
        $known = $this->post('/sifremi-unuttum', ['email' => $this->employee->email])->getSession()->get('status');
        $unknown = $this->post('/sifremi-unuttum', ['email' => 'yok@ornek.test'])->getSession()->get('status');
        $this->assertSame($known, $unknown); // kimin kayıtlı olduğu anlaşılmaz

        $token = null;
        Notification::assertSentTo($this->employee, PasswordLink::class, function ($mail) use (&$token) {
            $token = $mail->token;

            return str_contains($mail->toMail($this->employee)->render(), 'sifre-belirle');
        });
        $form = ['token' => $token, 'email' => $this->employee->email, 'password' => 'yeni-sifre-1', 'password_confirmation' => 'yeni-sifre-1'];

        $this->get("/sifre-belirle/{$token}")->assertOk();
        $this->post('/sifre-belirle', ['token' => 'yanlis'] + $form)->assertSessionHasErrors('email');
        $this->post('/sifre-belirle', $form)->assertRedirect('/giris');
        $this->post('/sifre-belirle', $form)->assertSessionHasErrors('email'); // bağlantı tek kullanımlık
        $this->post('/giris', ['email' => $this->employee->email, 'password' => 'yeni-sifre-1'])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->employee);
    }

    // API

    /** Anahtar oluşturur, oturumu kapatır ve yalnızca anahtarla istek yapar. */
    private function token(User $user, bool $write = false): string
    {
        $plain = $this->actingAs($user)->post('/api-anahtarlari', ['name' => 'Test', 'days' => 30, 'can_write' => $write ? 1 : 0])
            ->getSession()->get('plain_token');
        $this->app['auth']->forgetGuards();

        return $plain;
    }

    private function api(string $method, string $url, ?string $token, array $data = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, "/api/v1{$url}", $data, $token ? ['Authorization' => "Bearer {$token}"] : []);
    }

    public function test_api_requires_a_valid_token(): void
    {
        $token = $this->token($this->employee);
        $this->assertDatabaseMissing('api_tokens', ['hash' => $token]); // açık hali saklanmaz

        $this->api('GET', '/me', null)->assertUnauthorized();
        $this->api('GET', '/me', 'tlp_yanlis')->assertUnauthorized();
        $this->api('GET', '/me', $token)->assertOk()->assertJson(['name' => $this->employee->name, 'role' => 'employee']);

        $this->employee->update(['is_active' => false]);
        $this->api('GET', '/me', $token)->assertUnauthorized();
        $this->employee->update(['is_active' => true]);
        $this->travel(31)->days();
        $this->api('GET', '/me', $token)->assertUnauthorized();
    }

    public function test_api_full_flow(): void
    {
        $employee = $this->token($this->employee, write: true);
        $manager = $this->token($this->manager, write: true);
        $form = ['type' => 'material', 'title' => 'Toner', 'quantity' => 2, 'amount' => 500];

        $this->api('POST', '/requests', $employee, ['type' => 'material'])->assertUnprocessable()->assertJsonValidationErrors(['title', 'amount']);
        $id = $this->api('POST', '/requests', $employee, $form)->assertCreated()->json('data.id');

        $this->api('POST', "/requests/{$id}/approve", $employee)->assertForbidden();
        $this->api('GET', '/requests?awaiting_me=1', $manager)->assertOk()->assertJsonCount(1, 'data');
        $this->api('POST', "/requests/{$id}/approve", $manager)->assertOk()
            ->assertJsonPath('data.status', 'approved')->assertJsonPath('data.steps.0.status', 'approved');
        $this->api('POST', "/requests/{$id}/reject", $manager, ['note' => 'geç'])->assertForbidden();
    }

    public function test_api_respects_visibility_and_read_only_tokens(): void
    {
        $item = $this->material(100);
        $stranger = $this->token(User::factory()->create());
        $reader = $this->token($this->manager);

        $this->api('GET', "/requests/{$item->id}", $stranger)->assertForbidden();
        $this->api('GET', '/requests', $stranger)->assertJsonCount(0, 'data');
        $this->api('GET', "/requests/{$item->id}", $reader)->assertOk();
        $this->api('POST', "/requests/{$item->id}/approve", $reader)->assertForbidden();
    }

    public function test_new_admin_screens_open(): void
    {
        $this->seed();
        foreach (['/butce', '/departmanlar', '/tatiller', '/kullanicilar/toplu', '/api-anahtarlari'] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
            $this->actingAs($this->employee)->get($url)->assertStatus($url === '/api-anahtarlari' ? 200 : 403);
        }
        $this->assertGreaterThan(0, ApprovalRule::count());
    }
}
