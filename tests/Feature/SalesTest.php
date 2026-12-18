<?php

namespace Tests\Feature;

use App\Domain\Sales\Calculator;
use App\Models\{Club, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    private function calc(array $in): array
    {
        return app(Calculator::class)->price($in, 12000.0);
    }

    private function line(array $res, string $code): array
    {
        return collect($res['lines'])->firstWhere('code', $code);
    }

    public function test_tariff_and_subscriber_rules(): void
    {
        $r = $this->calc(['pcs' => 50, 'tariff' => 'service', 'lines' => [['code' => 'net_point', 'qty' => 20], ['code' => 'net_project', 'qty' => 1], ['code' => 'upd_games', 'qty' => 2]]]);
        $this->assertSame(300.0, $r['totals']['monthly']);                                    // 100 + 4 × 50
        $this->assertSame('при монтаже от 20 точек', $this->line($r, 'net_project')['free']);
        $this->assertSame('входит в тариф', $this->line($r, 'upd_games')['free']);
        $this->assertSame(119.0, $this->line($r, 'net_point')['sum_usd']);                    // 140 − 15% абонентам
        $this->assertSame(119.0, $r['totals']['once']);
        $this->assertSame(419.0, $r['totals']['first']);
        $this->assertSame(5028000, $r['totals']['first_uzs']);                               // × 12 000, до тысяч
    }

    public function test_quick_start_sizes_for_games_and_growth(): void
    {
        $pick = fn (array $p, string $code) => collect($p['lines'])->firstWhere('code', $code)['qty'] ?? 0;
        $p = \App\Domain\Sales\Equipment::preset(60, 120, 120);             // 60 PCs now, 120 later, 120 games
        $this->assertSame(150, $p['size']);                                     // server and network for 120
        $this->assertSame(1, $pick($p, 'mb_z890_godlike'));
        $this->assertSame(3, $pick($p, 'sw_pxt_48tx'));                         // 136 ports
        $this->assertSame(3, $pick($p, 'nvme_4tb'));                            // 9 TB of games
        $this->assertSame(0, $pick($p, 'nvme_2tb'));
        $this->assertSame(70, $p['points']);                                    // points for 60 PCs now
        $this->assertSame(4, $pick($p, 'cable_cat6_305'));                      // 70 × 15 m / 305 m
        $this->assertContains(['code' => 'net_point', 'qty' => 70], $p['works']);
        $this->assertSame(1, $pick(\App\Domain\Sales\Equipment::preset(30, 20), 'nvme_2tb'));
        $this->assertEquals(130, DB::table('equipment_items')->where('code', 'cable_cat6_305')->value('price_usd'));
    }

    public function test_club_packages_follow_the_pc_count(): void
    {
        $r = $this->calc(['pcs' => 100, 'lines' => [['code' => 'pkg_net50', 'qty' => 1], ['code' => 'pkg_soft50', 'qty' => 1], ['code' => 'net_project', 'qty' => 1]]]);
        $l = collect($r['lines'])->keyBy('code');
        $this->assertSame('Сеть клуба на 100 мест', $l['pkg_net50']['name']);
        $this->assertEquals(1190, $l['pkg_net50']['list']);                                  // $595 for 50 seats → $1 190 for 100
        $this->assertSame('Запуск ПО клуба на 100 ПК', $l['pkg_soft50']['name']);
        $this->assertEquals(1400, $l['pkg_soft50']['list']);
        $this->assertNotNull($l['net_project']['free']);                                    // 100 points → project free
        $this->assertSame('usd', $r['currency']);
        $this->assertSame('uzs', $this->calc(['pcs' => 10, 'currency' => 'uzs'])['currency']);
        $r = $this->calc(['pcs' => 0, 'lines' => [['code' => 'pkg_net50', 'qty' => 1]]]);
        $this->assertSame('Сеть клуба на 50 мест', $r['lines'][0]['name']);
    }

    public function test_volume_free_parts_visit_credit_and_seller_discount(): void
    {
        $r = $this->calc(['pcs' => 60, 'lines' => [['code' => 'hw_gpu', 'qty' => 50], ['code' => 'hw_select', 'qty' => 1], ['code' => 'visit_std', 'qty' => 1],
            ['code' => 'rep_cleaning', 'qty' => 10]], 'discount' => 10]);
        $this->assertNull($r['tariff']);
        $this->assertSame(4.0, $this->line($r, 'hw_gpu')['unit_price']);                      // $5 − 20% от 50 шт
        $this->assertNull(collect($r['lines'])->firstWhere('code', 'hw_select'));               // hidden service is not priced
        $cleaning = $this->line($r, 'rep_cleaning');
        $this->assertSame(140000.0, $cleaning['unit_price']);                                // своя цена от 10 ПК, в сумах
        $this->assertSame(1400000, $cleaning['sum_uzs']);
        $this->assertSame('работ за визит от $100', $this->line($r, 'visit_std')['free']);     // 200 + 116.67 ≥ 100
        $this->assertEqualsWithDelta(316.67 * 0.9, $r['totals']['once'], 0.02);
        // The discount is capped at the configured maximum.
        $this->assertSame(30.0, $this->calc(['pcs' => 1, 'lines' => [['code' => 'net_rj45', 'qty' => 1]], 'discount' => 80])['discount']);
    }

    public function test_sales_role_sees_only_sales_and_own_quotes(): void
    {
        $seller = User::factory()->create(['role' => 'sales', 'name' => 'Шахзод']);
        $other = User::factory()->create(['role' => 'sales']);
        $this->actingAs($seller)->get('/')->assertRedirect('/sales');
        $this->actingAs($seller)->get('/tickets')->assertRedirect('/sales');
        $this->actingAs($seller)->getJson('/clubs')->assertForbidden();
        $this->actingAs($seller)->get('/sales')->assertOk()->assertInertia(fn ($p) => $p->component('Sales/Calculator', false)->where('maxDiscount', 30));
        $this->actingAs($seller)->get('/sales/prices')->assertForbidden();

        $this->actingAs($seller)->post('/sales/quotes', ['client_name' => 'SPOT Gaming', 'pcs' => 50, 'tariff' => 'priority',
            'lines' => [['code' => 'cp_onboarding', 'qty' => 1], ['code' => 'net_point', 'qty' => 5]], 'discount' => 5])->assertRedirect();
        $q = DB::table('quotes')->first();
        $this->assertSame('КП-'.now()->format('y').'-'.str_pad((string) $q->id, 4, '0', STR_PAD_LEFT), $q->number);
        $this->assertSame(450.0, (float) $q->monthly_usd);                                    // 150 + 6 × 50
        $this->actingAs($seller)->get('/sales/quotes/'.$q->id)->assertOk();
        $this->actingAs($other)->get('/sales/quotes/'.$q->id)->assertNotFound();
        $this->actingAs($seller)->post('/sales/quotes', ['client_name' => 'X', 'pcs' => 1, 'tariff' => 'service', 'discount' => 31])->assertStatus(422);

        // Client link: no login, view is recorded, the answer reaches the quote.
        auth()->logout();
        $this->get('/q/'.$q->public_token)->assertOk()->assertInertia(fn ($p) => $p->component('Sales/PublicQuote', false)->where('quote.client_name', 'SPOT Gaming'));
        $this->assertSame('viewed', DB::table('quotes')->value('status'));
        $this->post('/q/'.$q->public_token.'/answer', ['answer' => 'accepted', 'name' => 'Директор', 'text' => 'Начинаем с понедельника'])->assertRedirect();
        $this->assertSame('accepted', DB::table('quotes')->value('status'));
        $this->get('/q/'.str_repeat('a', 40))->assertNotFound();
    }

    public function test_owner_edits_prices_and_rate_is_fetched(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $id = DB::table('price_items')->where('code', 'net_point')->value('id');
        $this->actingAs($owner)->post('/sales/prices/items/'.$id, ['category' => 'network', 'name' => 'Монтаж точки сети', 'unit' => 'точка', 'price_usd' => 8,
            'from_price' => false, 'discountable' => true, 'free_with_tariff' => false, 'per_pc' => true, 'active' => true])->assertRedirect();
        $this->assertSame(8.0, $this->line($this->calc(['pcs' => 1, 'lines' => [['code' => 'net_point', 'qty' => 1]]]), 'net_point')['sum_usd']);
        $this->assertDatabaseCount('price_changes', 1);

        Http::fake(['cbu.uz/*' => Http::response([['Ccy' => 'USD', 'Rate' => '12087.45', 'Date' => now()->format('d.m.Y')]])]);
        $this->assertSame(12087.45, \App\Domain\Sales\Rates::fetch());
        $this->assertSame(12087.45, \App\Domain\Sales\Rates::current()['rate']);
    }

    public function test_equipment_builds_for_club_sizes(): void
    {
        $pick = fn (array $p, string $code) => collect($p['lines'])->firstWhere('code', $code)['qty'] ?? 0;
        $p30 = \App\Domain\Sales\Equipment::preset(28);
        $this->assertSame(30, $p30['size']);
        $this->assertSame(1, $p30['servers']);
        $this->assertSame(1, $pick($p30, 'rt_rb5009'));
        $this->assertSame(1, $pick($p30, 'sw_pxt_48tx'));
        $this->assertSame(0, $pick($p30, 'sw_pxt_24fx'));
        $this->assertSame(2, $pick($p30, 'ram_16'));                                          // 32 GB (CCBoot 10–30)
        $this->assertSame(2, $pick($p30, 'nvme_wb_500'));

        $p100 = \App\Domain\Sales\Equipment::preset(100);
        $this->assertSame(1, $pick($p100, 'rt_ccr2004'));
        $this->assertSame(3, $pick($p100, 'sw_pxt_48tx'));                                    // 114 ports
        $this->assertSame(1, $pick($p100, 'sw_pxt_24fx'));
        $this->assertSame(4, $pick($p100, 'ram_32'));                                         // 128 GB

        $p200 = \App\Domain\Sales\Equipment::preset(190);
        $this->assertSame(1, $p200['servers']);                                             // CCBoot: one server to 200 PCs
        $this->assertSame(1, $pick($p200, 'mb_z890_godlike'));
        $this->assertSame(1, $pick($p200, 'cpu_ultra9_285k'));
        $this->assertSame(4, $pick($p200, 'ram_32'));                                         // 128 GB
        $this->assertSame(3, $pick($p200, 'nvme_wb_1tb'));
        $this->assertSame(1, $pick($p200, 'nvme_save_2tb'));
        $this->assertSame(1, $pick($p200, 'rt_ccr2116'));
        $this->assertSame(5, $pick($p200, 'sw_pxt_48tx'));
        $this->assertContains(['code' => 'srv_diskless_pc', 'qty' => 140], $p200['works']);

        // Supplier prices: priced lines add up, the rest is «по запросу»; hardware gets no discounts.
        DB::table('equipment_items')->where('code', 'sw_pxt_48tx')->update(['price_usd' => 900]);
        DB::table('equipment_items')->where('code', 'rt_rb5009')->update(['price_usd' => 280]);
        $r = $this->calc(['pcs' => 50, 'tariff' => 'service', 'discount' => 20, 'discount_scope' => 'all',
            'equipment' => ['size' => 50, 'servers' => 1, 'lines' => [['code' => 'sw_pxt_48tx', 'qty' => 2, 'group' => 'network'], ['code' => 'rt_rb5009', 'qty' => 1, 'group' => 'network'], ['code' => 'nic_x710', 'qty' => 1, 'group' => 'server']]]]);
        $this->assertSame(2080.0, $r['equipment']['total']);
        $this->assertSame(1, $r['equipment']['missing']);
        $this->assertSame('server', $r['equipment']['lines'][0]['group']);
        $this->assertSame(240.0 + 2080.0, $r['totals']['first']);                             // 300 − 20% + оборудование

        $owner = User::factory()->create(['role' => 'owner']);
        $id = DB::table('equipment_items')->where('code', 'nic_x710')->value('id');
        $this->actingAs($owner)->post('/sales/prices/equipment/'.$id, ['kind' => 'nic', 'brand' => 'Intel', 'model' => 'X710-DA2', 'specs' => 'x', 'price_usd' => 210, 'active' => true])->assertRedirect();
        $this->assertSame(210.0, (float) DB::table('equipment_items')->where('id', $id)->value('price_usd'));
        $seller = User::factory()->create(['role' => 'sales']);
        $this->actingAs($seller)->getJson('/sales/equipment/preset?pcs=150')->assertOk()->assertJson(['size' => 150, 'servers' => 1]);
        $this->actingAs($seller)->post('/sales/prices/equipment/'.$id, ['kind' => 'nic', 'brand' => 'X', 'model' => 'Y', 'price_usd' => 1])->assertForbidden();
        $this->actingAs($seller)->post('/sales/quotes', ['client_name' => 'Новый клуб', 'pcs' => 50,
            'equipment' => ['size' => 50, 'lines' => [['code' => 'sw_pxt_48tx', 'qty' => 2, 'group' => 'network']]]])->assertRedirect();
        $this->assertEquals(1800, json_decode(DB::table('quotes')->value('result'), true)['totals']['equipment']);
    }
}
