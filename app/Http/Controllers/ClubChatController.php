<?php

namespace App\Http\Controllers;

use App\Domain\Telegram\ClubChat;
use App\Models\{Club, TelegramChannel};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Gate};

/** One click from C+club into a club's Telegram group. */
class ClubChatController extends Controller
{
    public function open(Request $r, TelegramChannel $channel, ClubChat $chat)
    {
        abort_unless($r->user()->active, 403);
        Gate::authorize('view', Club::findOrFail($channel->club_id));
        abort_unless($channel->enabled && in_array('ticket_intake', (array) $channel->kinds, true), 404);
        $res = $chat->link($channel);
        if (! $res['link']) {
            return back()->with('error', 'Не удалось открыть чат: '.$res['error'].'. Сделайте бота администратором группы с правом «Приглашать участников» или вставьте ссылку-приглашение в «Интеграциях».');
        }
        DB::table('audit_logs')->insert(['actor_id' => $r->user()->id, 'club_id' => $channel->club_id, 'action' => 'telegram.chat_open', 'subject' => (string) $channel->id]);
        return redirect()->away($res['link']);
    }

    /** Owner pastes the group's invite link by hand (when the bot has no admin rights). */
    public function setLink(Request $r, TelegramChannel $channel)
    {
        abort_unless($r->user()->active && \App\Domain\Access\ClubAccess::allClubs($r->user()), 403);
        Gate::authorize('view', Club::findOrFail($channel->club_id));
        $d = $r->validate(['invite_link' => ['nullable', 'string', 'max:200', function ($a, $v, $fail) {
            if ($v !== null && ! ClubChat::validLink(trim($v))) $fail('Нужна ссылка вида https://t.me/+AbCdEf… или https://t.me/имя_группы.');
        }]]);
        $channel->forceFill(['invite_link' => $d['invite_link'] ? trim($d['invite_link']) : null, 'invite_error' => null])->save();
        DB::table('audit_logs')->insert(['actor_id' => $r->user()->id, 'club_id' => $channel->club_id, 'action' => 'telegram.invite_link', 'subject' => (string) $channel->id]);
        return back()->with('success', $d['invite_link'] ? 'Ссылка на чат сохранена.' : 'Ссылка сброшена — бот создаст новую при следующем открытии.');
    }
}
