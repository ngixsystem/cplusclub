<?php

namespace App\Domain\Games;

use Illuminate\Support\Facades\{Cache, Crypt, DB, Http};

/**
 * Watches Steam and CS2 and tells the club bots when something breaks and when it is back.
 *
 * Downdetector's API is sold only on its Enterprise plan, so the checks go to the sources directly:
 *  - Steam store, community and Web API — do they answer;
 *  - CS2 online from the Steam Web API: a sudden drop against the last hour means players are thrown out;
 *  - with a Steam Web API key (optional): Valve's own CS2 status — login (SessionsLogon) and matchmaking.
 * A component counts as broken after two bad checks in a row and as fixed after two good ones, so a
 * single slow answer does not wake anyone. If even the control site does not answer, our own network is
 * the problem and the round is skipped. Messages carry links to Downdetector and Steam Status.
 */
final class SteamStatus
{
    public const COMPONENTS = [
        'cs2_login' => 'CS2: вход в игру', 'cs2_matchmaking' => 'CS2: поиск матчей', 'cs2_players' => 'CS2: онлайн игроков',
        'steam_store' => 'Магазин Steam', 'steam_community' => 'Сообщество Steam', 'steam_api' => 'Steam Web API',
    ];
    public const LINKS = [
        ['Downdetector · Steam', 'https://downdetector.com/status/steam/'],
        ['Downdetector · CS2', 'https://downdetector.com/search/?q=counter-strike'],
        ['Steam Status', 'https://steamstat.us/'],
    ];
    private const KEY = 'steam_web_api_key';
    private const UA = 'C+Club status monitor';

    public static function apiKey(): ?string
    {
        $v = DB::table('app_settings')->where('key', self::KEY)->value('value');
        if (! $v) return null;
        try { return Crypt::decryptString($v); } catch (\Throwable) { return null; }
    }

    public static function setApiKey(?string $key): void
    {
        if ($key === null || $key === '') { DB::table('app_settings')->where('key', self::KEY)->delete(); return; }
        DB::table('app_settings')->upsert([['key' => self::KEY, 'value' => Crypt::encryptString($key), 'updated_at' => now()]], ['key'], ['value', 'updated_at']);
    }

    private function get(string $url, array $q = [], int $timeout = 8): ?\Illuminate\Http\Client\Response
    {
        try { return Http::withHeaders(['User-Agent' => self::UA])->connectTimeout(5)->timeout($timeout)->get($url, $q); }
        catch (\Throwable) { return null; }
    }

    /** @return array<string, array{state:string, detail:?string}>|null null when our own network is down */
    public function probe(): ?array
    {
        $control = $this->get('https://www.cloudflare.com/cdn-cgi/trace', [], 6);
        if (! $control || ! $control->successful()) return null;

        $site = function (string $url) {
            $r = $this->get($url);
            if (! $r) return ['state' => 'down', 'detail' => 'не отвечает'];
            if ($r->serverError()) return ['state' => 'down', 'detail' => 'ошибка '.$r->status()];
            return ['state' => 'ok', 'detail' => null];
        };
        $out = [
            'steam_store' => $site('https://store.steampowered.com/'),
            'steam_community' => $site('https://steamcommunity.com/'),
        ];
        $api = $this->get('https://api.steampowered.com/ISteamWebAPIUtil/GetServerInfo/v1/');
        $out['steam_api'] = $api && $api->successful() ? ['state' => 'ok', 'detail' => null] : ['state' => 'down', 'detail' => $api ? 'ошибка '.$api->status() : 'не отвечает'];
        $out['cs2_players'] = $this->players();

        if ($key = self::apiKey()) {
            $r = $this->get('https://api.steampowered.com/ICSGOServers_730/GetGameServersStatus/v1/', ['key' => $key]);
            $res = $r && $r->successful() ? $r->json('result') : null;
            if (is_array($res)) {
                $out['cs2_login'] = self::valve($res['services']['SessionsLogon'] ?? null);
                $out['cs2_matchmaking'] = self::valve($res['matchmaking']['scheduler'] ?? null);
                if (isset($res['matchmaking']['searching_players'])) $out['cs2_matchmaking']['detail'] ??= 'ищут матч: '.number_format((int) $res['matchmaking']['searching_players'], 0, ',', ' ');
            } elseif ($r && in_array($r->status(), [401, 403], true)) {
                $out['cs2_login'] = ['state' => 'unknown', 'detail' => 'Steam не принял API-ключ'];
            } elseif (($out['steam_api']['state'] ?? '') === 'ok') {
                $out['cs2_login'] = ['state' => 'down', 'detail' => 'статус CS2 не отвечает'];
            }
        }
        return $out;
    }

