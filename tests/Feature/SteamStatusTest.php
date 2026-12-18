<?php

namespace Tests\Feature;

use App\Domain\Games\SteamStatus;
use App\Models\{Club, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

class SteamStatusTest extends TestCase
{
    use RefreshDatabase;

    private function fake(bool $storeUp = true, string $login = 'normal', bool $control = true): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());              // each call replaces the previous stubs
        Http::fake([
            'www.cloudflare.com/*' => $control ? Http::response('ok') : Http::response('', 500),
            'store.steampowered.com/*' => $storeUp ? Http::response('ok') : Http::response('', 503),
            'steamcommunity.com/*' => Http::response('ok'),
            'api.steampowered.com/ISteamWebAPIUtil/*' => Http::response(['servertime' => 1]),
            'api.steampowered.com/ISteamUserStats/*' => Http::response(['response' => ['result' => 1, 'player_count' => 900000]]),
            'api.steampowered.com/ICSGOServers_730/*' => Http::response(['result' => ['services' => ['SessionsLogon' => $login], 'matchmaking' => ['scheduler' => 'normal', 'searching_players' => 12000]]]),
        ]);
    }

    public function test_outage_is_confirmed_announced_and_closed(): void
    {
        Club::forceCreate(['name' => 'A', 'address' => 'x']); Club::forceCreate(['name' => 'B', 'address' => 'y']);
        SteamStatus::setApiKey('0123456789ABCDEF0123456789ABCDEF');
        $this->assertNotSame('0123456789ABCDEF0123456789ABCDEF', DB::table('app_settings')->value('value'));   // stored encrypted
        $s = app(SteamStatus::class);

        $this->fake(login: 'offline');
        $s->run();
        $this->assertSame(0, DB::table('outbox_events')->count());                        // one bad check is not enough
        $s->run();
        $this->assertSame(2, DB::table('outbox_events')->where('kind', 'steam_status')->count());   // every club's bot
        $msg = json_decode(DB::table('outbox_events')->value('payload'), true);
        $this->assertStringContainsString('CS2: вход в игру — не работает', $msg['message']);
        $this->assertSame('https://downdetector.com/status/steam/', $msg['links'][0][1]);
        $s->run();
        $this->assertSame(2, DB::table('outbox_events')->count());                        // no repeats while it lasts

        // Our own network down: the round is skipped, nothing changes.
        $this->fake(control: false);
        $s->run();
        $this->assertNull(DB::table('service_incidents')->value('ended_at'));

        $this->fake();
        $s->run(); $s->run();
        $this->assertNotNull(DB::table('service_incidents')->value('ended_at'));
        $this->assertSame(4, DB::table('outbox_events')->count());
        $this->assertStringContainsString('снова работают', json_decode(DB::table('outbox_events')->orderByDesc('id')->value('payload'), true)['message']);
    }

    public function test_channels_subscribed_to_game_updates_get_it_and_the_page_shows_it(): void
    {
        $club = Club::forceCreate(['name' => 'A', 'address' => 'x']);
        $ch = new \App\Models\TelegramChannel();
        foreach (['club_id' => $club->id, 'name' => 'g', 'bot_token' => '1:abc', 'chat_id' => '-100', 'kinds' => ['game_update']] as $k => $v) $ch->$k = $v;
        $ch->save();
        $this->assertTrue($ch->accepts('steam_status', []));
        $this->fake(storeUp: false);
        app(SteamStatus::class)->run(); app(SteamStatus::class)->run();
        app(\App\Domain\Notifications\DispatchOutbox::class)->execute();
        $this->assertSame('sent', DB::table('deliveries')->value('status'));              // fake transport; the card falls back or is sent

        $owner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($owner)->get('/updates')->assertOk()->assertInertia(fn ($p) => $p->where('steamStatus.has_key', false)->has('steamStatus.incident'));
        $this->actingAs($owner)->post('/updates/steam-key', ['key' => 'bad'])->assertSessionHasErrors('key');
        $this->actingAs($owner)->post('/updates/steam-key', ['key' => str_repeat('a', 32)])->assertRedirect();
        $this->assertSame(str_repeat('a', 32), SteamStatus::apiKey());
    }
}
