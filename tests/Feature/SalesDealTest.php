<?php

namespace Tests\Feature;

use App\Domain\Sales\{DealDocs, Equipment};
use App\Models\{Club, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SalesDealTest extends TestCase
{
    use RefreshDatabase;

    private function quote(User $seller, array $extra = []): object
    {
        DB::table('equipment_items')->where('code', 'sw_pxt_48tx')->update(['price_usd' => 1000]);
        $this->actingAs($seller)->post('/sales/quotes', ['client_name' => 'SPOT Gaming', 'contact_name' => 'Сухроб', 'phone' => '+998901112233', 'pcs' => 40, 'tariff' => 'service',
            'lines' => [['code' => 'net_point', 'qty' => 10]],                                 // $70 − 15% = $59.50
            'equipment' => ['lines' => [['code' => 'sw_pxt_48tx', 'qty' => 1, 'group' => 'network']]]] + $extra)->assertRedirect();
        return DB::table('quotes')->orderByDesc('id')->first();
    }

    public function test_accepting_a_quote_creates_the_deal(): void
    {
        $seller = User::factory()->create(['role' => 'sales', 'name' => 'Шахзод']);
        $owner = User::factory()->create(['role' => 'owner']);
        $q = $this->quote($seller);
        // Before acceptance the quote shows what the seller would earn.
        $this->actingAs($seller)->get('/sales/quotes/'.$q->id)->assertInertia(fn ($p) => $p->where('deal.estimate.total', 165.95)->where('deal.accepted_at', null));

        auth()->logout();
        $this->post('/q/'.$q->public_token.'/answer', ['answer' => 'accepted'])->assertRedirect();
        $q = DB::table('quotes')->find($q->id);
        $c = json_decode($q->commission, true);
        $this->assertEquals(5.95, $c['works']);                                                // 10% of $59.50
        $this->assertEquals(30, $c['equipment']);                                             // 3% of $1 000
        $this->assertEquals(130, $c['monthly']);                                              // 50% of $260 (100 + 4 × 40)
        $this->assertEquals(165.95, $c['total']);
        $this->assertSame('Д-'.now()->format('y').'-'.str_pad((string) $q->id, 4, '0', STR_PAD_LEFT), $q->contract_no);
        $club = Club::find($q->club_id);
        $this->assertSame('SPOT Gaming', $club->name);
        $this->assertStringContainsString('Сухроб, +998901112233', $club->contacts);
        $ticket = DB::table('tickets')->find($q->ticket_id);
        $this->assertSame('Внедрение', $ticket->category);
        $this->assertSame($seller->id, $ticket->initiator_id);
        $this->assertStringContainsString('☐ Pixietech PXT-S2790G-48TX — 1 шт', $ticket->description);
        $this->assertStringContainsString('☐ Монтаж точки сети — 10', $ticket->description);

        // Accepting again does not duplicate anything; an existing club with the same name is reused.
        $this->actingAs($seller)->post("/sales/quotes/{$q->id}/status", ['status' => 'accepted'])->assertRedirect();
        $this->assertSame(1, DB::table('tickets')->count());
        $q2 = $this->quote($seller, ['client_name' => 'spot gaming']);
        $this->actingAs($seller)->post("/sales/quotes/{$q2->id}/status", ['status' => 'accepted']);
        $this->assertSame($club->id, DB::table('quotes')->find($q2->id)->club_id);
        $this->assertSame(1, Club::count());

        // Earnings: the seller sees own deals, the owner pays; a paid commission locks the status.
        $this->actingAs($seller)->get('/sales/earnings')->assertOk()->assertInertia(fn ($p) => $p->component('Sales/Earnings', false)
            ->where('totals.count', 2)->where('totals.earned', 331.9)->where('totals.unpaid', 331.9)->where('all', false));
        $this->actingAs($seller)->post("/sales/quotes/{$q->id}/commission", ['paid' => true])->assertForbidden();
        $this->actingAs($owner)->post("/sales/quotes/{$q->id}/commission", ['paid' => true])->assertRedirect();
        $this->actingAs($owner)->get('/sales/earnings')->assertInertia(fn ($p) => $p->where('totals.paid', 165.95)->where('sellers.0.seller', 'Шахзод'));
        $this->actingAs($seller)->post("/sales/quotes/{$q->id}/status", ['status' => 'lost'])->assertStatus(422);
        // An unpaid one is voided when the deal falls through.
        $this->actingAs($seller)->post("/sales/quotes/{$q2->id}/status", ['status' => 'lost'])->assertRedirect();
        $this->assertNull(DB::table('quotes')->find($q2->id)->commission);
    }

    public function test_contract_and_invoice(): void
    {
        $seller = User::factory()->create(['role' => 'sales']);
        $owner = User::factory()->create(['role' => 'owner']);
        $q = $this->quote($seller);
        $docs = app(DealDocs::class);
        $html = $docs->html('contract', $q);
        $this->assertStringContainsString('ЧЕРНОВИК', $html);                                // nothing filled yet
        $this->assertStringContainsString('Pixietech', $html);

        $this->actingAs($owner)->post('/sales/prices/company', [
            'commission' => ['works' => 10, 'equipment' => 3, 'monthly' => 50],
            'company' => ['name' => 'ООО «C PLUS CLUB»', 'inn' => '123456789', 'address' => 'Ташкент', 'bank' => 'Капиталбанк', 'mfo' => '01158', 'account' => '20208000000000000001', 'director' => 'Ризаев А.', 'phone' => '', 'vat_pct' => 0],
            'payment' => ['equipment_advance' => 100, 'works_advance' => 50, 'rest_days' => 3, 'monthly_day' => 5, 'warranty_days' => 30],
        ])->assertRedirect();
        $this->actingAs($seller)->post("/sales/quotes/{$q->id}/client", ['legal_name' => 'ООО «SPOT»', 'inn' => '987654321', 'director' => 'Каримов Б.'])->assertRedirect();
        $this->actingAs($seller)->post("/sales/quotes/{$q->id}/status", ['status' => 'accepted']);
        $q = DB::table('quotes')->find($q->id);

        $html = $docs->html('contract', $q);
        $this->assertStringNotContainsString('ЧЕРНОВИК', $html);
        $this->assertStringContainsString('ООО «SPOT»', $html);
        $this->assertStringContainsString('Ризаев А.', $html);
        $s = DealDocs::schedule(json_decode($q->result, true), ['equipment_advance' => 100, 'works_advance' => 50, 'rest_days' => 3, 'monthly_day' => 5, 'warranty_days' => 30]);
        $this->assertEquals(1029.75, $s[0]['sum']);                                           // $1 000 + 50% of $59.50
        $this->assertEquals(29.75, $s[1]['sum']);
        $this->assertEquals(260, $s[2]['sum']);
        $inv = $docs->html('invoice', $q);
        $this->assertStringContainsString('Счёт на оплату № Д-', $inv);
        $this->assertStringContainsString('аванс 100%', $inv);
        $this->assertSame('один миллион двести тысяч пятьсот', DealDocs::words(1200500));
        $this->assertSame('двадцать одна тысяча', DealDocs::words(21000));
        $this->actingAs(User::factory()->create(['role' => 'sales']))->get("/sales/quotes/{$q->id}/contract")->assertNotFound();
    }

    public function test_compatibility_check(): void
    {
        $lines = fn (array $codes) => collect($codes)->map(fn ($q, $c) => ['code' => $c, 'qty' => $q, 'group' => 'server'])->values()->all();
        $priced = fn (array $codes) => Equipment::price($lines($codes), 12000)['lines'];
        // The ready builds pass.
        foreach ([30, 50, 100, 150, 200] as $n) {
            $p = Equipment::preset($n);
            $this->assertSame([], collect(Equipment::check(Equipment::price($p['lines'], 12000)['lines'], $n))->where('level', 'error')->values()->all(), "build {$n}");
        }
        // Too many NVMe for a Tomahawk, five RAM modules, no 10G card, rack too small.
        $bad = Equipment::check($priced(['mb_z890_tomahawk' => 1, 'cpu_ultra7_265k' => 1, 'cool_tower' => 1, 'ram_32' => 5, 'nvme_wb_1tb' => 3, 'nvme_4tb' => 2,
            'psu_850' => 1, 'case_4u' => 1, 'rack_22u' => 1, 'sw_pxt_48tx' => 2, 'patch_24' => 4, 'org_1u' => 4, 'ups_3000' => 2, 'rt_ccr2004' => 1]), 100);
        $text = collect($bad)->pluck('text')->implode(' | ');
        $this->assertStringContainsString('слотов M.2', $text);
        $this->assertStringContainsString('Модулей памяти 5', $text);
        $this->assertStringContainsString('Нет сетевой карты 10G', $text);
        $this->assertStringContainsString('Портов на коммутаторах доступа 96', $text);
        // A big game library on a 100-PC club moves the build to a board with more M.2.
        $p = Equipment::preset(100, 200);
        $this->assertSame('mb_z890_godlike', $p['lines'][0]['code']);
    }
}