    /** Valve's words: normal, delayed, surge, critical, offline, idle. */
    private static function valve(?string $v): array
    {
        return match ($v) {
            'normal', 'idle', 'low', 'medium' => ['state' => 'ok', 'detail' => null],
            'delayed', 'surge', 'high' => ['state' => 'degraded', 'detail' => 'Valve: '.$v],
            null => ['state' => 'unknown', 'detail' => 'нет данных'],
            default => ['state' => 'down', 'detail' => 'Valve: '.$v],
        };
    }

    /** CS2 players online against the median of the last hour: a crash empties the servers fast. */
    private function players(): array
    {
        $r = $this->get('https://api.steampowered.com/ISteamUserStats/GetNumberOfCurrentPlayers/v1/', ['appid' => 730]);
        $n = $r && $r->successful() && $r->json('response.result') === 1 ? (int) $r->json('response.player_count') : null;
        if ($n === null) return ['state' => 'unknown', 'detail' => 'нет данных'];
        $hist = array_values(array_filter(Cache::get('steam-status:cs2-players', []), fn ($s) => $s[0] > time() - 3600));
        $old = array_column(array_filter($hist, fn ($s) => $s[0] < time() - 600), 1);
        $hist[] = [time(), $n];
        Cache::put('steam-status:cs2-players', array_slice($hist, -40), 7200);
        $fmt = number_format($n, 0, ',', ' ');
        if (count($old) < 5) return ['state' => 'ok', 'detail' => $fmt.' онлайн'];
        sort($old);
        $median = $old[intdiv(count($old), 2)];
        if ($median < 200000) return ['state' => 'ok', 'detail' => $fmt.' онлайн'];
        $ratio = $n / $median;
        $state = $ratio < 0.25 ? 'down' : ($ratio < 0.55 ? 'degraded' : 'ok');
        return ['state' => $state, 'detail' => $fmt.' онлайн'.($state !== 'ok' ? ' (час назад '.number_format($median, 0, ',', ' ').')' : '')];
    }

    /** One round: probe, confirm with two checks in a row, open / update / close the incident and notify clubs. */
    public function run(?array $probe = null): void
    {
        $probe ??= $this->probe();
        if ($probe === null) return;
        $now = now();
        foreach ($probe as $key => $p) {
            $row = DB::table('service_status')->where('key', $key)->first();
            $bad = in_array($p['state'], ['degraded', 'down'], true);
            if ($p['state'] === 'unknown') { DB::table('service_status')->upsert([['key' => $key, 'probe' => 'unknown', 'detail' => $p['detail'], 'checked_at' => $now]], ['key'], ['probe', 'detail', 'checked_at']); continue; }
            $badStreak = $bad ? (($row->bad_streak ?? 0) + 1) : 0;
            $goodStreak = $bad ? 0 : (($row->good_streak ?? 0) + 1);
            $state = $row->state ?? 'ok';
            if ($bad && $badStreak >= 2) $state = $p['state'];
            if (! $bad && $goodStreak >= 2) $state = 'ok';
            DB::table('service_status')->upsert([[
                'key' => $key, 'state' => $state, 'probe' => $p['state'], 'detail' => $p['detail'] ? mb_substr($p['detail'], 0, 300) : null,
                'bad_streak' => min($badStreak, 999), 'good_streak' => min($goodStreak, 999),
                'since' => ($row && $row->state === $state) ? $row->since : $now, 'checked_at' => $now,
            ]], ['key'], ['state', 'probe', 'detail', 'bad_streak', 'good_streak', 'since', 'checked_at']);
        }
        $this->incident();
    }

