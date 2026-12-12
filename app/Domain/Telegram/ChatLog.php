<?php

namespace App\Domain\Telegram;

use App\Models\{TelegramChannel, User};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;

/**
 * The club's Telegram group mirrored inside C+club. The poller stores what people write in the
 * group (the bot must be an admin or have privacy mode off to see ordinary messages); engineers
 * write from C+club and the bot posts it to the group under their name.
 */
final class ChatLog
{
    public const MAX_PHOTO = 10 * 1024 * 1024;
    public const KEEP_DAYS = 180;

    public function __construct(private TelegramApi $api) {}

    /** The channel a group's messages are kept under: the club's staff-group channel (intake first). */
    public static function channelFor(string $hash, string $chatId): ?TelegramChannel
    {
        return TelegramChannel::where('token_hash', $hash)->where('chat_id', $chatId)->where('enabled', true)->orderBy('id')->get()
            ->filter(fn (TelegramChannel $c) => ClubChat::isChat($c))
            ->sortBy(fn (TelegramChannel $c) => [in_array('ticket_intake', (array) $c->kinds, true) ? 0 : 1, $c->id])
            ->first();
    }

    /** A message (or an edit of one) read from the group. */
    public function ingest(string $token, string $hash, array $m, bool $edited = false): void
    {
        if (! in_array($m['chat']['type'] ?? '', ['group', 'supergroup'], true) || ! isset($m['message_id'])) return;
        $channel = self::channelFor($hash, (string) $m['chat']['id']);
        if (! $channel) return;
        $fromBot = ! empty($m['from']['is_bot']);
        $kind = $fromBot ? 'bot' : 'in';
        $text = self::text($m);
        if ($text === null && ! self::photoId($m)) return;

        $existing = DB::table('chat_messages')->where('channel_id', $channel->id)->where('tg_message_id', (int) $m['message_id'])->first();
        if ($existing) {
            if ($edited) DB::table('chat_messages')->where('id', $existing->id)->update(['text' => $text, 'edited_at' => now(), 'updated_at' => now()]);
            return;
        }
        $photo = $this->photo($token, $m);
        $system = isset($m['new_chat_members']) || isset($m['left_chat_member']);
        DB::table('chat_messages')->insertOrIgnore([
            'channel_id' => $channel->id, 'club_id' => $channel->club_id, 'tg_message_id' => (int) $m['message_id'],
            'reply_to_tg' => isset($m['reply_to_message']['message_id']) ? (int) $m['reply_to_message']['message_id'] : null,
            'kind' => $system ? 'system' : $kind, 'author' => self::who($m['from'] ?? []), 'text' => $text, 'photo_path' => $photo,
            'edited_at' => $edited ? now() : null,
            'created_at' => isset($m['date']) ? date('Y-m-d H:i:s', (int) $m['date']) : now(), 'updated_at' => now(),
        ]);
    }

