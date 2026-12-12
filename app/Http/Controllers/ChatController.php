<?php

namespace App\Http\Controllers;

use App\Domain\Telegram\{ChatLog, ClubChat};
use App\Models\TelegramChannel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Inertia\Inertia;

/** The club's Telegram group inside C+club: read the group and write to it under your own name. */
class ChatController extends Controller
{
    private const PAGE = 60;

    /** Only the club groups the user may open (ClubChat::forUser), so access follows club membership. */
    private function channel(Request $r, int $id): TelegramChannel
    {
        abort_unless($r->user()->active && in_array($id, array_column(ClubChat::forUser($r->user()), 'id'), true), 404);
        return TelegramChannel::findOrFail($id);
    }

    public function index(Request $r)
    {
        $chats = ClubChat::forUser($r->user());
        $want = (int) $r->query('c');
        $current = collect($chats)->firstWhere('id', $want) ?? ($chats[0] ?? null);
        return Inertia::render('Chat', ['chats' => $chats, 'current' => $current['id'] ?? null, 'me' => $r->user()->id]);
    }

    /** New messages after `after`, changed ones since `since` (edits, delivery status), or a page of history before `before`. */
    public function messages(Request $r, int $channel)
    {
        $c = $this->channel($r, $channel);
        $after = (int) $r->query('after', 0); $before = (int) $r->query('before', 0);
        $q = DB::table('chat_messages')->where('channel_id', $c->id);
        if ($before > 0) {
            $rows = (clone $q)->where('id', '<', $before)->orderByDesc('id')->limit(self::PAGE)->get()->reverse()->values();
        } elseif ($after > 0) {
            $since = $r->query('since');
            $rows = (clone $q)->where(function ($w) use ($after, $since) {
                $w->where('id', '>', $after);
                if (is_string($since) && strtotime($since)) $w->orWhere(fn ($x) => $x->where('id', '<=', $after)->where('updated_at', '>', date('Y-m-d H:i:s', strtotime($since))));
            })->orderBy('id')->limit(200)->get();
        } else {
            $rows = (clone $q)->orderByDesc('id')->limit(self::PAGE)->get()->reverse()->values();
        }
        $replyIds = $rows->pluck('reply_to_tg')->filter()->unique()->values();
        $replies = $replyIds->isEmpty() ? collect() : DB::table('chat_messages')->where('channel_id', $c->id)->whereIn('tg_message_id', $replyIds)
            ->get(['id', 'tg_message_id', 'author', 'text', 'photo_path'])->keyBy('tg_message_id');
        $max = (int) DB::table('chat_messages')->where('channel_id', $c->id)->max('id');
        if ($max > 0) {
            DB::table('chat_reads')->upsert([['user_id' => $r->user()->id, 'channel_id' => $c->id, 'last_id' => $max]], ['user_id', 'channel_id'], ['last_id']);
        }
        $quiet = ! DB::table('chat_messages')->where('channel_id', $c->id)->where('kind', 'in')->exists();
        return response()->json([
            'now' => now()->toIso8601String(),
            'more' => $before > 0 || $after === 0 ? $rows->isNotEmpty() && DB::table('chat_messages')->where('channel_id', $c->id)->where('id', '<', $rows->first()->id)->exists() : null,
            'quiet' => $quiet,
            'messages' => $rows->map(fn ($m) => [
                'id' => $m->id, 'kind' => $m->kind, 'mine' => $m->user_id === $r->user()->id, 'author' => $m->author, 'text' => $m->text,
                'photo' => $m->photo_path ? '/chat/photo/'.$m->id : null, 'status' => $m->status, 'edited' => $m->edited_at !== null,
                'at' => \Illuminate\Support\Carbon::parse($m->created_at)->toIso8601String(),
                'reply' => $m->reply_to_tg && ($p = $replies->get($m->reply_to_tg)) ? ['id' => $p->id, 'author' => $p->author, 'text' => $p->text ? mb_substr($p->text, 0, 140) : ($p->photo_path ? 'Фото' : '')] : null,
            ])->values(),
        ]);
    }

    public function send(Request $r, int $channel, ChatLog $log)
    {
        $c = $this->channel($r, $channel);
        $d = $r->validate([
            'text' => ['nullable', 'string', 'max:3800', 'required_without:photo'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(ChatLog::MAX_PHOTO / 1024)],
            'reply_to' => ['nullable', 'integer'],
        ], ['text.required_without' => 'Напишите сообщение или приложите фото.']);
        $res = $log->send($c, $r->user(), $d['text'] ?? null, $r->file('photo'), $d['reply_to'] ?? null);
        DB::table('audit_logs')->insert(['actor_id' => $r->user()->id, 'club_id' => $c->club_id, 'action' => 'telegram.chat_send', 'subject' => (string) $res['id']]);
        return response()->json($res, $res['ok'] ? 200 : 502);
    }

    public function photo(Request $r, int $message)
    {
        $m = DB::table('chat_messages')->where('id', $message)->first();
        abort_unless($m && $m->photo_path, 404);
        $this->channel($r, (int) $m->channel_id);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($m->photo_path), 404);
        return response($disk->get($m->photo_path), 200, ['Content-Type' => $disk->mimeType($m->photo_path) ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'"]);
    }
}
