<?php

namespace Tests\Feature;

use App\Domain\Telegram\UpdateHandler;
use App\Models\{Club, TelegramChannel, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Http, Storage};
use Tests\TestCase;

class ChatMirrorTest extends TestCase
{
    use RefreshDatabase;

    private Club $spot;
    private Club $team;
    private TelegramChannel $group;
    private array $sent = [];
    private bool $kicked = false;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.telegram.transport' => 'http']);
        $this->spot = Club::create(['name' => 'SPOT Gaming', 'address' => 'x']);
        $this->team = Club::create(['name' => 'TeamPro', 'address' => 'y']);
        $this->group = $this->channel($this->spot, ['ticket_intake', 'link_down']);
        Http::fake(function ($req) {
            $method = basename(parse_url($req->url(), PHP_URL_PATH));
            $this->sent[] = [$method, $req->data()];
            if ($this->kicked) return Http::response(['ok' => false, 'description' => 'Forbidden: bot was kicked from the supergroup chat'], 403);
            return Http::response(['ok' => true, 'result' => ['message_id' => 900 + count($this->sent)]]);
        });
    }

    private function channel(Club $club, array $kinds): TelegramChannel
    {
        $c = new TelegramChannel();
        $c->club_id = $club->id; $c->name = 'Группа'; $c->bot_token = '123:abc'; $c->chat_id = '-100'.$club->id; $c->kinds = $kinds; $c->save();
        return $c;
    }

    private function update(array $message, string $key = 'message'): void
    {
        app(UpdateHandler::class)->handle('123:abc', ['update_id' => 1, $key => $message + ['chat' => ['id' => (int) $this->group->chat_id, 'type' => 'supergroup', 'title' => 'SPOT техподдержка'], 'date' => time()]]);
    }

    public function test_group_messages_are_mirrored_and_edits_follow(): void
    {
        $this->update(['message_id' => 10, 'from' => ['id' => 5, 'first_name' => 'Азиз', 'last_name' => 'Каримов'], 'text' => 'ПК 12 опять без интернета']);
        $this->update(['message_id' => 11, 'from' => ['id' => 6, 'first_name' => 'Оля'], 'text' => 'Проверю', 'reply_to_message' => ['message_id' => 10]]);
        $this->update(['message_id' => 10, 'from' => ['id' => 5, 'first_name' => 'Азиз'], 'text' => 'ПК 12 опять без интернета!!'], 'edited_message');
        $this->update(['message_id' => 12, 'from' => ['id' => 7, 'first_name' => 'Гость'], 'new_chat_members' => [['id' => 7]]]);

        $rows = DB::table('chat_messages')->orderBy('id')->get();
        $this->assertSame(['in', 'in', 'system'], $rows->pluck('kind')->all());
        $this->assertSame('Азиз Каримов', $rows[0]->author);
        $this->assertSame('ПК 12 опять без интернета!!', $rows[0]->text);
        $this->assertNotNull($rows[0]->edited_at);
        $this->assertSame(10, (int) $rows[1]->reply_to_tg);

        // A ticket from the group is still opened, and the bot's answer shows up in the chat too.
        $this->update(['message_id' => 13, 'from' => ['id' => 5, 'first_name' => 'Азиз'], 'text' => '/ticket ПК 3 не запускается игра']);
        $this->assertDatabaseHas('tickets', ['club_id' => $this->spot->id, 'source' => 'telegram']);
        $this->assertDatabaseHas('chat_messages', ['channel_id' => $this->group->id, 'kind' => 'bot', 'author' => 'Бот C+club']);
    }

    public function test_engineer_reads_and_writes_only_his_clubs_chat(): void
    {
        $other = $this->channel($this->team, ['link_down']);
        $this->update(['message_id' => 10, 'from' => ['id' => 5, 'first_name' => 'Азиз'], 'text' => 'Мышь на ПК 7 не работает']);
        $eng = User::factory()->create(['role' => 'specialist', 'name' => 'Анвар']); $eng->clubs()->attach($this->spot);

        $this->actingAs($eng)->get('/chat')->assertOk()->assertInertia(fn ($p) => $p->component('Chat', false)->where('current', $this->group->id)
            ->where('chats.0.unread', 1));
        $first = $this->actingAs($eng)->getJson('/chat/'.$this->group->id.'/messages')->assertOk()->json('messages');
        $this->assertSame('Мышь на ПК 7 не работает', $first[0]['text']);
        $this->assertSame(0, \App\Domain\Telegram\ClubChat::forUser($eng)[0]['unread']);   // opening marks the chat read

        $this->actingAs($eng)->postJson('/chat/'.$this->group->id.'/messages', ['text' => 'Еду, буду через 20 минут <b>', 'reply_to' => $first[0]['id']])
            ->assertOk()->assertJson(['ok' => true]);
        [$method, $data] = end($this->sent);
        $this->assertSame('sendMessage', $method);
        $this->assertSame("<b>Анвар</b> · C+club\nЕду, буду через 20 минут &lt;b&gt;", $data['text']);
        $this->assertSame(10, $data['reply_parameters']['message_id']);
        $this->assertDatabaseHas('chat_messages', ['kind' => 'out', 'user_id' => $eng->id, 'status' => 'sent', 'text' => 'Еду, буду через 20 минут <b>']);

        $this->actingAs($eng)->getJson('/chat/'.$other->id.'/messages')->assertNotFound();
        $this->actingAs($eng)->postJson('/chat/'.$other->id.'/messages', ['text' => 'x'])->assertNotFound();
    }

    public function test_photo_is_sent_and_served_to_members_only(): void
    {
        $eng = User::factory()->create(['role' => 'specialist']); $eng->clubs()->attach($this->spot);
        $this->actingAs($eng)->post('/chat/'.$this->group->id.'/messages', ['photo' => UploadedFile::fake()->image('pc.jpg', 400, 300)], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('sendPhoto', end($this->sent)[0]);
        $msg = DB::table('chat_messages')->where('kind', 'out')->first();
        $this->actingAs($eng)->get('/chat/photo/'.$msg->id)->assertOk();
        $stranger = User::factory()->create(['role' => 'specialist']); $stranger->clubs()->attach($this->team);
        $this->actingAs($stranger)->get('/chat/photo/'.$msg->id)->assertNotFound();
    }

    public function test_failed_delivery_is_reported(): void
    {
        $this->kicked = true;
        $eng = User::factory()->create(['role' => 'specialist']); $eng->clubs()->attach($this->spot);
        $this->actingAs($eng)->postJson('/chat/'.$this->group->id.'/messages', ['text' => 'Привет'])->assertStatus(502)
            ->assertJson(['ok' => false, 'error' => 'Бота удалили из группы или у него нет права писать.']);
        $this->assertDatabaseHas('chat_messages', ['kind' => 'out', 'status' => 'failed']);
    }
}
