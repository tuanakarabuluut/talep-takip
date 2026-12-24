<?php

namespace Tests\Feature;

use App\Enums\ApproverType;
use App\Enums\RequestStatus;
use App\Models\Department;
use App\Models\User;
use App\Models\WorkRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalFlowTest extends TestCase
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

    private function submit(User $user, array $data = []): WorkRequest
    {
        $this->actingAs($user)
            ->post('/talepler', $data + ['type' => 'material', 'title' => 'Toner', 'quantity' => 1, 'amount' => 500])
            ->assertSessionHasNoErrors()->assertRedirect();

        return WorkRequest::latest('id')->firstOrFail();
    }

    private function leave(string $start, string $end): array
    {
        return ['type' => 'leave', 'title' => 'İzin', 'start_date' => $start, 'end_date' => $end];
    }

    public function test_small_request_needs_one_approval(): void
    {
        $item = $this->submit($this->employee);
        $this->assertSame(RequestStatus::Pending, $item->status);

        $this->travel(90)->minutes();
        $this->actingAs($this->manager)->post("/talepler/{$item->id}/onayla")->assertRedirect();

        $item->refresh();
        $this->assertSame(RequestStatus::Approved, $item->status);
        $this->assertSame(90, $item->decision_minutes);
        $this->assertSame(['created', 'approved'], $item->events->pluck('action')->all());
    }

    public function test_request_over_limit_needs_two_approvals(): void
    {
        $atLimit = $this->submit($this->employee, ['amount' => 10000]);
        $over = $this->submit($this->employee, ['amount' => 10000.01]);

        $this->actingAs($this->manager)->post("/talepler/{$atLimit->id}/onayla");
        $this->post("/talepler/{$over->id}/onayla");

        $this->assertSame(RequestStatus::Approved, $atLimit->refresh()->status);
        $this->assertSame(RequestStatus::Pending, $over->refresh()->status);
        $this->assertNull($over->decided_at);

        // Yönetici ikinci onayı kendisi veremez
        $this->post("/talepler/{$over->id}/onayla")->assertForbidden();
        $this->actingAs($this->admin)->post("/talepler/{$over->id}/onayla");
        $this->assertSame(RequestStatus::Approved, $over->refresh()->status);
    }

    public function test_nobody_approves_their_own_request(): void
    {
        $item = $this->submit($this->manager);

        $this->assertSame(ApproverType::Admin, $item->activeStep->approver);
        $this->post("/talepler/{$item->id}/onayla")->assertForbidden();

        $own = $this->submit($this->employee);
        $this->post("/talepler/{$own->id}/onayla")->assertForbidden();
    }

    public function test_department_without_manager_goes_to_admin(): void
    {
        $this->manager->update(['is_active' => false]);

        $this->assertSame(ApproverType::Admin, $this->submit($this->employee)->activeStep->approver);
    }

    public function test_other_department_is_invisible(): void
    {
        $item = $this->submit($this->employee, ['title' => 'Gizli talep']);
        $other = Department::create(['name' => 'Üretim'])->id;

        foreach ([User::factory()->create(), User::factory()->manager()->create(['department_id' => $other])] as $stranger) {
            $this->actingAs($stranger)->get("/talepler/{$item->id}")->assertForbidden();
            $this->get('/talepler')->assertOk()->assertDontSee('Gizli talep');
            $this->post("/talepler/{$item->id}/onayla")->assertForbidden();
        }
    }

    public function test_decision_is_final_and_rejection_needs_a_reason(): void
    {
        $item = $this->submit($this->employee);
        $this->actingAs($this->manager);

        $this->post("/talepler/{$item->id}/reddet")->assertSessionHasErrors('note');
        $this->assertSame(RequestStatus::Pending, $item->refresh()->status);

        $this->post("/talepler/{$item->id}/reddet", ['note' => 'Bütçe yok']);
        $this->assertSame(RequestStatus::Rejected, $item->refresh()->status);
        $this->post("/talepler/{$item->id}/onayla")->assertForbidden();
    }

    public function test_only_owner_cancels_and_only_while_open(): void
    {
        $item = $this->submit($this->employee);
        $this->actingAs($this->manager)->post("/talepler/{$item->id}/iptal")->assertForbidden();
        $this->actingAs($this->employee)->post("/talepler/{$item->id}/iptal");
        $this->assertSame(RequestStatus::Cancelled, $item->refresh()->status);
        $this->post("/talepler/{$item->id}/iptal")->assertForbidden();
    }

    public function test_leave_skips_weekends_and_reduces_balance(): void
    {
        // Perşembe - sonraki salı: 4 iş günü
        $item = $this->submit($this->employee, $this->leave('2026-03-05', '2026-03-10'));
        $this->assertSame(4, $item->leave_days);
        $this->get('/')->assertSee('10 / 14');

        // Kalan 10 gün, istenen 11 iş günü
        $this->post('/talepler', $this->leave('2026-04-06', '2026-04-20'))->assertSessionHasErrors('end_date');
        // Tam 10 gün geçer
        $this->submit($this->employee, $this->leave('2026-04-06', '2026-04-17'));
    }

    public function test_invalid_leave_is_refused(): void
    {
        $this->submit($this->employee, $this->leave('2026-03-05', '2026-03-06'));

        $cases = [
            'çakışma' => ['2026-03-06', '2026-03-09', 'end_date'],
            'hafta sonu' => ['2026-03-14', '2026-03-15', 'end_date'],
            'geçmiş' => ['2026-02-27', '2026-03-03', 'start_date'],
            'ters sıra' => ['2026-03-20', '2026-03-18', 'end_date'],
            'iki yıl' => ['2026-12-30', '2027-01-04', 'end_date'],
            'bozuk tarih' => ['abc', '2026-03-18', 'start_date'],
        ];

        foreach ($cases as $name => [$start, $end, $field]) {
            $this->post('/talepler', $this->leave($start, $end))->assertSessionHasErrors($field);
            $this->assertSame(1, WorkRequest::count(), $name);
        }
    }

    public function test_rejected_leave_returns_days(): void
    {
        $item = $this->submit($this->employee, $this->leave('2026-03-05', '2026-03-06'));
        $this->actingAs($this->manager)->post("/talepler/{$item->id}/reddet", ['note' => 'Yoğun hafta']);

        $this->actingAs($this->employee)->get('/')->assertSee('14 / 14');
    }

    public function test_only_admin_completes_and_leave_is_never_completed(): void
    {
        $item = $this->submit($this->employee);
        $leave = $this->submit($this->employee, $this->leave('2026-03-05', '2026-03-06'));
        $this->actingAs($this->manager)->post("/talepler/{$item->id}/onayla");
        $this->post("/talepler/{$leave->id}/onayla");
        $this->post("/talepler/{$item->id}/tamamla")->assertForbidden();

        $this->actingAs($this->admin)->post("/talepler/{$item->id}/tamamla");
        $this->assertSame(RequestStatus::Completed, $item->refresh()->status);
        $this->post("/talepler/{$leave->id}/tamamla")->assertForbidden();
    }
}
