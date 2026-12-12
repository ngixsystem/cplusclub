<?php

namespace App\Domain\Telegram;

use App\Models\{Club, TelegramChannel, User};
use App\Domain\Access\ClubAccess;
use Illuminate\Support\Facades\DB;

/**
 * The club's Telegram staff group (the ticket-intake group if there is one), opened from C+club with one
 * click. The link is a public t.me/username when the group has one, otherwise an invite link
 * the bot creates once (it must be an admin with "invite users"), or one the owner pasted.
 */
final class ClubChat
{
    public function __construct(private TelegramApi $api) {}

    /** Subscriptions with money in them: a channel that has any of them is the owner's, not a staff chat. */
    public const FINANCE = ['daily_digest', 'cash_anomaly', 'api_write', 'monthly_deck'];

    /** A staff group of the club: enabled, a group chat (negative id), no money subscriptions. */
    public static function isChat(TelegramChannel $c): bool
    {
        return $c->enabled && str_starts_with((string) $c->chat_id, '-') && ! array_intersect(self::FINANCE, (array) $c->kinds);
    }

    /** Club groups the user may open (one per club; the ticket-intake group first). @return list<array{id:int, club_id:int, club:string, title:string, unread:int}> */
    public static function forUser(User $user): array
    {
        if (! $user->active) return [];
        $clubIds = ClubAccess::filter(Club::query(), $user, 'id')->pluck('id');
        return TelegramChannel::query()->whereIn('club_id', $clubIds)->where('enabled', true)->orderBy('club_id')->orderBy('id')->get()
            ->filter(fn (TelegramChannel $c) => self::isChat($c))
            ->sortBy(fn (TelegramChannel $c) => [$c->club_id, in_array('ticket_intake', (array) $c->kinds, true) ? 0 : 1, $c->id])
            ->unique('club_id')
            ->map(function (TelegramChannel $c) use ($user) {
                $title = DB::table('telegram_seen_chats')->where('token_hash', $c->token_hash)->where('chat_id', $c->chat_id)->value('title');
                $read = (int) DB::table('chat_reads')->where('user_id', $user->id)->where('channel_id', $c->id)->value('last_id');
                $unread = DB::table('chat_messages')->where('channel_id', $c->id)->where('id', '>', $read)->whereIn('kind', ['in', 'out'])
                    ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->limit(100)->count();
                return ['id' => $c->id, 'club_id' => $c->club_id, 'club' => (string) DB::table('clubs')->where('id', $c->club_id)->value('name'), 'title' => $title ?: $c->name, 'unread' => $unread];
            })->values()->all();
    }

    /** @return array{link:?string, error:?string} */
    public function link(TelegramChannel $c): array
    {
        if ($c->invite_link) return ['link' => $c->invite_link, 'error' => null];
        $chat = $this->api->call($c->bot_token, 'getChat', ['chat_id' => $c->chat_id]);
        $username = $chat['ok'] ? ($chat['result']['username'] ?? null) : null;
        if ($username) return $this->remember($c, 'https://t.me/'.$username);
        if ($chat['ok'] && ! empty($chat['result']['invite_link'])) return $this->remember($c, (string) $chat['result']['invite_link']);
        $made = $this->api->call($c->bot_token, 'createChatInviteLink', ['chat_id' => $c->chat_id, 'name' => 'C+club']);
        if ($made['ok'] && ! empty($made['result']['invite_link'])) return $this->remember($c, (string) $made['result']['invite_link']);
        $c->forceFill(['invite_error' => mb_substr('Бот не смог создать ссылку: '.($made['description'] ?? $chat['description'] ?? 'нет ответа Telegram'), 0, 300)])->save();
        return ['link' => null, 'error' => $c->invite_error];
    }

    private function remember(TelegramChannel $c, string $link): array
    {
        $c->forceFill(['invite_link' => $link, 'invite_error' => null])->save();
        return ['link' => $link, 'error' => null];
    }

    public static function validLink(string $link): bool
    {
        return (bool) preg_match('#^https://t\.me/(\+[A-Za-z0-9_-]{8,}|joinchat/[A-Za-z0-9_-]{8,}|[A-Za-z][A-Za-z0-9_]{4,31})$#', $link);
    }
}
