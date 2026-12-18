<?php

namespace App\Domain\Sales;

use Illuminate\Support\Facades\DB;

/**
 * Prices a quote. One place for every rule of the price list, used by the live calculator,
 * the saved quote and its PDF:
 *  - monthly fee = tariff base + rate per PC;
 *  - volume prices per line (hardware: from 20 PCs −15%, from 50 −20%; repair: own price from 10 pcs);
 *  - free: items included in the tariff, the network project from 20 points, parts selection when
 *    we install the parts, the Tashkent visit when the visit's works reach $100;
 *  - subscribers (any tariff) get the subscriber discount on one-time works;
 *  - the seller's discount (up to the configured maximum) on one-time works or on everything.
 */
final class Calculator
{
    public static function settings(): array
    {
        return DB::table('sales_settings')->pluck('value', 'key')->map(fn ($v) => json_decode($v, true))->all() + PriceCatalog::settings();
    }

    /**
     * @param array{pcs?:int, city?:string, tariff?:?string, lines?:array<int,array{code:string,qty:numeric}>, discount?:numeric, discount_scope?:string} $in
     */
    public function price(array $in, ?float $rate = null): array
    {
        $set = self::settings();
        $rate ??= Rates::current()['rate'];
        $pcs = max(0, min(5000, (int) ($in['pcs'] ?? 0)));
        $tariff = ! empty($in['tariff']) ? DB::table('sales_tariffs')->where('code', $in['tariff'])->where('active', true)->first() : null;
        $discount = max(0, min((float) $set['max_discount'], round((float) ($in['discount'] ?? 0), 2)));
        $scope = ($in['discount_scope'] ?? 'once') === 'all' ? 'all' : 'once';
        $subPct = $tariff ? (float) $set['subscriber_pct'] : 0;

        // Requested lines: one per code, positive quantities only.
        $want = [];
        foreach ($in['lines'] ?? [] as $l) {
            $q = round((float) ($l['qty'] ?? 0), 2);
            if (! empty($l['code']) && $q > 0) $want[(string) $l['code']] = min(100000, ($want[(string) $l['code']] ?? 0) + $q);
        }
        $items = $want ? DB::table('price_items')->whereIn('code', array_keys($want))->where('active', true)->get()->keyBy('code') : collect();
        $qty = fn (string $code) => (float) ($want[$code] ?? 0);
        $toUzs = fn (float $usd) => (int) (round($usd * $rate / 1000) * 1000);

        $lines = [];
        foreach ($want as $code => $q) {
            $it = $items[$code] ?? null;
            if (! $it) continue;
            $inUzs = $it->price_usd === null;
            $base = $inUzs ? (float) $it->price_uzs : (float) $it->price_usd;
            [$base, $name, $note] = PriceCatalog::sized($code, $base, $it->name, $it->note, $pcs);
            $unit = $base;
            $notes = [];
            // Volume price
            foreach (array_reverse(json_decode((string) $it->volume, true) ?: []) as $v) {
                if ($q >= $v['min']) {
                    if (isset($v['pct'])) { $unit = round($unit * (1 - $v['pct'] / 100), 2); $notes[] = 'от '.$v['min'].' шт: −'.$v['pct'].'%'; }
                    elseif (isset($v['uzs'])) { $unit = (float) $v['uzs']; $notes[] = 'цена от '.$v['min'].' шт'; }
                    break;
                }
            }
            $list = $q * $base;
            $sum = round($q * $unit, 2);
            $lines[$code] = ['code' => $code, 'category' => $it->category, 'name' => $name, 'unit' => $it->unit, 'qty' => $q,
                'currency' => $inUzs ? 'uzs' : 'usd', 'unit_price' => $unit, 'list' => round($list, 2), 'sum' => $sum,
                'from' => (bool) $it->from_price, 'note' => $note, 'notes' => $notes, 'free' => null, 'discountable' => (bool) $it->discountable];
        }

        // Free items
        $free = function (string $code, string $why) use (&$lines) {
            if (isset($lines[$code])) { $lines[$code]['free'] = $why; $lines[$code]['sum'] = 0.0; $lines[$code]['sub_off'] = 0.0; }
        };
        if ($tariff) foreach ($lines as $code => $l) if ($items[$code]->free_with_tariff) $free($code, 'входит в тариф');
        $points = $qty('net_point') + ($pcs > 0 ? $pcs : 50) * $qty('pkg_net50');
        if ($points >= (float) $set['net_project_free_points']) $free('net_project', 'при монтаже от '.$set['net_project_free_points'].' точек');
        if (collect($lines)->contains(fn ($l) => ($l['category'] === 'hardware' && $l['code'] !== 'hw_select') || $l['code'] === 'pkg_seat')) $free('hw_select', 'комплектующие ставим мы');

        // Subscriber discount, then the visit credit (counted on works after discounts)
        foreach ($lines as &$l) {
            $l['sub_off'] = 0.0;
            if ($subPct && $l['discountable'] && ! $l['free'] && $l['sum'] > 0) {
                $l['sub_off'] = round($l['sum'] * $subPct / 100, 2);
                $l['sum'] = round($l['sum'] - $l['sub_off'], 2);
            }
        }
        unset($l);
        $usdOf = fn (array $l) => $l['currency'] === 'uzs' ? $l['sum'] / $rate : $l['sum'];
        if (isset($lines['visit_std'])) {
            $works = collect($lines)->reject(fn ($l) => $l['category'] === 'visit' && str_starts_with($l['code'], 'visit_'))->sum($usdOf);
            if ($works >= (float) $set['visit_credit_usd']) $free('visit_std', 'работ за визит от $'.$set['visit_credit_usd']);
        }

        // Totals
        $sortKey = array_flip(array_keys(PriceCatalog::CATEGORIES));
        $lines = collect($lines)->sortBy(fn ($l) => [$sortKey[$l['category']] ?? 99, $items[$l['code']]->sort])->values()
            ->map(function ($l) use ($rate, $toUzs) {
                $l['sum_usd'] = round($l['currency'] === 'uzs' ? $l['sum'] / $rate : $l['sum'], 2);
                $l['sum_uzs'] = $l['currency'] === 'uzs' ? (int) round($l['sum']) : $toUzs($l['sum']);
                $l['list_usd'] = round($l['currency'] === 'uzs' ? $l['list'] / $rate : $l['list'], 2);
                return $l;
            })->all();
        $onceList = round(collect($lines)->sum('list_usd'), 2);
        $onceAfter = round(collect($lines)->sum('sum_usd'), 2);
        $monthlyList = $tariff ? round((float) $tariff->base_usd + $pcs * (float) $tariff->per_pc_usd, 2) : 0.0;
        $onceSellerOff = round($onceAfter * $discount / 100, 2);
        $monthlySellerOff = $scope === 'all' ? round($monthlyList * $discount / 100, 2) : 0.0;
        $once = round($onceAfter - $onceSellerOff, 2);
        $monthly = round($monthlyList - $monthlySellerOff, 2);
        // Equipment: supplier prices, no discounts; lines without a price are shown «по запросу».
        $eqIn = is_array($in['equipment'] ?? null) ? $in['equipment'] : [];
        $eq = Equipment::price($eqIn['lines'] ?? [], $rate);
        $eq += ['size' => isset($eqIn['size']) ? (int) $eqIn['size'] : null, 'servers' => isset($eqIn['servers']) ? max(1, (int) $eqIn['servers']) : null];

        return [
            'rate' => $rate, 'pcs' => $pcs, 'city' => ($in['city'] ?? 'tashkent') === 'region' ? 'region' : 'tashkent',
            'tariff' => $tariff ? ['code' => $tariff->code, 'name' => $tariff->name, 'base_usd' => (float) $tariff->base_usd, 'per_pc_usd' => (float) $tariff->per_pc_usd,
                'features' => json_decode($tariff->features, true)] : null,
            'discount' => $discount, 'discount_scope' => $scope, 'subscriber_pct' => $subPct,
            'lines' => $lines,
            'equipment' => $eq,
            'totals' => [
                'monthly_list' => $monthlyList, 'monthly_off' => $monthlySellerOff, 'monthly' => $monthly, 'monthly_uzs' => $toUzs($monthly),
                'once_list' => $onceList, 'once_benefits' => round($onceList - $onceAfter, 2), 'once_seller_off' => $onceSellerOff,
                'once' => $once, 'once_uzs' => $toUzs($once),
                'equipment' => $eq['total'], 'equipment_uzs' => $eq['total_uzs'], 'equipment_missing' => $eq['missing'],
                'first' => round($monthly + $once + $eq['total'], 2), 'first_uzs' => $toUzs($monthly + $once + $eq['total']),
                'saved' => round($onceList - $once + $monthlySellerOff, 2),
                'has_from' => collect($lines)->contains(fn ($l) => $l['from'] && ! $l['free']),
            ],
        ];
    }

    /** Monthly fee of every active tariff for the given number of PCs (for the tariff cards). */
    public static function tariffs(int $pcs): array
    {
        return DB::table('sales_tariffs')->where('active', true)->orderBy('sort')->get()->map(fn ($t) => [
            'code' => $t->code, 'name' => $t->name, 'base_usd' => (float) $t->base_usd, 'per_pc_usd' => (float) $t->per_pc_usd,
            'features' => json_decode($t->features, true), 'monthly' => round((float) $t->base_usd + $pcs * (float) $t->per_pc_usd, 2),
        ])->all();
    }
}
