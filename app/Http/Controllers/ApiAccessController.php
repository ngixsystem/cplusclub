<?php

namespace App\Http\Controllers;

use App\Models\{ApiClient, Club};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Owner-only management of API tokens for external systems (read scopes, and limited writes). */
class ApiAccessController extends Controller
{
    private function owner(Request $r): void
    {
        abort_unless($r->user()->active && $r->user()->role === 'owner', 403);
    }

    public function index(Request $r)
    {
        $this->owner($r);
        $day = DB::table('api_requests')->where('created_at', '>=', now()->subDay())
            ->selectRaw('api_client_id, count(*) as n, count(*) filter (where status >= 400) as errors')->groupBy('api_client_id')->get()->keyBy('api_client_id');
        $clients = ApiClient::with('club:id,name')->orderByRaw('revoked_at is not null')->orderByDesc('id')->get()->map(fn ($c) => [
            'id' => $c->id, 'name' => $c->name, 'club' => $c->club?->name, 'hint' => '…'.$c->token_hint, 'ips' => $c->ips(), 'scopes' => $c->scopes,
            'last_used_at' => $c->last_used_at, 'last_ip' => $c->last_ip, 'revoked_at' => $c->revoked_at, 'created_at' => $c->created_at,
            'requests_24h' => (int) ($day[$c->id]->n ?? 0), 'errors_24h' => (int) ($day[$c->id]->errors ?? 0),
            'bonus_per_op' => $c->bonus_per_op, 'bonus_per_day' => $c->bonus_per_day, 'writes_paused_at' => $c->writes_paused_at,
            'bonus_today' => (int) DB::table('api_write_ops')->where('api_client_id', $c->id)->where('kind', 'bonus')->whereIn('status', ['pending', 'done', 'unknown'])
                ->where('created_at', '>=', now($c->club?->timezone ?: 'Asia/Tashkent')->startOfDay()->utc())->sum('amount'),
        ]);
        $writes = DB::table('api_write_ops as w')->join('api_clients as c', 'c.id', '=', 'w.api_client_id')
            ->select('w.id', 'c.name', 'w.kind', 'w.member_account', 'w.amount', 'w.comment', 'w.status', 'w.error', 'w.idempotency_key', 'w.created_at')
            ->orderByDesc('w.id')->limit(50)->get();
        $log = DB::table('api_requests as q')->join('api_clients as c', 'c.id', '=', 'q.api_client_id')
            ->select('q.id', 'c.name', 'q.method', 'q.path', 'q.status', 'q.ip', 'q.ms', 'q.created_at')->orderByDesc('q.id')->limit(30)->get();
        return Inertia::render('ApiAccess', ['clients' => $clients, 'log' => $log, 'writes' => $writes, 'writeScopes' => ApiClient::WRITE_SCOPES, 'clubs' => Club::orderBy('name')->get(['id', 'name']),
            'scopes' => ApiClient::SCOPES, 'baseUrl' => rtrim(config('app.url'), '/').'/api/ext/v1', 'newToken' => session('newToken')]);
    }

    public function store(Request $r)
    {
        $this->owner($r);
        $d = $r->validate(['name' => 'required|string|max:120', 'club_id' => 'required|integer|exists:clubs,id',
            'allowed_ips' => ['nullable', 'string', 'max:500', function ($attr, $value, $fail) {
                foreach (array_filter(array_map('trim', explode(',', (string) $value))) as $ip) {
                    $addr = explode('/', $ip)[0];
                    if (! filter_var($addr, FILTER_VALIDATE_IP)) $fail('Неверный IP-адрес: '.$ip);
                }
            }],
            'scopes' => 'required|array|min:1', 'scopes.*' => [Rule::in(ApiClient::SCOPES)]]);
        $scopes = array_values(array_unique($d['scopes']));
        [$client, $token] = ApiClient::issue(['name' => $d['name'], 'club_id' => $d['club_id'], 'scopes' => $scopes,
            'bonus_per_op' => in_array('bonus', $scopes, true) ? self::BONUS_PER_OP : null, 'bonus_per_day' => in_array('bonus', $scopes, true) ? self::BONUS_PER_DAY : null,
            'allowed_ips' => implode(',', array_filter(array_map('trim', explode(',', (string) ($d['allowed_ips'] ?? ''))))) ?: null, 'created_by' => $r->user()->id]);
        DB::table('audit_logs')->insert(['actor_id' => $r->user()->id, 'club_id' => $client->club_id, 'action' => 'api_client.create', 'subject' => (string) $client->id]);
        return back()->with(['success' => 'Токен создан. Скопируйте его сейчас — повторно он не показывается.', 'newToken' => ['id' => $client->id, 'token' => $token]]);
    }

