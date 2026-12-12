<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Live progress of a running SteamCMD update (sent by the script every ~10 s).
        Schema::table('server_games', function (Blueprint $t) {
            $t->decimal('progress', 5, 2)->nullable();
            $t->unsignedBigInteger('progress_done')->nullable();
            $t->unsignedBigInteger('progress_total')->nullable();
            $t->string('progress_stage', 20)->nullable();
            $t->timestamp('progress_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('server_games', fn (Blueprint $t) => $t->dropColumn(['progress', 'progress_done', 'progress_total', 'progress_stage', 'progress_at']));
    }
};
