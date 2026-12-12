<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The club's Telegram group mirrored inside C+club: messages read by the bot and those sent from C+club.
        Schema::create('chat_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('channel_id')->constrained('telegram_channels')->cascadeOnDelete();
            $t->unsignedBigInteger('club_id')->index();
            $t->bigInteger('tg_message_id')->nullable();
            $t->bigInteger('reply_to_tg')->nullable();
            $t->string('kind', 12)->default('in');          // in (a person in the group) · out (sent from C+club) · bot · system
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('author', 120);
            $t->text('text')->nullable();
            $t->string('photo_path', 200)->nullable();
            $t->string('status', 12)->default('sent');      // out: pending · sent · failed
            $t->timestamp('edited_at')->nullable();
            $t->timestamps();
            $t->unique(['channel_id', 'tg_message_id']);
            $t->index(['channel_id', 'id']);
            $t->index(['channel_id', 'updated_at']);
        });
        Schema::create('chat_reads', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('channel_id')->constrained('telegram_channels')->cascadeOnDelete();
            $t->unsignedBigInteger('last_id')->default(0);
            $t->primary(['user_id', 'channel_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_reads');
        Schema::dropIfExists('chat_messages');
    }
};