    private function incident(): void
    {
        $broken = DB::table('service_status')->whereIn('state', ['degraded', 'down'])->whereIn('key', array_keys(self::COMPONENTS))->orderBy('key')->get();
        $open = DB::table('service_incidents')->whereNull('ended_at')->orderByDesc('id')->first();
        if ($broken->isNotEmpty() && ! $open) {
            $id = DB::table('service_incidents')->insertGetId(['started_at' => now(), 'components' => json_encode($broken->pluck('key')), 'notified_at' => now()]);
            $this->notify($id, 'down', $broken);
        } elseif ($broken->isNotEmpty() && $open) {
            $known = json_decode($open->components, true) ?: [];
            $new = $broken->pluck('key')->diff($known);
            if ($new->isNotEmpty() && now()->diffInMinutes($open->notified_at) >= 15) {
                DB::table('service_incidents')->where('id', $open->id)->update(['components' => json_encode(array_values(array_unique([...$known, ...$new]))), 'notified_at' => now()]);
                $this->notify($open->id, 'worse', $broken);
            }
        } elseif ($broken->isEmpty() && $open) {
            DB::table('service_incidents')->where('id', $open->id)->update(['ended_at' => now()]);
            $this->notify($open->id, 'up', collect(), \Illuminate\Support\Carbon::parse($open->started_at));
        }
    }

    public static function message(string $phase, $broken, ?\Illuminate\Support\Carbon $since = null): string
    {
        $tz = 'Asia/Tashkent';
        if ($phase === 'up') {
            $mins = max(1, (int) round($since->diffInMinutes(now())));
            return "✅ Steam и CS2 снова работают.\nСбой длился ".($mins >= 60 ? intdiv($mins, 60).' ч '.($mins % 60).' мин' : $mins.' мин').'. Можно перезапускать игру на ПК.';
        }
        $cs = $broken->contains(fn ($b) => str_starts_with($b->key, 'cs2'));
        $lines = $broken->map(fn ($b) => '• '.self::COMPONENTS[$b->key].' — '.($b->state === 'down' ? 'не работает' : 'с перебоями').($b->detail ? " ({$b->detail})" : ''))->implode("\n");
        return ($phase === 'worse' ? '⚠️ Сбой расширился: ' : '⚠️ Проблемы на стороне ').($cs ? 'CS2 / Steam' : 'Steam').' — '.now()->timezone($tz)->format('H:i').".\n".$lines
            ."\n\nЭто не поломка в клубе: ПК и сеть перезагружать не нужно. Предупредите гостей; бот напишет, когда всё заработает.";
    }

    private function notify(int $incident, string $phase, $broken, ?\Illuminate\Support\Carbon $since = null): void
    {
        $msg = self::message($phase, $broken, $since);
        $payload = ['message' => $msg, 'phase' => $phase, 'incident' => $incident, 'links' => self::LINKS,
            'components' => $broken->map(fn ($b) => ['key' => $b->key, 'state' => $b->state, 'detail' => $b->detail])->values()->all()];
        $stamp = $phase === 'worse' ? ':'.now()->format('YmdHi') : '';
        foreach (DB::table('clubs')->pluck('id') as $club) {
            DB::table('outbox_events')->insertOrIgnore(['club_id' => $club, 'kind' => 'steam_status', 'dedup_key' => "steam-status:{$incident}:{$phase}{$stamp}:{$club}",
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'created_at' => now()]);
        }
    }

    /** Current picture for the page and the image. */
    public static function snapshot(): array
    {
        $rows = DB::table('service_status')->get()->keyBy('key');
        $items = [];
        foreach (self::COMPONENTS as $k => $name) {
            $r = $rows[$k] ?? null;
            if (! $r && str_starts_with($k, 'cs2_') && $k !== 'cs2_players' && ! self::apiKey()) continue;
            $items[] = ['key' => $k, 'name' => $name, 'state' => $r ? ($r->probe === 'unknown' && $r->state === 'ok' ? 'unknown' : $r->state) : 'unknown',
                'detail' => $r->detail ?? null, 'since' => $r->since ?? null, 'checked_at' => $r->checked_at ?? null];
        }
        return $items;
    }
}
