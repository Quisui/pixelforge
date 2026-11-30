<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('pixelforge_id', 64)->nullable()->unique();
            $table->string('status', 16)->default('pending');
            $table->text('prompt');
            $table->string('size');
            $table->string('quality');
            $table->jsonb('reference_images')->default('[]');
            $table->jsonb('rates')->nullable();
            $table->jsonb('usage')->nullable();
            $table->bigInteger('estimate_min_nano');
            $table->bigInteger('estimate_max_nano');
            $table->integer('estimate_min_cents');
            $table->integer('estimate_max_cents');
            $table->bigInteger('provider_cost_nano')->nullable();
            $table->integer('charged_cents')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->text('image_url')->nullable();
            $table->timestampTz('image_url_expires_at')->nullable();
            $table->smallInteger('submit_attempts')->default(0);
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'created_at']);
        });

        DB::statement("ALTER TABLE generations
            ADD CONSTRAINT generations_status_check CHECK (status IN ('pending','submitting','queued','processing','succeeded','failed')),
            ADD CONSTRAINT generations_cost_check CHECK (provider_cost_nano >= 0),
            ADD CONSTRAINT generations_charge_check CHECK (charged_cents >= 0),
            ADD CONSTRAINT generations_unsucceeded_check CHECK (status = 'succeeded' OR (provider_cost_nano = 0 AND charged_cents = 0)),
            ADD CONSTRAINT generations_final_check CHECK (status NOT IN ('succeeded','failed') OR (completed_at IS NOT NULL AND provider_cost_nano IS NOT NULL AND charged_cents IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
