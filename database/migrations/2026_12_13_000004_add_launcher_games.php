<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        // Games updated by their own launchers (Riot, Lesta, Wargaming) next to the Steam ones.
        Schema::table('server_games', function (Blueprint $t) {
            $t->string('source', 12)->default('steam');
            $t->string('game_key', 80)->nullable();
        });
        DB::table('server_games')->update(['game_key' => DB::raw('app_id::text')]);
        Schema::table('server_games', function (Blueprint $t) {
            $t->dropUnique(['game_server_id', 'app_id']);
            $t->unsignedInteger('app_id')->nullable()->change();
            $t->string('game_key', 80)->nullable(false)->change();
            $t->unique(['game_server_id', 'source', 'game_key']);
        });
        Schema::table('game_servers', fn (Blueprint $t) => $t->json('launchers')->nullable());
    }

    public function down(): void
    {
        Schema::table('game_servers', fn (Blueprint $t) => $t->dropColumn('launchers'));
        DB::table('server_games')->where('source', '!=', 'steam')->delete();
        Schema::table('server_games', function (Blueprint $t) {
            $t->dropUnique(['game_server_id', 'source', 'game_key']);
            $t->dropColumn(['source', 'game_key']);
            $t->unique(['game_server_id', 'app_id']);
        });
    }
};
