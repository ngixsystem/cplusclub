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

    public function test_volume_free_parts_visit_credit_and_seller_discount(): void
    {
        $r = $this->calc(['pcs' => 60, 'lines' => [['code' => 'hw_gpu', 'qty' => 50], ['code' => 'hw_select', 'qty' => 1], ['code' => 'visit_std', 'qty' => 1],
            ['code' => 'rep_cleaning', 'qty' => 10]], 'discount' => 10]);
        $this->assertNull($r['tariff']);
        $this->assertSame(4.0, $this->line($r, 'hw_gpu')['unit_price']);                      // $5 − 20% от 50 шт
        $this->assertSame('комплектующие ставим мы', $this->line($r, 'hw_select')['free']);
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
        $this->assertSame('КП-'.now()->format('y').'-0001', $q->number);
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

        Http::fake(['cbu.uz/*' => Http::response([['Ccy' => 'USD', 'Rate' => '12087.45', 'Date' => '17.12.2026']])]);
        $this->assertSame(12087.45, \App\Domain\Sales\Rates::fetch());
        $this->assertSame(12087.45, \App\Domain\Sales\Rates::current()['rate']);
    }
}