    /** Change what an existing token may read (the token itself stays the same). */
    public function scopes(Request $r, ApiClient $client)
    {
        $this->owner($r);
        abort_if($client->revoked_at, 409, 'Токен отозван.');
        $d = $r->validate(['scopes' => 'required|array|min:1', 'scopes.*' => [Rule::in(ApiClient::SCOPES)]]);
        $client->scopes = array_values(array_unique($d['scopes']));
        self::defaultLimits($client);
        $client->save();
        DB::table('audit_logs')->insert(['actor_id' => $r->user()->id, 'club_id' => $client->club_id, 'action' => 'api_client.scopes', 'subject' => (string) $client->id]);
        return back()->with('success', 'Доступ токена обновлён.');
    }

    public const BONUS_PER_OP = 20000;
    public const BONUS_PER_DAY = 500000;

    private static function defaultLimits(ApiClient $c): void
    {
        if (in_array('bonus', $c->scopes ?? [], true) && (! $c->bonus_per_op || ! $c->bonus_per_day)) {
            $c->bonus_per_op ??= self::BONUS_PER_OP;
            $c->bonus_per_day ??= self::BONUS_PER_DAY;
        }
    }

    /** Bonus limits of a token (club currency): one operation and per day. */
    public function limits(Request $r, ApiClient $client)
    {
        $this->owner($r);
        abort_if($client->revoked_at, 409, 'Токен отозван.');
        $d = $r->validate(['bonus_per_op' => 'required|integer|min:1|max:100000000', 'bonus_per_day' => 'required|integer|min:1|max:1000000000|gte:bonus_per_op'],
            ['bonus_per_day.gte' => 'Суточный лимит не может быть меньше лимита на одно начисление.']);
        $client->bonus_per_op = $d['bonus_per_op']; $client->bonus_per_day = $d['bonus_per_day'];
        $client->save();
        DB::table('audit_logs')->insert(['actor_id' => $r->user()->id, 'club_id' => $client->club_id, 'action' => 'api_client.limits', 'subject' => $client->id.':'.$d['bonus_per_op'].'/'.$d['bonus_per_day']]);
        return back()->with('success', 'Лимиты обновлены.');
    }

    /** Emergency stop for writes (reads keep working); the same button resumes. */
    public function pause(Request $r, ApiClient $client)
    {
        $this->owner($r);
        $client->writes_paused_at = $client->writes_paused_at ? null : now();
        $client->save();
        DB::table('audit_logs')->insert(['actor_id' => $r->user()->id, 'club_id' => $client->club_id, 'action' => $client->writes_paused_at ? 'api_client.writes_paused' : 'api_client.writes_resumed', 'subject' => (string) $client->id]);
        return back()->with('success', $client->writes_paused_at ? 'Запись через API остановлена. Чтение продолжает работать.' : 'Запись через API снова разрешена.');
    }

    public function revoke(Request $r, ApiClient $client)
    {
        $this->owner($r);
        if (! $client->revoked_at) { $client->revoked_at = now(); $client->save(); }
        DB::table('audit_logs')->insert(['actor_id' => $r->user()->id, 'club_id' => $client->club_id, 'action' => 'api_client.revoke', 'subject' => (string) $client->id]);
        return back()->with('success', 'Токен отозван: запросы с ним больше не принимаются.');
    }
}
