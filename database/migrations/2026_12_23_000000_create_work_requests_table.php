<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Talep açıldığı andaki departman. Çalışan sonradan yer değiştirse de rapor bozulmaz.
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->string('status', 20);
            $table->string('title');
            $table->text('description')->nullable();

            // Yalnızca izin talepleri
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->unsignedSmallInteger('leave_days')->nullable();

            // Yalnızca malzeme talepleri
            $table->unsignedInteger('quantity')->nullable();
            $table->decimal('amount', 12, 2)->nullable();

            // Kesin karar (onay ya da ret) verildiğinde dolar
            $table->dateTime('decided_at')->nullable();
            $table->unsignedInteger('decision_minutes')->nullable();
            $table->timestamps();

            $table->index(['department_id', 'status']);
            $table->index(['user_id', 'type', 'status']);
            $table->index('created_at');
        });

        // Her adımın kaydı: kim, ne zaman, ne yaptı
        Schema::create('request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('action', 20);
            $table->text('note')->nullable();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_events');
        Schema::dropIfExists('work_requests');
    }
};
