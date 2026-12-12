<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_channels', function (Blueprint $t) {
            // Link that opens the club's Telegram group (t.me/…): created by the bot or pasted by the owner.
            $t->text('invite_link')->nullable();
            $t->string('invite_error', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('telegram_channels', fn (Blueprint $t) => $t->dropColumn(['invite_link', 'invite_error']));
    }
};
