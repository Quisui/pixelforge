<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 64)->unique();
            $table->string('type', 48);
            $table->string('source', 16)->default('webhook');
            $table->jsonb('payload');
            $table->foreignUuid('generation_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 24)->default('received');
            $table->bigInteger('deliveries')->default(1);
            $table->integer('attempt')->default(1);
            $table->smallInteger('apply_attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestampTz('received_at');
            $table->timestampTz('last_received_at');
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();
            $table->index(['generation_id', 'received_at']);
            $table->index(['status', 'received_at']);
        });
        DB::statement("ALTER TABLE webhook_events
            ADD CONSTRAINT webhook_events_status_check CHECK (status IN ('received','processed','ignored_stale','unknown_generation','failed')),
            ADD CONSTRAINT webhook_events_source_check CHECK (source IN ('webhook','poll')),
            ADD CONSTRAINT webhook_events_deliveries_check CHECK (deliveries >= 1),
            ADD CONSTRAINT webhook_events_apply_attempts_check CHECK (apply_attempts >= 0 AND attempt >= 1),
            ADD CONSTRAINT webhook_events_processed_check CHECK (status = 'received' OR processed_at IS NOT NULL),
            ADD CONSTRAINT webhook_events_generation_check CHECK (status NOT IN ('processed','ignored_stale') OR generation_id IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
