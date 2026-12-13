<?php

namespace App\Http\Controllers;

use App\Domain\Access\ClubAccess;
use App\Models\{Club, GameServer};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Gate};

/**
 * Steam auto-update script on the club game server: it asks which games to update now (config),
 * reports what is installed and each update it ran (report). Owners issue a token; staff can
 * press «Обновить сейчас» for a game.
 */
class GameServerController extends Controller
{
    private const REQUEST_TTL_MIN = 120;

    /* ---------- script API (Bearer ccg_ token) ---------- */

    private function server(Request $r): GameServer
    {
        $s = GameServer::findByToken($r->bearerToken());
        abort_unless($s, 401, 'Неверный токен сервера игр.');
        $s->forceFill(['last_seen_at' => now(), 'last_ip' => $r->ip(),
            'hostname' => $r->header('X-Agent-Host') ? mb_substr((string) $r->header('X-Agent-Host'), 0, 120) : $s->hostname])->save();
        return $s;
    }

    /** The served script (API address filled in) and its hash, so the script can update itself. */
    public static function scriptText(): string
    {
        $ps = (string) file_get_contents(resource_path('scripts/steam-autoupdate.ps1'));
        $ps = preg_replace('/^\xEF\xBB\xBF/', '', $ps);
        return str_replace('__API__', rtrim(config('app.url'), '/'), str_replace("\r\n", "\n", $ps));
    }

    public function config(Request $r)
    {
        $s = $this->server($r);
        $force = DB::table('server_games')->where('game_server_id', $s->id)->whereNotNull('update_requested_at')
            ->where('update_requested_at', '>', now()->subMinutes(self::REQUEST_TTL_MIN))->where('source', 'steam')->whereNotNull('app_id')->pluck('app_id')->map(fn ($v) => (int) $v)->values();
        return response()->json(['force' => $force,
            'script' => ['sha256' => hash('sha256', self::scriptText()), 'url' => rtrim(config('app.url'), '/').'/game-agent/steam-autoupdate.ps1']]);
    }