    /** A message the bot itself posted to a group (notices, «Заявка принята»): Telegram does not echo those back. */
    public static function bot(TelegramChannel|string $channelOrHash, ?string $chatId, $messageId, string $text): void
    {
        $channel = $channelOrHash instanceof TelegramChannel
            ? (ClubChat::isChat($channelOrHash) ? self::channelFor($channelOrHash->token_hash, (string) $channelOrHash->chat_id) : null)
            : self::channelFor($channelOrHash, (string) $chatId);
        if (! $channel || ! is_numeric($messageId)) return;
        DB::table('chat_messages')->insertOrIgnore(['channel_id' => $channel->id, 'club_id' => $channel->club_id, 'tg_message_id' => (int) $messageId,
            'kind' => 'bot', 'author' => 'Бот C+club', 'text' => mb_substr($text, 0, 4000), 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Posts a message from C+club to the group under the engineer's name.
     * @return array{ok:bool, id:int, error:?string}
     */
    public function send(TelegramChannel $channel, User $user, ?string $text, ?UploadedFile $photo, ?int $replyToId): array
    {
        $text = $text !== null ? trim($text) : null;
        $reply = $replyToId ? DB::table('chat_messages')->where('channel_id', $channel->id)->where('id', $replyToId)->value('tg_message_id') : null;
        $path = null; $bytes = null;
        if ($photo) {
            $bytes = (string) file_get_contents($photo->getRealPath());
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)] ?? 'jpg';
            $path = 'chat/'.$channel->id.'/'.Str::uuid().'.'.$ext;
            Storage::disk('local')->put($path, $bytes);
        }
        $id = DB::table('chat_messages')->insertGetId(['channel_id' => $channel->id, 'club_id' => $channel->club_id, 'reply_to_tg' => $reply,
            'kind' => 'out', 'user_id' => $user->id, 'author' => mb_substr($user->name, 0, 120), 'text' => $text ?: null, 'photo_path' => $path,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        $head = '<b>'.e($user->name).'</b> · C+club';
        $body = $text ? "\n".e($text) : '';
        $params = ['chat_id' => $channel->chat_id, 'parse_mode' => 'HTML'];
        $replyParams = $reply ? ['message_id' => (int) $reply, 'allow_sending_without_reply' => true] : null;
        if ($bytes !== null) {
            if ($replyParams) $params['reply_parameters'] = json_encode($replyParams);
            $r = $this->api->upload($channel->bot_token, 'sendPhoto', $params + ['caption' => mb_substr($head.$body, 0, 1024)], 'photo', $bytes, basename($path));
        } else {
            if ($replyParams) $params['reply_parameters'] = $replyParams;
            $r = $this->api->call($channel->bot_token, 'sendMessage', $params + ['text' => mb_substr($head.$body, 0, 4096)]);
        }

        $ok = $r['ok'] && isset($r['result']['message_id']);
        DB::table('chat_messages')->where('id', $id)->update(['status' => $ok ? 'sent' : 'failed', 'updated_at' => now(),
            'tg_message_id' => $ok ? (int) $r['result']['message_id'] : null]);
        $error = $ok ? null : match (true) {
            ($r['status'] ?? null) === 429 => 'Telegram просит подождать. Попробуйте через минуту.',
            ($r['status'] ?? null) === 403 => 'Бота удалили из группы или у него нет права писать.',
            ! empty($r['ambiguous']) => 'Telegram не ответил. Проверьте группу: сообщение могло уйти.',
            default => 'Telegram не принял сообщение'.(! empty($r['description']) ? ': '.$r['description'] : '.'),
        };
        return ['ok' => $ok, 'id' => $id, 'error' => $error];
    }

    /** Messages older than KEEP_DAYS and their photos are removed. */
    public static function prune(): int
    {
        $n = 0;
        DB::table('chat_messages')->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->orderBy('id')->chunkById(500, function ($rows) use (&$n) {
            $paths = $rows->pluck('photo_path')->filter()->all();
            if ($paths) Storage::disk('local')->delete($paths);
            $n += DB::table('chat_messages')->whereIn('id', $rows->pluck('id'))->delete();
        });
        return $n;
    }

    private static function who(array $from): string
    {
        $name = trim(($from['first_name'] ?? '').' '.($from['last_name'] ?? ''));
        if ($name === '' && isset($from['username'])) $name = '@'.$from['username'];
        return mb_substr($name !== '' ? $name : 'Участник группы', 0, 120);
    }

    private static function text(array $m): ?string
    {
        $t = $m['text'] ?? $m['caption'] ?? null;
        if (is_string($t) && trim($t) !== '') return mb_substr($t, 0, 8000);
        return match (true) {
            isset($m['new_chat_members']) => 'вступил(а) в группу',
            isset($m['left_chat_member']) => 'покинул(а) группу',
            isset($m['sticker']) => trim(($m['sticker']['emoji'] ?? '').' стикер'),
            isset($m['voice']) => '🎤 голосовое сообщение',
            isset($m['video_note']) => '⏺ видеосообщение',
            isset($m['video']) => '🎬 видео',
            isset($m['audio']) => '🎵 аудио',
            isset($m['document']) && ! self::photoId($m) => '📎 '.mb_substr((string) ($m['document']['file_name'] ?? 'файл'), 0, 200),
            isset($m['location']) => '📍 геопозиция',
            isset($m['contact']) => '👤 контакт',
            isset($m['poll']) => '📊 опрос: '.mb_substr((string) ($m['poll']['question'] ?? ''), 0, 300),
            default => null,
        };
    }

    private static function photoId(array $m): ?array
    {
        if (! empty($m['photo']) && is_array($m['photo'])) {
            $p = end($m['photo']);
            return isset($p['file_id']) ? ['id' => (string) $p['file_id'], 'size' => (int) ($p['file_size'] ?? 0)] : null;
        }
        if (isset($m['document']['file_id']) && str_starts_with((string) ($m['document']['mime_type'] ?? ''), 'image/')) {
            return ['id' => (string) $m['document']['file_id'], 'size' => (int) ($m['document']['file_size'] ?? 0)];
        }
        return null;
    }

    private function photo(string $token, array $m): ?string
    {
        $p = self::photoId($m);
        if (! $p || $p['size'] > self::MAX_PHOTO) return null;
        $bytes = $this->api->download($token, $p['id'], self::MAX_PHOTO);
        if ($bytes === null) return null;
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)] ?? null;
        if (! $ext) return null;
        $path = 'chat/in/'.Str::uuid().'.'.$ext;
        Storage::disk('local')->put($path, $bytes);
        return $path;
    }
}
