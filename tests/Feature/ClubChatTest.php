<?php

namespace Tests\Feature;

use App\Domain\Telegram\ClubChat;
use App\Models\{Club, TelegramChannel, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

class ClubChatTest extends TestCase
{
    use RefreshDatabase;

    private Club $spot;
    private Club $team;
    private ?string $username = null;
    private bool $canInvite = true;
    private int $created = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.transport' => 'http']);
        $this->spot = Club::create(['name' => 'SPOT Gaming', 'address' => 'x']);
        $this->team = Club::create(['name' => 'TeamPro', 'address' => 'y']);
        Http::fake(function ($req) {
            if (str_ends_with($req->url(), '/getChat')) {
                return Http::response(['ok' => true, 'result' => array_filter(['id' => -100123, 'type' => 'supergroup', 'title' => 'SPOT техподдержка', 'username' => $this->username])]);
            }
            if (str_ends_with($req->url(), '/createChatInviteLink')) {
                $this->created++;
                return $this->canInvite
                    ? Http::response(['ok' => true, 'result' => ['invite_link' => 'https://t.me/+AbCdEfGhIjKl', 'name' => 'C+club']])
                    : Http::response(['ok' => false, 'description' => 'Bad Request: not enough rights to manage chat invite links'], 400);
            }
            return Http::response(['ok' => true, 'result' => []]);
        });
    }

    private function channel(Club $club, array $kinds, string $name = 'Группа'): TelegramChannel
    {
        $c = new TelegramChannel();
        $c->club_id = $club->id; $c->name = $name; $c->bot_token = '123:abc'; $c->chat_id = '-100'.$club->id; $c->kinds = $kinds; $c->save();
        return $c;
    }

    public function test_engineer_sees_only_his_clubs_intake_group(): void
    {
        $spotGroup = $this->channel($this->spot, ['ticket_intake', 'link_down'], 'SPOT группа');
        $this->channel($this->spot, ['daily_digest'], 'Владелец');
        $teamGroup = $this->channel($this->team, ['link_down', 'monitor_problem'], 'TeamPro группа'); // a staff group without ticket intake still counts
        $this->channel($this->spot, ['link_down'], 'SPOT вторая');                                  // the intake group wins for SPOT
        DB::table('telegram_seen_chats')->insert(['token_hash' => $spotGroup->token_hash, 'chat_id' => $spotGroup->chat_id, 'title' => 'SPOT техподдержка', 'type' => 'supergroup', 'seen_at' => now()]);

        $eng = User::factory()->create(['role' => 'specialist']); $eng->clubs()->attach($this->spot);
        $this->assertSame([['id' => $spotGroup->id, 'club_id' => $this->spot->id, 'club' => 'SPOT Gaming', 'title' => 'SPOT техподдержка', 'unread' => 0]], ClubChat::forUser($eng));
        $owner = User::factory()->create(['role' => 'owner']);
        $this->assertSame([$spotGroup->id, $teamGroup->id], array_column(ClubChat::forUser($owner), 'id'));

        $this->actingAs($eng)->get('/chats/'.$teamGroup->id.'/open')->assertForbidden();
        $this->actingAs($eng)->get('/chats/'.$spotGroup->id.'/open')->assertRedirect('https://t.me/+AbCdEfGhIjKl');
        // The link is kept (encrypted) and reused: no second invite link.
        $this->actingAs($eng)->get('/chats/'.$spotGroup->id.'/open')->assertRedirect('https://t.me/+AbCdEfGhIjKl');
        $this->assertSame(1, $this->created);
        $this->assertStringNotContainsString('AbCdEf', (string) DB::table('telegram_channels')->where('id', $spotGroup->id)->value('invite_link'));
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'telegram.chat_open')->count());
        // The owner's private channel is not a «chat».
        $ownerChannel = TelegramChannel::where('name', 'Владелец')->first();
        $this->actingAs($owner)->get('/chats/'.$ownerChannel->id.'/open')->assertNotFound();
    }

    public function test_public_group_and_missing_rights(): void
    {
        $g = $this->channel($this->spot, ['ticket_intake']);
        $owner = User::factory()->create(['role' => 'owner']);
        $this->username = 'spot_support';
        $this->actingAs($owner)->get('/chats/'.$g->id.'/open')->assertRedirect('https://t.me/spot_support');
        $this->assertSame(0, $this->created);

        $g2 = $this->channel($this->team, ['ticket_intake']);
        $this->username = null; $this->canInvite = false;
        $this->actingAs($owner)->from('/tickets')->get('/chats/'.$g2->id.'/open')->assertRedirect('/tickets')->assertSessionHas('error');
        $this->assertStringContainsString('not enough rights', (string) $g2->fresh()->invite_error);

        // The owner pastes the link by hand; bad links are refused; engineers cannot set it.
        $this->actingAs($owner)->post('/integrations/'.$g2->id.'/invite-link', ['invite_link' => 'https://evil.example/x'])->assertSessionHasErrors('invite_link');
        $this->actingAs($owner)->post('/integrations/'.$g2->id.'/invite-link', ['invite_link' => 'https://t.me/+ZyXwVuTsRq12'])->assertRedirect();
        $this->actingAs($owner)->get('/chats/'.$g2->id.'/open')->assertRedirect('https://t.me/+ZyXwVuTsRq12');
        $eng = User::factory()->create(['role' => 'specialist']); $eng->clubs()->attach($this->team);
        $this->actingAs($eng)->post('/integrations/'.$g2->id.'/invite-link', ['invite_link' => null])->assertForbidden();
    }

    public function test_header_gets_the_chat_list(): void
    {
        $this->withoutVite();
        $g = $this->channel($this->spot, ['ticket_intake']);
        $eng = User::factory()->create(['role' => 'specialist']); $eng->clubs()->attach($this->spot);
        $this->actingAs($eng)->get('/tickets')->assertInertia(fn ($p) => $p->where('chats.0.id', $g->id)->where('chats.0.club', 'SPOT Gaming'));
    }
}
