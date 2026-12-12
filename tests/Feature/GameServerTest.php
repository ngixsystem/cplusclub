<?php

namespace Tests\Feature;

use App\Models\{Club, GameServer, TelegramChannel, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GameServerTest extends TestCase
{
    use RefreshDatabase;

    private Club $spot;
    private string $token;
    private GameServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        $this->spot = Club::create(['name' => 'SPOT Gaming', 'address' => 'x']);
        [$this->server, $this->token] = GameServer::issue($this->spot->id, 'FILESERVER');
    }

    private function report(array $body)
    {
        return $this->withToken($this->token)->postJson('/api/v1/games/report', $body);
    }

    public function test_owner_issues_token_and_gets_install_command(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($owner)->post('/clubs/'.$this->spot->id.'/game-servers', ['name' => 'Игровой сервер'])
            ->assertSessionHas('gameInstall', fn ($v) => $v['club_id'] === $this->spot->id && str_contains($v['command'], "-Install -Token 'ccg_"));
        $eng = User::factory()->create(['role' => 'specialist']); $eng->clubs()->attach($this->spot);
        $this->actingAs($eng)->post('/clubs/'.$this->spot->id.'/game-servers', ['name' => 'x'])->assertForbidden();
        $this->get('/game-agent/steam-autoupdate.ps1')->assertOk()->assertSee("\$Api = '".rtrim(config('app.url'), '/')."'", false);
    }

    public function test_report_stores_games_and_update_goes_to_the_club_group(): void
    {
        $group = new TelegramChannel();
        $group->club_id = $this->spot->id; $group->name = 'Группа'; $group->bot_token = '1:a'; $group->chat_id = '-1001'; $group->kinds = ['ticket_intake', 'game_update']; $group->save();

        $this->withToken('ccg_wrong')->getJson('/api/v1/games/config')->assertUnauthorized();
        $this->withToken($this->token)->getJson('/api/v1/games/config')->assertOk()->assertJson(['force' => []])->assertJsonStructure(['script' => ['sha256', 'url']]);

        $this->report(['complete' => true, 'games' => [
            ['app_id' => 730, 'name' => 'Counter-Strike 2', 'build' => '100', 'latest' => '101', 'state' => 'outdated'],
            ['app_id' => 570, 'name' => 'Dota 2', 'build' => '50', 'latest' => '50', 'state' => 'ok'],
        ]])->assertOk();
        $this->assertDatabaseHas('server_games', ['app_id' => 730, 'state' => 'outdated', 'club_id' => $this->spot->id]);

        $this->report(['complete' => true, 'games' => [
            ['app_id' => 730, 'name' => 'Counter-Strike 2', 'build' => '101', 'latest' => '101', 'state' => 'ok'],
        ], 'events' => [['app_id' => 730, 'ok' => true, 'from' => '100', 'to' => '101', 'minutes' => 4.2]]])->assertOk();

        $this->assertDatabaseMissing('server_games', ['app_id' => 570]);   // uninstalled from the server
        $this->assertNotNull(DB::table('server_games')->where('app_id', 730)->value('updated_build_at'));
        $event = DB::table('outbox_events')->where('kind', 'game_update')->first();
        $this->assertStringContainsString('Counter-Strike 2 обновлена на сервере SPOT Gaming · сборка 101 · 4 мин', json_decode($event->payload)->message);
        $this->assertTrue($group->accepts('game_update', []));
        $this->assertSame(json_decode($event->payload)->message, \App\Jobs\DeliverTelegram::text('game_update', $event->id, $event->payload));
    }

    public function test_engineer_requests_update_and_script_picks_it_up(): void
    {
        $this->report(['games' => [['app_id' => 570, 'name' => 'Dota 2', 'build' => '50', 'latest' => '50', 'state' => 'ok']]]);
        $game = DB::table('server_games')->first();
        $eng = User::factory()->create(['role' => 'specialist']); $eng->clubs()->attach($this->spot);
        $this->actingAs($eng)->post('/server-games/'.$game->id.'/update')->assertRedirect();
        $this->withToken($this->token)->getJson('/api/v1/games/config')->assertJson(['force' => [570]]);

        $this->report(['games' => [['app_id' => 570, 'name' => 'Dota 2', 'build' => '50', 'latest' => '50', 'state' => 'failed', 'error' => 'Не хватает места на диске для обновления.']],
            'events' => [['app_id' => 570, 'ok' => false, 'to' => '50', 'message' => 'Не хватает места на диске для обновления.']]]);
        $this->withToken($this->token)->getJson('/api/v1/games/config')->assertJson(['force' => []]);
        $this->assertStringContainsString('Dota 2 не обновилась', json_decode(DB::table('outbox_events')->where('kind', 'game_update')->value('payload'))->message);

        $other = User::factory()->create(['role' => 'specialist']);
        $this->actingAs($other)->post('/server-games/'.$game->id.'/update')->assertForbidden();

        $owner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($owner)->get('/updates')->assertOk()->assertInertia(fn ($p) => $p->where('gameServers.0.games.0.name', 'Dota 2')->where('gameServers.0.games.0.state', 'failed'));
        $this->actingAs($owner)->post('/clubs/'.$this->spot->id.'/game-servers/'.$this->server->id.'/revoke');
        $this->withToken($this->token)->getJson('/api/v1/games/config')->assertUnauthorized();
    }
}