    public function report(Request $r)
    {
        $s = $this->server($r);
        $d = $r->validate([
            'games' => 'present|array|max:1000',
            'games.*.source' => 'nullable|in:steam,riot,lesta,wargaming',
            'games.*.key' => 'nullable|string|max:80',
            'games.*.app_id' => 'nullable|required_without:games.*.key|integer|min:1',
            'games.*.name' => 'nullable|string|max:300',
            'games.*.build' => 'nullable|string|max:30',
            'games.*.latest' => 'nullable|string|max:30',
            'games.*.state' => 'required|in:ok,outdated,queued,updating,failed,unknown,not_owned',
            'games.*.error' => 'nullable|string|max:1000',
            'events' => 'nullable|array|max:200',
            'events.*.source' => 'nullable|in:steam,riot,lesta,wargaming',
            'events.*.key' => 'nullable|string|max:80',
            'events.*.app_id' => 'nullable|required_without:events.*.key|integer|min:1',
            'events.*.ok' => 'required|boolean',
            'events.*.from' => 'nullable|string|max:30',
            'events.*.to' => 'nullable|string|max:30',
            'events.*.minutes' => 'nullable|numeric|min:0|max:10000',
            'events.*.message' => 'nullable|string|max:1000',
            'complete' => 'nullable|boolean',
            'launchers' => 'nullable|array|max:10',
            'launchers.*.key' => 'required|in:riot,lesta,wargaming',
            'launchers.*.name' => 'required|string|max:60',
            'launchers.*.running' => 'required|boolean',
            'launchers.*.auto_update' => 'nullable|boolean',
        ]);
        // Older scripts send Steam games by app_id only.
        $norm = fn (array $g) => ['source' => $g['source'] ?? 'steam', 'key' => (string) ($g['key'] ?? $g['app_id'])] + $g;
        $d['games'] = array_map($norm, $d['games']);
        $d['events'] = array_map($norm, $d['events'] ?? []);
        if (array_key_exists('launchers', $d)) $s->forceFill(['launchers' => $d['launchers']])->save();
        $now = now();
        $club = (string) DB::table('clubs')->where('id', $s->club_id)->value('name');
        DB::transaction(function () use ($s, $d, $now) {
            foreach ($d['games'] as $g) {
                $row = ['name' => mb_substr((string) ($g['name'] ?? $g['key']), 0, 200), 'installed_build' => $g['build'] ?? null,
                    'latest_build' => $g['latest'] ?? null, 'state' => $g['state'], 'error' => isset($g['error']) ? mb_substr($g['error'], 0, 300) : null, 'updated_at' => $now];
                if ($g['state'] !== 'updating') $row += ['progress' => null, 'progress_done' => null, 'progress_total' => null, 'progress_stage' => null, 'progress_at' => null];
                $n = DB::table('server_games')->where('game_server_id', $s->id)->where('source', $g['source'])->where('game_key', $g['key'])->update($row);
                if (! $n) DB::table('server_games')->insert($row + ['game_server_id' => $s->id, 'club_id' => $s->club_id, 'source' => $g['source'], 'game_key' => $g['key'],
                    'app_id' => $g['source'] === 'steam' ? ($g['app_id'] ?? (ctype_digit($g['key']) ? (int) $g['key'] : null)) : null, 'created_at' => $now]);
            }
            // A full report lists every game on the server: the ones missing were uninstalled.
            if (! empty($d['complete'])) {
                $keep = array_map(fn ($g) => $g['source'].':'.$g['key'], $d['games']) ?: ['-'];
                DB::table('server_games')->where('game_server_id', $s->id)->whereRaw("source || ':' || game_key not in (".implode(',', array_fill(0, count($keep), '?')).')', $keep)->delete();
            }
        });

        foreach ($d['events'] as $e) {
            $game = DB::table('server_games')->where('game_server_id', $s->id)->where('source', $e['source'])->where('game_key', $e['key'])->first();
            $name = $game->name ?? $e['key'];
            $upd = ['update_requested_at' => null, 'update_requested_by' => null];
            if ($e['ok']) $upd += ['updated_build_at' => $now, 'last_minutes' => isset($e['minutes']) ? round((float) $e['minutes'], 1) : null];
            DB::table('server_games')->where('game_server_id', $s->id)->where('source', $e['source'])->where('game_key', $e['key'])->update($upd);

            $msg = $e['ok']
                ? '🎮 '.$name.' обновлена на сервере '.$club.(isset($e['to']) ? ' · сборка '.$e['to'] : '').(isset($e['minutes']) ? ' · '.self::mins((float) $e['minutes']) : '').'.'
                    ."\nЕсли игра на ПК не видит обновление, перезагрузите ПК."
                : '⚠️ '.$name.' не обновилась на сервере '.$club.'.'.(! empty($e['message']) ? "\n".mb_substr($e['message'], 0, 400) : '');
            DB::table('outbox_events')->insertOrIgnore(['club_id' => $s->club_id, 'kind' => 'game_update',
                'dedup_key' => 'game-update:'.$s->id.':'.$e['source'].':'.$e['key'].':'.($e['to'] ?? '-').':'.($e['ok'] ? 'ok' : 'fail'),
                'payload' => json_encode(['source' => $e['source'], 'key' => $e['key'], 'ok' => $e['ok'], 'from' => $e['from'] ?? null, 'to' => $e['to'] ?? null, 'message' => $msg],
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'created_at' => $now]);
        }
        return response()->json(['ok' => true]);
    }

    /** Progress of the SteamCMD update running now: percent, bytes and stage. */
    public function progress(Request $r)
    {
        $s = $this->server($r);
        $d = $r->validate([
            'source' => 'nullable|in:steam,riot,lesta,wargaming', 'key' => 'required|string|max:80',
            'progress' => 'required|numeric|min:0|max:100', 'done' => 'nullable|integer|min:0', 'total' => 'nullable|integer|min:0',
            'stage' => 'nullable|string|max:40',
        ]);
        $stage = match (true) {
            str_contains((string) ($d['stage'] ?? ''), 'download') => 'download',
            str_contains((string) ($d['stage'] ?? ''), 'verif'), str_contains((string) ($d['stage'] ?? ''), 'validat') => 'verify',
            str_contains((string) ($d['stage'] ?? ''), 'prealloc') => 'prepare',
            str_contains((string) ($d['stage'] ?? ''), 'commit') => 'install',
            default => 'other',
        };
        DB::table('server_games')->where('game_server_id', $s->id)->where('source', $d['source'] ?? 'steam')->where('game_key', $d['key'])
            ->update(['state' => 'updating', 'progress' => round((float) $d['progress'], 2), 'progress_done' => $d['done'] ?? null,
                'progress_total' => $d['total'] ?? null, 'progress_stage' => $stage, 'progress_at' => now()]);
        return response()->json(['ok' => true]);
    }

    private static function mins(float $m): string
    {
        return $m < 1 ? 'меньше минуты' : (int) round($m).' мин';
    }

    /* ---------- admin ---------- */

    public function issue(Request $r, Club $club)
    {
        Gate::authorize('update', $club);
        $d = $r->validate(['name' => 'nullable|string|max:120']);
        [$server, $token] = GameServer::issue($club->id, $d['name'] ?: 'Игровой сервер');
        DB::table('audit_logs')->insert(['actor_id' => $r->user()->id, 'club_id' => $club->id, 'action' => 'game_server.issue', 'subject' => (string) $server->id]);
        $url = rtrim(config('app.url'), '/').'/game-agent/steam-autoupdate.ps1';
        return back()->with('gameInstall', ['club_id' => $club->id,
            'command' => "& ([scriptblock]::Create((irm '{$url}'))) -Install -Token '{$token}'"]);
    }

    public function revoke(Request $r, Club $club, GameServer $server)
    {
        Gate::authorize('update', $club);
        abort_unless($server->club_id === $club->id, 404);
        $server->forceFill(['revoked_at' => now()])->save();
        DB::table('audit_logs')->insert(['actor_id' => $r->user()->id, 'club_id' => $club->id, 'action' => 'game_server.revoke', 'subject' => (string) $server->id]);
        return back()->with('success', 'Сервер отключён: скрипт больше не сможет отправлять данные.');
    }

    /** «Обновить сейчас»: the script picks it up on its next check (within a few minutes). */
    public function requestUpdate(Request $r, int $game)
    {
        $g = DB::table('server_games')->where('id', $game)->first();
        abort_unless($g, 404);
        Gate::authorize('view', Club::findOrFail($g->club_id));
        abort_if($r->user()->role === 'representative', 403);
        abort_if($g->source !== 'steam', 422, 'Эту игру обновляет её лаунчер — запустить обновление по команде нельзя.');
        DB::table('server_games')->where('id', $g->id)->update(['update_requested_at' => now(), 'update_requested_by' => $r->user()->id]);
        DB::table('audit_logs')->insert(['actor_id' => $r->user()->id, 'club_id' => $g->club_id, 'action' => 'game_server.update_request', 'subject' => (string) $g->id]);
        return back()->with('success', $g->name.': обновление запустится при следующей проверке, в течение нескольких минут.');
    }

    /** Public: the script itself (no secrets; the token is passed on the command line). */
    public function script()
    {
        return response(self::scriptText(), 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /** Servers and their games for the Updates page. */
    public static function pageData(\App\Models\User $user): array
    {
        $ids = ClubAccess::filter(Club::query(), $user, 'id')->pluck('id');
        $servers = GameServer::whereIn('club_id', $ids)->whereNull('revoked_at')->orderBy('club_id')->orderBy('id')->get();
        $games = DB::table('server_games')->whereIn('game_server_id', $servers->pluck('id'))
            ->orderByRaw("case state when 'updating' then 0 when 'queued' then 1 when 'failed' then 2 when 'outdated' then 3 when 'unknown' then 4 when 'ok' then 5 else 6 end")->orderBy('name')->get()->groupBy('game_server_id');
        return $servers->map(fn (GameServer $s) => [
            'id' => $s->id, 'club_id' => $s->club_id, 'name' => $s->name, 'hostname' => $s->hostname, 'launchers' => $s->launchers ?? [],
            'last_seen_at' => $s->last_seen_at?->toIso8601String(), 'online' => $s->last_seen_at && $s->last_seen_at->gt(now()->subMinutes(15)),
            'busy' => ($games[$s->id] ?? collect())->contains(fn ($g) => in_array($g->state, ['updating', 'queued'], true)),
            'games' => ($games[$s->id] ?? collect())->map(fn ($g) => [
                'id' => $g->id, 'app_id' => $g->app_id, 'source' => $g->source, 'name' => $g->name, 'installed' => $g->installed_build, 'latest' => $g->latest_build,
                'state' => $g->state, 'error' => $g->error, 'updated_at' => $g->updated_build_at ? \Illuminate\Support\Carbon::parse($g->updated_build_at)->toIso8601String() : null,
                'minutes' => $g->last_minutes !== null ? (float) $g->last_minutes : null,
                'progress' => $g->state === 'updating' && $g->progress !== null ? ['pct' => (float) $g->progress, 'done' => $g->progress_done !== null ? (int) $g->progress_done : null,
                    'total' => $g->progress_total !== null ? (int) $g->progress_total : null, 'stage' => $g->progress_stage,
                    'at' => $g->progress_at ? \Illuminate\Support\Carbon::parse($g->progress_at)->toIso8601String() : null] : null,
                'requested' => $g->update_requested_at !== null && \Illuminate\Support\Carbon::parse($g->update_requested_at)->gt(now()->subMinutes(self::REQUEST_TTL_MIN)),
            ])->values(),
        ])->values()->all();
    }
}
