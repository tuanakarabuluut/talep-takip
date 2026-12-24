<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kural: "bu tür talepler hangi sırayla kimden onay alır?"
        Schema::create('approval_rules', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->unsignedSmallInteger('position');
            $table->string('approver', 20); // manager, admin, user
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('min_amount', 12, 2)->nullable(); // yalnızca bu tutarın üzerinde
            $table->unsignedSmallInteger('sla_hours')->default(24);
            $table->timestamps();
            $table->index(['type', 'position']);
        });

        // Kuralın talebe kopyalanmış hali. Kural sonradan değişse de açık taleplerin akışı bozulmaz.
        Schema::create('request_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('approver', 20);
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('sla_hours');
            $table->string('status', 20)->default('waiting');
            $table->dateTime('due_at')->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->dateTime('escalated_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->unique(['work_request_id', 'position']);
            $table->index(['status', 'due_at']);
        });

        Schema::create('delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delegate_id')->constrained('users')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamps();
            $table->index(['delegate_id', 'starts_on', 'ends_on']);
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_request_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('path');
            $table->unsignedInteger('size');
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::table('request_events', function (Blueprint $table) {
            $table->foreignId('on_behalf_of')->nullable()->constrained('users')->restrictOnDelete();
        });

        $now = now();
        $rule = fn (string $type, int $position, string $approver, int $hours, ?int $min = null) => [
            'type' => $type, 'position' => $position, 'approver' => $approver, 'sla_hours' => $hours,
            'min_amount' => $min, 'created_at' => $now, 'updated_at' => $now,
        ];
        DB::table('approval_rules')->insert([
            $rule('leave', 1, 'manager', 48),
            $rule('it', 1, 'manager', 24),
            $rule('material', 1, 'manager', 24),
            $rule('material', 2, 'admin', 48, 10000),
        ]);

        // İlk sürümden kalan açık talepleri yeni yapıya taşı
        foreach (['pending_manager' => 'manager', 'pending_admin' => 'admin'] as $old => $approver) {
            DB::table('work_requests')->where('status', $old)->orderBy('id')->pluck('id')
                ->each(fn ($id) => DB::table('request_steps')->insert([
                    'work_request_id' => $id, 'position' => 1, 'approver' => $approver,
                    'sla_hours' => 24, 'status' => 'active', 'due_at' => $now->copy()->addDay(),
                ]));
            DB::table('work_requests')->where('status', $old)->update(['status' => 'pending']);
        }
    }

    public function down(): void
    {
        foreach (['manager', 'admin', 'user'] as $approver) {
            DB::table('work_requests')->where('status', 'pending')
                ->whereIn('id', DB::table('request_steps')->where('status', 'active')->where('approver', $approver)->select('work_request_id'))
                ->update(['status' => $approver === 'manager' ? 'pending_manager' : 'pending_admin']);
        }

        Schema::table('request_events', fn (Blueprint $table) => $table->dropConstrainedForeignId('on_behalf_of'));
        foreach (['notifications', 'attachments', 'delegations', 'request_steps', 'approval_rules'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
