<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('kind', 8);
            $table->integer('cents');
            $table->foreignUuid('generation_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('request_key', 64)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['user_id', 'id']);
        });
        DB::statement("ALTER TABLE credit_entries
            ADD CONSTRAINT credit_entries_sign_check CHECK (
                (kind = 'topup' AND cents > 0) OR (kind = 'hold' AND cents <= 0)
                OR (kind = 'release' AND cents >= 0) OR (kind = 'charge' AND cents <= 0)),
            ADD CONSTRAINT credit_entries_generation_check CHECK (
                (kind IN ('hold', 'release', 'charge')) = (generation_id IS NOT NULL)),
            ADD CONSTRAINT credit_entries_key_check CHECK (kind <> 'topup' OR request_key IS NOT NULL)");
        DB::statement('CREATE UNIQUE INDEX credit_entries_generation_kind_unique ON credit_entries (generation_id, kind) WHERE generation_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX credit_entries_user_request_unique ON credit_entries (user_id, request_key) WHERE request_key IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_entries');
    }
};
