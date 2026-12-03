<?php

namespace App\Domain\Icafe;

use App\Models\{ApiClient, Club};
use Illuminate\Support\Facades\DB;

/**
 * Writes an external system (the SPOT guest bot) may make in the club's iCafeCloud:
 * find a member by phone, create a member, add bonus. Bonus is the club's money, so every
 * bonus goes through a per-operation and a per-day limit, an idempotency key, the
 * api_write_ops journal and a Telegram notice to the owner.
 */
final class MemberWrites
{
    public function __construct(private Client $icafe) {}

    /** Last 9 digits: 998 90 123 45 67, +998901234567 and 901234567 are the same phone. */
    public static function phoneKey(?string $phone): ?string
    {
        $d = preg_replace('/\D/', '', (string) $phone);
        return strlen($d) >= 9 ? substr($d, -9) : null;
    }

    /** @return list<array{member_id:int, member_account:string, name:?string, balance:float, bonus:float}> */
    public function findByPhone(Club $club, string $phone): array
    {
        $key = self::phoneKey($phone);
        if (! $key) return [];
        $found = [];
        // iCafeCloud has no exact phone filter: search by the digits and keep exact matches only.
        for ($page = 1; $page <= 3; $page++) {
            $data = $this->icafe->get((int) $club->icafe_license, $club->icafe_token, 'members',
                ['search_text' => $key, 'search_field' => 'member_phone', 'page' => $page]);
            foreach ((array) ($data['members'] ?? []) as $m) {
                if (self::phoneKey($m['member_phone'] ?? null) !== $key) continue;
                $found[(int) $m['member_id']] = [
                    'member_id' => (int) $m['member_id'], 'member_account' => (string) $m['member_account'],
                    'name' => trim(($m['member_first_name'] ?? '').' '.($m['member_last_name'] ?? '')) ?: null,
                    'balance' => (float) ($m['member_balance'] ?? 0), 'bonus' => (float) ($m['member_balance_bonus'] ?? 0),
                ];
            }
            $paging = $data['paging_info'] ?? [];
            if (empty($paging['page_next']) || (int) ($paging['pages'] ?? 1) <= $page) break;
        }
        return array_values($found);
    }

    /**
     * @return array{status:int, body:array}
     */
    public function createMember(ApiClient $client, Club $club, string $account, string $name, string $phone, ?string $key, ?string $ip): array
    {
        if ($blocked = $this->blocked($client, 'members')) return $blocked;
        if ($existing = $this->findByPhone($club, $phone)) {
            return ['status' => 409, 'body' => ['error' => ['code' => 'phone_exists', 'message' => 'Участник с этим телефоном уже есть.'], 'member' => $existing[0]]];
        }
        $key ??= 'auto:'.hash('sha256', $account);
        $hash = hash('sha256', json_encode([$account, $name, self::phoneKey($phone)]));
        $op = $this->claim($client, $club, 'member', $key, $hash, $account, null, null, $ip);
        if (isset($op['reply'])) return $op['reply'];

        $password = (string) random_int(10000000, 99999999);
        [$first, $last] = array_pad(preg_split('/\s+/', trim($name), 2), 2, '');
        $r = $this->icafe->write((int) $club->icafe_license, $club->icafe_token, 'members', [
            'member_account' => $account, 'member_password' => $password, 'member_oauth_platform' => 'account',
            'member_first_name' => $first, 'member_last_name' => $last, 'member_phone' => preg_replace('/\D/', '', $phone),
            'member_comments' => 'Создан через API: '.$client->name, 'member_is_active' => 1,
        ]);
        if (! $r['ok']) return $this->fail($op['id'], $r, 'Не удалось создать участника');
        $result = ['member_account' => $account, 'member_id' => (int) ($r['data']['member_id'] ?? 0) ?: null];
        $this->finish($op['id'], $result);
        $this->notify($club, $client, "👤 Через API «{$client->name}» создан участник {$account} ({$name}).", 'member:'.$op['id']);
        // The password is returned once, to give to the guest; it is not stored here.
        return ['status' => 201, 'body' => ['data' => $result + ['member_password' => $password]]];
    }

    /** @return array{status:int, body:array} */
    public function addBonus(ApiClient $client, Club $club, string $account, int $amount, string $comment, string $key, ?string $ip): array
    {
        if ($blocked = $this->blocked($client, 'bonus')) return $blocked;
        if (! $client->bonus_per_op || ! $client->bonus_per_day) {
            return self::error(403, 'limits_not_set', 'Для токена не заданы лимиты бонусов — начисления отключены.');
        }
        if ($amount > $client->bonus_per_op) {
            return self::error(422, 'amount_over_limit', "Не больше {$client->bonus_per_op} за одно начисление.");
        }
        $hash = hash('sha256', json_encode([$account, $amount, $comment]));
        $op = $this->claim($client, $club, 'bonus', $key, $hash, $account, $amount, $comment, $ip, checkDaily: true);
        if (isset($op['reply'])) return $op['reply'];

        try {
            $info = $this->icafe->post((int) $club->icafe_license, $club->icafe_token, 'members/action/memberInfo', ['member_account' => $account]);
        } catch (\Throwable) {
            return $this->fail($op['id'], ['definite' => true, 'message' => 'Участник не найден'], 'Участник не найден', 404, 'member_not_found');
        }
        $memberId = (int) ($info['member_id'] ?? $info['member']['member_id'] ?? 0);
        if (! $memberId) return $this->fail($op['id'], ['definite' => true, 'message' => 'Участник не найден'], 'Участник не найден', 404, 'member_not_found');

        $r = $this->icafe->write((int) $club->icafe_license, $club->icafe_token, 'members/action/topup', [
            'topup_ids' => (string) $memberId, 'topup_value' => 0, 'topup_balance_bonus' => $amount,
            'comment' => mb_substr($comment.' · API '.$client->name.' · '.$key, 0, 200),
        ]);
        if (! $r['ok']) {
            if (! $r['definite']) {
                $this->notify($club, $client, "⚠️ Начисление бонуса {$amount} участнику {$account} через «{$client->name}» не подтверждено iCafeCloud. Проверьте баланс участника вручную.", 'bonus-unknown:'.$op['id']);
            }
            return $this->fail($op['id'], $r, 'Бонус не начислен');
        }
        $today = $this->spentToday($client, $club);
        $result = ['member_account' => $account, 'amount' => $amount, 'comment' => $comment,
            'bonus_today' => $today, 'bonus_left_today' => max(0, $client->bonus_per_day - $today)];
        $this->finish($op['id'], $result);
        $this->notify($club, $client, "🎁 Бонус через API «{$client->name}»: {$account} +{$amount} ({$comment}). За сутки: {$today} из {$client->bonus_per_day}.", 'bonus:'.$op['id']);
        return ['status' => 201, 'body' => ['data' => $result]];
    }

