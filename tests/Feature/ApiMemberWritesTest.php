<?php

namespace Tests\Feature;

use App\Models\{ApiClient, Club, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

class ApiMemberWritesTest extends TestCase
{
    use RefreshDatabase;

    private Club $club;
    /** ok | reject | timeout */
    private string $topup = 'ok';
    private int $topups = 0;
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->club = Club::create(['name' => 'SPOT', 'address' => 'x']);
        $this->club->icafe_license = 555001; $this->club->icafe_token = 't'; $this->club->timezone = 'Asia/Tashkent'; $this->club->save();
        Http::fake(function ($req) {
            $url = $req->url();
            if (str_contains($url, '/members/action/topup')) {
                $this->topups++;
                return match ($this->topup) {
                    'reject' => Http::response(['code' => 400, 'message' => 'Member is disabled'], 200),
                    'timeout' => throw new ConnectionException('timeout'),
                    default => Http::response(['code' => 200, 'message' => 'success', 'data' => []]),
                };
            }
            if (str_contains($url, '/members/action/memberInfo')) {
                return $req['member_account'] === 'ghost'
                    ? Http::response(['code' => 404, 'message' => 'not found'], 200)
                    : Http::response(['code' => 200, 'data' => ['member_id' => 77]]);
            }
            if ($req->method() === 'POST' && preg_match('#/members$#', parse_url($url, PHP_URL_PATH))) {
                $this->created[] = $req->data();
                return Http::response(['code' => 200, 'message' => 'success', 'data' => ['member_id' => 91]]);
            }
            if ($req->method() === 'GET' && str_contains($url, '/members')) {
                return Http::response(['code' => 200, 'data' => ['members' => [
                    ['member_id' => 5, 'member_account' => 'ali', 'member_phone' => '+998 90 123-45-67', 'member_balance' => 1000, 'member_balance_bonus' => 0],
                    ['member_id' => 6, 'member_account' => 'vali', 'member_phone' => '998901234568', 'member_balance' => 0, 'member_balance_bonus' => 0],
                ], 'paging_info' => ['pages' => 1, 'page' => 1]]]);
            }
            return Http::response(['code' => 404], 404);
        });
    }

    private function token(array $scopes = ['members', 'bonus']): array
    {
        [$client, $token] = ApiClient::issue(['name' => 'Гостевой бот', 'club_id' => $this->club->id, 'scopes' => $scopes, 'bonus_per_op' => 20000, 'bonus_per_day' => 500000]);
        return [$client, $token];
    }

    private function bonus(string $token, array $body, string $account = 'ali')
    {
        return $this->withToken($token)->postJson('/api/ext/v1/members/'.$account.'/bonus', $body);
    }

    public function test_search_by_phone_is_exact_and_needs_the_scope(): void
    {
        [, $read] = $this->token(['pcs']);
        $this->withToken($read)->getJson('/api/ext/v1/members?phone=998901234567')->assertForbidden()->assertJsonPath('error.code', 'scope_denied');
        [, $t] = $this->token();
        $this->withToken($t)->getJson('/api/ext/v1/members?phone=+998 (90) 123 45 67')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.member_account', 'ali');
        $this->withToken($t)->getJson('/api/ext/v1/members?phone=123')->assertStatus(422);
    }

    public function test_create_member_refuses_duplicate_phone_and_returns_password_once(): void
    {
        [, $t] = $this->token();
        $this->withToken($t)->postJson('/api/ext/v1/members', ['account' => 'ali2', 'name' => 'Али', 'phone' => '901234567'])
            ->assertStatus(409)->assertJsonPath('error.code', 'phone_exists')->assertJsonPath('member.member_account', 'ali');
        $r = $this->withToken($t)->postJson('/api/ext/v1/members', ['account' => 'bek_01', 'name' => 'Бек Каримов', 'phone' => '+998 93 000 11 22'])
            ->assertCreated()->assertJsonPath('data.member_account', 'bek_01')->assertJsonPath('data.member_id', 91);
        $this->assertMatchesRegularExpression('/^\d{8}$/', $r->json('data.member_password'));
        $this->assertSame('998930001122', $this->created[0]['member_phone']);
        $this->assertSame('Бек', $this->created[0]['member_first_name']);
        $this->assertStringNotContainsString($r->json('data.member_password'), json_encode(DB::table('api_write_ops')->get()));
        $this->assertDatabaseHas('outbox_events', ['kind' => 'api_write']);
        $this->withToken($t)->postJson('/api/ext/v1/members', ['account' => 'bad name!', 'name' => 'X', 'phone' => '901112233'])->assertStatus(422);
    }

    public function test_bonus_limits_idempotency_and_journal(): void
    {
        [$client, $t] = $this->token();
        $this->bonus($t, ['amount' => 20001, 'comment' => 'BOT-1', 'idempotency_key' => 'key-00001'])->assertStatus(422)->assertJsonPath('error.code', 'amount_over_limit');
        $this->bonus($t, ['amount' => 5000, 'comment' => 'BOT-777', 'idempotency_key' => 'key-00002'])->assertCreated()
            ->assertJsonPath('data.amount', 5000)->assertJsonPath('data.bonus_today', 5000)->assertJsonPath('data.bonus_left_today', 495000);
        // Same key, same request: the stored answer, no second topup.
        $this->bonus($t, ['amount' => 5000, 'comment' => 'BOT-777', 'idempotency_key' => 'key-00002'])->assertOk()->assertJsonPath('replayed', true);
        $this->assertSame(1, $this->topups);
        // Same key, other amount: refused.
        $this->bonus($t, ['amount' => 6000, 'comment' => 'BOT-777', 'idempotency_key' => 'key-00002'])->assertStatus(409)->assertJsonPath('error.code', 'idempotency_key_reused');
        $this->bonus($t, ['amount' => 100, 'comment' => 'x', 'idempotency_key' => 'k-ghost-1'], 'ghost')->assertStatus(404);
        $this->bonus($t, ['amount' => 100, 'comment' => 'x'])->assertStatus(422);

        // Daily limit counts everything taken today.
        $client->forceFill(['bonus_per_op' => 100, 'bonus_per_day' => 5200])->save();
        $this->bonus($t, ['amount' => 100, 'comment' => 'a', 'idempotency_key' => 'key-00003'])->assertCreated();
        $this->bonus($t, ['amount' => 100, 'comment' => 'b', 'idempotency_key' => 'key-00004'])->assertCreated();
        $this->bonus($t, ['amount' => 100, 'comment' => 'c', 'idempotency_key' => 'key-00005'])->assertStatus(429)->assertJsonPath('error.code', 'daily_limit');
        $this->assertSame(3, $this->topups);
        $this->assertSame(2, DB::table('outbox_events')->where('kind', 'api_write')->where('payload', 'like', '%+100%')->count());
    }

    public function test_rejected_and_unknown_topups(): void
    {
        [, $t] = $this->token();
        $this->topup = 'reject';
        $this->bonus($t, ['amount' => 1000, 'comment' => 'BOT-9', 'idempotency_key' => 'key-reject'])->assertStatus(502)->assertJsonPath('error.code', 'upstream_rejected');
        $this->assertSame('failed', DB::table('api_write_ops')->value('status'));
        // A definite refusal may be retried with the same key.
        $this->topup = 'ok';
        $this->bonus($t, ['amount' => 1000, 'comment' => 'BOT-9', 'idempotency_key' => 'key-reject'])->assertCreated()->assertJsonPath('data.bonus_today', 1000);

        // No answer: result unknown, never retried automatically, counted towards the day, owner notified.
        $this->topup = 'timeout';
        $this->bonus($t, ['amount' => 2000, 'comment' => 'BOT-10', 'idempotency_key' => 'key-timeout'])->assertStatus(502)->assertJsonPath('error.code', 'result_unknown');
        $this->topup = 'ok';
        $this->bonus($t, ['amount' => 2000, 'comment' => 'BOT-10', 'idempotency_key' => 'key-timeout'])->assertStatus(409)->assertJsonPath('error.code', 'needs_manual_check');
        $this->bonus($t, ['amount' => 100, 'comment' => 'BOT-11', 'idempotency_key' => 'key-after'])->assertCreated()->assertJsonPath('data.bonus_today', 3100);
        $this->assertTrue(DB::table('outbox_events')->where('payload', 'like', '%не подтверждено%')->exists());
    }

    public function test_owner_pause_limits_and_defaults(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        [$client, $t] = $this->token();
        $this->actingAs($owner)->post('/api-access/'.$client->id.'/pause')->assertRedirect();
        $this->bonus($t, ['amount' => 100, 'comment' => 'x', 'idempotency_key' => 'key-pause1'])->assertStatus(423)->assertJsonPath('error.code', 'writes_paused');
        $this->withToken($t)->postJson('/api/ext/v1/members', ['account' => 'zz_1', 'name' => 'Зз', 'phone' => '977776655'])->assertStatus(423);
        $this->withToken($t)->getJson('/api/ext/v1/me')->assertOk();
        $this->assertSame(0, $this->topups);
        $this->actingAs($owner)->post('/api-access/'.$client->id.'/pause');
        $this->bonus($t, ['amount' => 100, 'comment' => 'x', 'idempotency_key' => 'key-pause2'])->assertCreated();

        $this->actingAs($owner)->post('/api-access/'.$client->id.'/limits', ['bonus_per_op' => 500, 'bonus_per_day' => 100])->assertSessionHasErrors('bonus_per_day');
        $this->actingAs($owner)->post('/api-access/'.$client->id.'/limits', ['bonus_per_op' => 500, 'bonus_per_day' => 9000])->assertRedirect();
        $this->assertSame(9000, (int) $client->fresh()->bonus_per_day);

        // Granting the bonus scope to a read token sets the agreed defaults; limits never stay empty.
        [$reader] = ApiClient::issue(['name' => 'Панель', 'club_id' => $this->club->id, 'scopes' => ['pcs']]);
        $this->actingAs($owner)->post('/api-access/'.$reader->id.'/scopes', ['scopes' => ['pcs', 'bonus']]);
        $this->assertSame([20000, 500000], [(int) $reader->fresh()->bonus_per_op, (int) $reader->fresh()->bonus_per_day]);
        $spec = User::factory()->create(['role' => 'specialist']);
        $this->actingAs($spec)->post('/api-access/'.$client->id.'/pause')->assertForbidden();
    }
}
