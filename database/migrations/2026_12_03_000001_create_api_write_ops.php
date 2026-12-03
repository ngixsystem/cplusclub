<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_clients', function (Blueprint $t) {
            // Write limits (in the club's iCafeCloud currency). Null = writes of that kind refused.
            $t->unsignedBigInteger('bonus_per_op')->nullable();
            $t->unsignedBigInteger('bonus_per_day')->nullable();
            $t->timestampTz('writes_paused_at')->nullable();
        });
        // Every write an external system asks for: the idempotency anchor and the audit trail.
        Schema::create('api_write_ops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('api_client_id')->constrained()->cascadeOnDelete();
            $t->foreignId('club_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20);                         // member | bonus
            $t->string('idempotency_key', 100);
            $t->char('request_hash', 64);
            $t->string('member_account', 120)->nullable();
            $t->unsignedBigInteger('amount')->nullable();
            $t->string('comment', 200)->nullable();
            $t->string('status', 12);                       // pending | done | failed | unknown
            $t->jsonb('result')->nullable();
            $t->string('error', 300)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestampsTz();
            $t->unique(['api_client_id', 'kind', 'idempotency_key']);
            $t->index(['api_client_id', 'kind', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_write_ops');
        Schema::table('api_clients', fn (Blueprint $t) => $t->dropColumn(['bonus_per_op', 'bonus_per_day', 'writes_paused_at']));
    }
};
