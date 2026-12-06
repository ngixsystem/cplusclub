<?php

namespace Tests\Feature;

use App\Domain\Notifications\{DispatchOutbox, TelegramTransport};
use App\Domain\Reports\ClubDeck;
use App\Jobs\DeliverTelegram;
use App\Models\{Club, TelegramChannel, User};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Storage};
use Tests\TestCase;

class ReportDeckTest extends TestCase
{
    use RefreshDatabase;

    private Club $club;
    private bool $gotenbergUp = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->club = Club::create(['name' => 'SPOT Gaming', 'address' => 'x']);
        $this->club->forceFill(['icafe_license' => 1, 'icafe_token' => 't', 'timezone' => 'Asia/Tashkent', 'icafe_currency' => 'UZS'])->save();
        foreach (['2026-10-10' => 1_000_000, '2026-11-05' => 700_000, '2026-11-07' => 500_000] as $day => $total) {
            $start = CarbonImmutable::parse($day.' 21:00', 'Asia/Tashkent');
            DB::table('icafe_shifts')->insert(['club_id' => $this->club->id, 'shift_id' => $day, 'operator' => 'operator_01', 'started_at' => $start->utc(),
                'ended_at' => $start->addHours(12)->utc(), 'total' => $total, 'cash' => $total * .6, 'card' => $total * .3, 'qr' => $total * .1, 'synced_at' => now()]);
        }
        Http::fake(fn ($req) => $this->gotenbergUp && str_contains($req->url(), '/forms/chromium/convert/html')
            ? Http::response('%PDF-1.7 deck', 200, ['Content-Type' => 'application/pdf'])
            : Http::response('down', 503));
    }

    public function test_deck_numbers_and_finance_only_when_allowed(): void
    {
        $deck = app(ClubDeck::class)->build($this->club, '2026-11', true);
        $this->assertSame(1_200_000.0, $deck['finance']['total']);
        $this->assertSame(1_000_000.0, $deck['finance']['prev']);
        $this->assertSame(20, $deck['finance']['delta']);
        $this->assertSame(2, $deck['finance']['shifts']);
        $this->assertSame(700_000.0, collect($deck['finance']['days'])->firstWhere('date', '2026-11-05')['total']);
        $this->assertSame('Выручка выросла на 20% к прошлому месяцу.', $deck['insights'][0]['text']);
        $this->assertNull(app(ClubDeck::class)->build($this->club, '2026-11', false)['finance']);
        $this->assertSame('260 млн', \App\Domain\Reports\DeckView::short(259_941_268));
        $this->assertSame('11,1 млн', \App\Domain\Reports\DeckView::short(11_127_000));
        $this->assertSame('3 млн', \App\Domain\Reports\DeckView::short(3_000_000));
        $html = app(\App\Domain\Reports\DeckRenderer::class)->html($deck);
        $this->assertStringContainsString('Выручка по дням', $html);
        $this->assertStringContainsString('1 200 000', $html);
        $this->assertStringNotContainsString('http://', str_replace('http://www.w3.org/2000/svg', '', $html), 'the deck loads nothing from outside');
    }

    public function test_pdf_download_access_and_finance_by_role(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($owner)->get('/reports/monthly/pdf?club_id='.$this->club->id.'&month=2026-11')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF', false);
        $sent = Http::recorded()->last()[0];
        $this->assertStringContainsString('Выручка по дням', $sent->body());

        $spec = User::factory()->create(['role' => 'specialist']); $spec->clubs()->attach($this->club);
        $this->actingAs($spec)->get('/reports/monthly/pdf?club_id='.$this->club->id.'&month=2026-11')->assertOk();
        $this->assertStringNotContainsString('Выручка по дням', Http::recorded()->last()[0]->body());

        $stranger = User::factory()->create(['role' => 'specialist']);
        $this->actingAs($stranger)->get('/reports/monthly/pdf?club_id='.$this->club->id.'&month=2026-11')->assertForbidden();
        $this->actingAs($owner)->get('/reports/monthly/pdf?club_id='.$this->club->id.'&month=2099-01')->assertStatus(422);
        $this->actingAs($owner)->get('/reports/monthly/pdf?club_id='.$this->club->id.'&month=nope')->assertSessionHasErrors('month');

        $this->gotenbergUp = false;
        $this->actingAs($owner)->from('/reports/monthly')->get('/reports/monthly/pdf?club_id='.$this->club->id.'&month=2026-11')
            ->assertRedirect('/reports/monthly')->assertSessionHas('error');
    }

    public function test_monthly_pdf_goes_to_the_owner_channel_as_a_document(): void
    {
        Storage::fake('local');
        $owner = new TelegramChannel(); $owner->club_id = $this->club->id; $owner->name = 'Владелец'; $owner->bot_token = '1:x'; $owner->chat_id = '-100'; $owner->kinds = ['daily_digest']; $owner->save();
        $staff = new TelegramChannel(); $staff->club_id = $this->club->id; $staff->name = 'Операторы'; $staff->bot_token = '1:x'; $staff->chat_id = '-200'; $staff->kinds = ['monthly_report']; $staff->save();
        app(\App\Domain\Monitoring\EvaluateSample::class)->event($this->club->id, 'monthly_deck', 'monthly-deck:'.$this->club->id.':2026-11',
            ['month' => '2026-11', 'message' => '📊 SPOT Gaming · отчёт за ноябрь 2026 — презентация во вложении.']);
        app(DispatchOutbox::class)->execute();
        // Money goes only to the owner's channel (it follows the daily digest subscription).
        $this->assertSame([$owner->id], DB::table('deliveries')->pluck('telegram_channel_id')->all());
        (new DeliverTelegram(DB::table('deliveries')->value('id')))->handle(app(TelegramTransport::class));
        $this->assertSame('sent', DB::table('deliveries')->value('status'));
        $files = Storage::disk('local')->files('decks');
        $this->assertContains('decks/event-'.DB::table('outbox_events')->value('id').'.pdf', $files);
    }
}
