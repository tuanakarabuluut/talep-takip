<?php

namespace Tests\Feature;

use App\Enums\ApproverType;
use App\Enums\RequestStatus;
use App\Enums\StepStatus;
use App\Models\ApprovalRule;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\User;
use App\Models\WorkRequest;
use App\Notifications\RequestUpdate;
use App\Services\ApprovalService;
use App\Services\ApproverResolver;
use App\Services\WorkClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApprovalEngineTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    private User $manager;

    private User $accountant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-02 09:00'); // Pazartesi
        $this->employee = User::factory()->create();
        $this->manager = User::factory()->manager()->create();
        $this->admin = User::factory()->admin()->create();
        $this->accountant = User::factory()->create(['department_id' => Department::create(['name' => 'Muhasebe'])->id]);
    }

    /** yönetici → 5.000 üzeri muhasebe → 10.000 üzeri sistem yöneticisi */
    private function threeSteps(): void
    {
        ApprovalRule::where('type', 'material')->where('approver', 'admin')->update(['position' => 3]);
        ApprovalRule::create(['type' => 'material', 'position' => 2, 'approver' => 'user',
            'user_id' => $this->accountant->id, 'min_amount' => 5000, 'sla_hours' => 24]);
    }

    private function open(User $user, float $amount = 100): WorkRequest
    {
        return app(ApprovalService::class)->submit($user, [
            'type' => 'material', 'title' => 'Toner', 'quantity' => 1, 'amount' => $amount,
        ]);
    }

    public function test_amount_decides_the_number_of_steps(): void
    {
        $this->threeSteps();

        foreach ([5000 => 1, 10000 => 2, 20000 => 3] as $amount => $steps) {
            $this->assertCount($steps, $this->open($this->employee, $amount)->steps);
        }
    }

    public function test_three_people_approve_in_order(): void
    {
        $this->threeSteps();
        $item = $this->open($this->employee, 20000);
        $url = "/talepler/{$item->id}/onayla";

        $this->actingAs($this->accountant)->post($url)->assertForbidden(); // sırası gelmedi
        $this->actingAs($this->manager)->post($url)->assertRedirect();
        $this->post($url)->assertForbidden();
        $this->actingAs($this->accountant)->post($url)->assertRedirect();
        $this->assertSame(RequestStatus::Pending, $item->refresh()->status);
        $this->actingAs($this->admin)->post($url)->assertRedirect();

        $this->assertSame(RequestStatus::Approved, $item->refresh()->status);
        $this->assertSame(['created', 'forwarded', 'forwarded', 'approved'], $item->events->pluck('action')->all());
        $this->actingAs($this->accountant)->get("/talepler/{$item->id}")->assertOk(); // karar veren sonradan da görür
    }

    public function test_rejection_skips_later_steps(): void
    {
        $this->threeSteps();
        $item = $this->open($this->employee, 20000);
        $this->actingAs($this->manager)->post("/talepler/{$item->id}/reddet", ['note' => 'Bütçe yok']);

        $this->assertSame([StepStatus::Rejected, StepStatus::Skipped, StepStatus::Skipped], $item->steps()->get()->pluck('status')->all());
    }

    public function test_named_approver_is_skipped_on_own_request(): void
    {
        $this->threeSteps();

        // Muhasebenin yöneticisi yok, kişi adımı da kendisi: geriye sistem yöneticisi kalır
        $steps = $this->open($this->accountant, 7000)->steps;
        $this->assertSame([ApproverType::Admin], $steps->pluck('approver')->all());
    }

    public function test_changing_rules_keeps_open_requests_intact(): void
    {
        $item = $this->open($this->employee, 20000);
        $this->actingAs($this->admin);
        ApprovalRule::where('type', 'material')->get()->each(fn ($rule) => $this->delete("/onay-akislari/{$rule->id}")->assertRedirect());

        $this->assertCount(2, $item->steps()->get());
        $this->assertSame(ApproverType::Admin, $this->open($this->employee)->activeStep->approver);
    }

    public function test_admin_edits_rules_on_screen(): void
    {
        $this->actingAs($this->admin);
        $rule = ['type' => 'leave', 'approver' => 'user', 'sla_hours' => 8, 'min_amount' => 50];

        $this->post('/onay-akislari', $rule)->assertSessionHasErrors('user_id');
        $this->post('/onay-akislari', $rule + ['user_id' => $this->accountant->id])->assertSessionHasNoErrors();

        $new = ApprovalRule::latest('id')->first();
        $this->assertSame(2, $new->position);
        $this->assertNull($new->min_amount); // izinde tutar olmaz

        $this->post("/onay-akislari/{$new->id}/yukari");
        $this->assertSame(['user', 'manager'], ApprovalRule::where('type', 'leave')->orderBy('position')->get()->map(fn ($r) => $r->approver->value)->all());

        $this->actingAs($this->manager)->post('/onay-akislari', $rule)->assertForbidden();
    }

    public function test_delegate_decides_only_during_the_period(): void
    {
        $item = $this->open($this->employee);
        $this->actingAs($this->manager)->post('/vekalet', [
            'delegate_id' => $this->accountant->id, 'starts_on' => '2026-03-03', 'ends_on' => '2026-03-04',
        ])->assertSessionHasNoErrors();
        $url = "/talepler/{$item->id}/onayla";

        $this->actingAs($this->accountant)->post($url)->assertForbidden();
        $this->travelTo('2026-03-05 09:00');
        $this->post($url)->assertForbidden();
        $this->travelTo('2026-03-04 17:00');
        $this->get('/')->assertSee('Toner');
        $this->post($url)->assertRedirect();

        $event = $item->events()->reorder()->latest('id')->first();
        $this->assertSame([$this->accountant->id, $this->manager->id], [$event->user_id, $event->on_behalf_of]);
    }

    public function test_delegate_cannot_approve_own_request(): void
    {
        Delegation::create(['user_id' => $this->manager->id, 'delegate_id' => $this->employee->id, 'starts_on' => today(), 'ends_on' => today()]);
        $item = $this->open($this->employee);

        $this->actingAs($this->employee)->post("/talepler/{$item->id}/onayla")->assertForbidden();
    }

    public function test_delegation_form_rules(): void
    {
        $this->actingAs($this->manager);
        $form = fn ($who, $from, $to) => ['delegate_id' => $who, 'starts_on' => $from, 'ends_on' => $to];

        $this->post('/vekalet', $form($this->manager->id, '2026-03-03', '2026-03-04'))->assertSessionHasErrors('delegate_id');
        $this->post('/vekalet', $form($this->employee->id, '2026-03-03', '2026-03-05'))->assertSessionHasNoErrors();
        $this->post('/vekalet', $form($this->accountant->id, '2026-03-05', '2026-03-06'))->assertSessionHasErrors('starts_on');

        $id = Delegation::first()->id;
        $this->actingAs($this->admin)->delete("/vekalet/{$id}")->assertForbidden();
        $this->actingAs($this->manager)->delete("/vekalet/{$id}")->assertRedirect();
        $this->assertSame(0, Delegation::count());
    }

    /** Liste sorgusu ile tek tek yetki kontrolü her kullanıcı ve talep için aynı sonucu vermeli. */
    public function test_list_query_matches_policy(): void
    {
        $this->travelBack();
        $this->seed();
        Delegation::create(['user_id' => User::firstWhere('email', 'yonetici@ornek.test')->id,
            'delegate_id' => User::firstWhere('email', 'ceren@ornek.test')->id, 'starts_on' => today(), 'ends_on' => today()]);
        Delegation::create(['user_id' => User::firstWhere('email', 'admin@ornek.test')->id,
            'delegate_id' => User::firstWhere('email', 'yonetici@ornek.test')->id, 'starts_on' => today(), 'ends_on' => today()]);
        $all = WorkRequest::with('activeStep')->orderBy('id')->get();

        foreach (User::all() as $user) {
            $can = fn (string $ability) => $all->filter(fn ($item) => $user->can($ability, $item))->pluck('id')->values()->all();
            $this->assertSame($can('decide'), WorkRequest::query()->awaiting($user)->orderBy('id')->pluck('id')->all(), $user->email);
            $this->assertSame($can('view'), WorkRequest::query()->visibleTo($user)->orderBy('id')->pluck('id')->all(), $user->email);
        }

        // Bildirim alan herkes gerçekten karar verebiliyor
        foreach ($all->where('status', RequestStatus::Pending) as $item) {
            $deciders = app(ApproverResolver::class)->deciders($item);
            $this->assertNotEmpty($deciders);
            $this->assertTrue($deciders->every(fn ($user) => $user->can('decide', $item)));
        }
    }

    public function test_deadline_skips_weekend(): void
    {
        foreach ([
            ['2026-03-02 09:00', 24, '2026-03-03 09:00'],
            ['2026-03-06 15:00', 24, '2026-03-09 15:00'], // cuma → pazartesi
            ['2026-03-06 20:00', 8, '2026-03-09 04:00'],
            ['2026-03-07 12:00', 8, '2026-03-09 08:00'],  // cumartesi açıldı
            ['2026-03-05 10:00', 48, '2026-03-09 10:00'],
        ] as [$from, $hours, $expected]) {
            $this->assertSame($expected, app(WorkClock::class)->addHours(Carbon::parse($from), $hours)->format('Y-m-d H:i'), $from);
        }
    }

    public function test_overdue_step_is_reminded_once_then_escalated_once(): void
    {
        $this->open($this->employee);
        Notification::fake();
        $run = fn () => $this->artisan('talep:hatirlat')->assertSuccessful()->run();

        $this->travelTo('2026-03-03 08:59');
        $run();
        Notification::assertNothingSent();

        $this->travelTo('2026-03-03 09:01');
        $run();
        $run();
        Notification::assertSentToTimes($this->manager, RequestUpdate::class, 1);
        Notification::assertNotSentTo($this->admin, RequestUpdate::class);

        $this->travelTo('2026-03-04 09:01');
        $run();
        $run();
        Notification::assertSentToTimes($this->admin, RequestUpdate::class, 1);
        Notification::assertCount(2);
    }

    public function test_notifications_reach_the_right_people(): void
    {
        $item = $this->open($this->employee);
        $this->assertSame([1, 0], [$this->manager->unreadNotifications()->count(), $this->admin->unreadNotifications()->count()]);

        $this->actingAs($this->manager)->post("/talepler/{$item->id}/onayla");
        $note = $this->employee->notifications()->sole();
        $this->assertStringContainsString('onaylandı', $note->data['text']);

        $this->get("/bildirimler/{$note->id}")->assertNotFound(); // başkasının bildirimi
        $this->actingAs($this->employee)->get("/bildirimler/{$note->id}")->assertRedirect("/talepler/{$item->id}");
        $this->assertSame(0, $this->employee->unreadNotifications()->count());
    }

    public function test_attachments_are_private(): void
    {
        Storage::fake('local');
        $form = ['type' => 'it', 'title' => 'Ekran bozuk'];

        $this->actingAs($this->employee)->post('/talepler', $form + ['files' => [UploadedFile::fake()->create('virus.exe', 10)]])
            ->assertSessionHasErrors('files.0');
        $this->post('/talepler', $form + ['files' => [UploadedFile::fake()->create('teklif.pdf', 100, 'application/pdf')]])
            ->assertSessionHasNoErrors();

        $file = WorkRequest::sole()->attachments()->sole();
        Storage::assertExists($file->path);
        $this->get("/ekler/{$file->id}")->assertOk()->assertDownload('teklif.pdf');
        $this->actingAs($this->manager)->get("/ekler/{$file->id}")->assertOk();
        $this->actingAs($this->accountant)->get("/ekler/{$file->id}")->assertForbidden();
    }

    public function test_first_admin_command(): void
    {
        $this->artisan('talep:kur')
            ->expectsQuestion('Sistem yöneticisinin adı soyadı', 'Ada Yılmaz')
            ->expectsQuestion('E-posta adresi', 'ada@ornek.test')
            ->expectsQuestion('Şifre (en az 8 karakter)', 'uzun-sifre-1')
            ->expectsQuestion('İlk departmanın adı', 'Yönetim')
            ->assertSuccessful();

        $this->assertTrue(User::firstWhere('email', 'ada@ornek.test')->isAdmin());
    }
}
