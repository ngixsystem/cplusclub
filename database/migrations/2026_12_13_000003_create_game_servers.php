<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The club's game server running the Steam auto-update script (one token per server).
        Schema::create('game_servers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('club_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('token_hash', 64)->unique();
            $t->string('token_hint', 8);
            $t->string('hostname', 120)->nullable();
            $t->string('last_ip', 64)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });
        // Steam games installed on that server, as the script last saw them.
        Schema::create('server_games', function (Blueprint $t) {
            $t->id();
            $t->foreignId('game_server_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('club_id')->index();
            $t->unsignedInteger('app_id');
            $t->string('name', 200);
            $t->string('installed_build', 30)->nullable();
            $t->string('latest_build', 30)->nullable();
            $t->string('state', 12)->default('ok');      // ok · outdated · updating · failed · unknown
            $t->string('error', 300)->nullable();
            $t->timestamp('updated_build_at')->nullable(); // last successful update
            $t->decimal('last_minutes', 6, 1)->nullable();
            $t->timestamp('update_requested_at')->nullable();
            $t->foreignId('update_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['game_server_id', 'app_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_games');
        Schema::dropIfExists('game_servers');
    }
};