    private function blocked(ApiClient $client, string $scope): ?array
    {
        if ($client->writes_paused_at) return self::error(423, 'writes_paused', 'Запись через API остановлена владельцем клуба.');
        if (! in_array($scope, $client->scopes ?? [], true)) return self::error(403, 'scope_denied', 'У токена нет доступа к этому разделу.');
        return null;
    }

    /**
     * Takes the idempotency key under a lock on the client row (serialises concurrent writes of
     * one client, so the daily limit cannot be overrun by parallel requests).
     * @return array{id?:int, reply?:array}
     */
    private function claim(ApiClient $client, Club $club, string $kind, string $key, string $hash, ?string $account, ?int $amount, ?string $comment, ?string $ip, bool $checkDaily = false): array
    {
        return DB::transaction(function () use ($client, $club, $kind, $key, $hash, $account, $amount, $comment, $ip, $checkDaily) {
            DB::table('api_clients')->where('id', $client->id)->lockForUpdate()->first();
            $old = DB::table('api_write_ops')->where(['api_client_id' => $client->id, 'kind' => $kind, 'idempotency_key' => $key])->first();
            if ($old) {
                if ($old->request_hash !== $hash) return ['reply' => self::error(409, 'idempotency_key_reused', 'Этот idempotency_key уже использован для другого запроса.')];
                if ($old->status === 'done') return ['reply' => ['status' => 200, 'body' => ['data' => json_decode($old->result, true), 'replayed' => true]]];
                if ($old->status === 'pending') return ['reply' => self::error(409, 'in_progress', 'Запрос с этим ключом ещё выполняется.')];
                if ($old->status === 'unknown') return ['reply' => self::error(409, 'needs_manual_check', 'Результат прошлой попытки неизвестен — владелец клуба должен проверить его вручную. Не повторяйте с новым ключом.')];
            }
            if ($checkDaily && $this->spentToday($client, $club) + $amount > $client->bonus_per_day) {
                return ['reply' => self::error(429, 'daily_limit', "Достигнут суточный лимит бонусов ({$client->bonus_per_day}).")];
            }
            $row = ['request_hash' => $hash, 'member_account' => $account, 'amount' => $amount, 'comment' => $comment, 'status' => 'pending',
                'result' => null, 'error' => null, 'ip' => $ip, 'updated_at' => now()];
            if ($old) {
                DB::table('api_write_ops')->where('id', $old->id)->update($row);
                return ['id' => $old->id];
            }
            return ['id' => DB::table('api_write_ops')->insertGetId($row + ['api_client_id' => $client->id, 'club_id' => $club->id, 'kind' => $kind,
                'idempotency_key' => $key, 'created_at' => now()])];
        });
    }

    /** Bonus taken today (club time) by this client, counting writes in flight and unconfirmed ones. */
    private function spentToday(ApiClient $client, Club $club): int
    {
        $from = now($club->timezone ?: 'Asia/Tashkent')->startOfDay()->utc();
        return (int) DB::table('api_write_ops')->where('api_client_id', $client->id)->where('kind', 'bonus')
            ->whereIn('status', ['pending', 'done', 'unknown'])->where('created_at', '>=', $from)->sum('amount');
    }

    private function finish(int $id, array $result): void
    {
        DB::table('api_write_ops')->where('id', $id)->update(['status' => 'done', 'result' => json_encode($result, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
    }

    private function fail(int $id, array $r, string $what, int $status = 502, string $code = 'upstream_rejected'): array
    {
        $definite = $r['definite'] ?? true;
        DB::table('api_write_ops')->where('id', $id)->update(['status' => $definite ? 'failed' : 'unknown',
            'error' => mb_substr((string) ($r['message'] ?? $what), 0, 300), 'updated_at' => now()]);
        if (! $definite) return self::error(502, 'result_unknown', $what.': iCafeCloud не ответил, результат неизвестен. Повторять нельзя — владелец проверит вручную.');
        return self::error($status, $code, $what.($r['message'] ?? null ? ': '.$r['message'] : '.'));
    }

    private function notify(Club $club, ApiClient $client, string $message, string $dedup): void
    {
        DB::table('outbox_events')->insertOrIgnore(['club_id' => $club->id, 'kind' => 'api_write', 'dedup_key' => 'api-write:'.$dedup,
            'payload' => json_encode(['message' => $message, 'client' => $client->name], JSON_UNESCAPED_UNICODE), 'created_at' => now()]);
    }

    private static function error(int $status, string $code, string $message): array
    {
        return ['status' => $status, 'body' => ['error' => ['code' => $code, 'message' => $message]]];
    }
}
