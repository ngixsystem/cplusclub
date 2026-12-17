<?php

namespace App\Domain\Sales;

use Illuminate\Support\Facades\DB;

/**
 * Server and network equipment for a diskless club (CCBoot / iCafeCloud): the catalogue and
 * the ready-made builds for 30, 50, 100, 150 and 200 PCs. Prices are the supplier's, entered by
 * the owner on the «Прайс» page; until then a line shows «цена по запросу».
 *
 * Sizing (CCBoot guidance: 128 GB RAM for 60–200 PCs, two or more servers with load balancing
 * above 100 PCs): one server on gaming parts (MSI Z890, Intel Core Ultra, DDR5) up to 100 PCs, two from 150; 10G between servers,
 * switches and the router; one 48-port Pixietech access switch per 48 ports with 10% spare,
 * a Pixietech aggregation switch from 100 PCs; MikroTik sized by club.
 */
final class Equipment
{
    public const SIZES = [30, 50, 100, 150, 200];

    public const KINDS = [
        'motherboard' => 'Материнская плата', 'cpu' => 'Процессор', 'cooler' => 'Охлаждение', 'ram' => 'Память',
        'ssd_game' => 'Диск под игры', 'ssd_wb' => 'Диск writeback', 'ssd_sys' => 'Диск системы и образа', 'nic' => 'Сетевая карта',
        'case' => 'Корпус', 'psu' => 'Блок питания', 'router' => 'Роутер', 'switch_access' => 'Коммутатор доступа', 'switch_core' => 'Коммутатор ядра',
        'cable' => 'Кабели и модули', 'rack' => 'Стойка и монтаж', 'ups' => 'ИБП',
    ];

    public const GROUPS = ['server' => 'Сервер', 'network' => 'Сеть', 'power' => 'Стойка и питание'];

    /** code, kind, brand, model, specs */
    public static function catalog(): array
    {
        $rows = [
            ['mb_z890_pro', 'motherboard', 'MSI', 'PRO Z890-A WIFI', 'LGA1851, Intel Core Ultra 200S, 4 × DDR5 до 256 ГБ, ATX'],
            ['mb_z890_tomahawk', 'motherboard', 'MSI', 'MAG Z890 TOMAHAWK WIFI', 'LGA1851, игровая серия MAG, усиленное питание, 4 × DDR5 до 256 ГБ, ATX'],
            ['mb_z890_carbon', 'motherboard', 'MSI', 'MPG Z890 CARBON WIFI', 'LGA1851, топовая игровая серия MPG, 4 × DDR5 до 256 ГБ, ATX'],
            ['cpu_ultra5_245k', 'cpu', 'Intel', 'Core Ultra 5 245K', '14 ядер (6P + 8E), LGA1851'],
            ['cpu_ultra7_265k', 'cpu', 'Intel', 'Core Ultra 7 265K', '20 ядер (8P + 12E), LGA1851'],
            ['cpu_ultra9_285k', 'cpu', 'Intel', 'Core Ultra 9 285K', '24 ядра (8P + 16E), LGA1851'],
            ['cool_tower', 'cooler', '—', 'Башенный кулер LGA1851', 'Высота до 160 мм — входит в корпус 4U'],
            ['cool_aio360', 'cooler', '—', 'СЖО 360 мм LGA1851', 'Для Core Ultra 9 под длительной нагрузкой; нужен корпус с местом под радиатор'],
            ['ram_32', 'ram', 'Kingston', 'FURY Beast DDR5 32 ГБ 6000', 'Игровая DDR5, модуль 32 ГБ'],
            ['ram_48', 'ram', 'Kingston', 'FURY Beast DDR5 48 ГБ 6000', 'Игровая DDR5, модуль 48 ГБ'],
            ['nvme_4tb', 'ssd_game', 'Samsung', '990 PRO 4 ТБ', 'NVMe M.2 PCIe 4.0 — игровой диск'],
            ['nvme_2tb', 'ssd_game', 'Samsung', '990 PRO 2 ТБ', 'NVMe M.2 PCIe 4.0'],
            ['sata_1tb', 'ssd_wb', 'Samsung', '870 EVO 1 ТБ', 'SATA SSD — writeback, два диска для балансировки'],
            ['sata_2tb', 'ssd_wb', 'Samsung', '870 EVO 2 ТБ', 'SATA SSD — writeback, два диска для балансировки'],
            ['sata_500', 'ssd_sys', 'Samsung', '870 EVO 500 ГБ', 'SATA SSD — Windows Server и образ'],
            ['nic_x710', 'nic', 'Intel', 'X710-DA2', 'PCIe, 2 × 10G SFP+ — сервер к коммутатору'],
            ['case_4u', 'case', '—', 'Серверный корпус 4U 19"', 'Под игровую ATX-плату, места под 2.5"/3.5", рельсы'],
            ['psu_850', 'psu', '—', 'Блок питания 850 Вт 80+ Gold', 'ATX 3.1'],
            ['rt_rb5009', 'router', 'MikroTik', 'RB5009UG+S+IN', '7 × 1G, 1 × 2.5G, 1 × 10G SFP+, 4 ядра — до ~100 ПК, 2 провайдера'],
            ['rt_ccr2004', 'router', 'MikroTik', 'CCR2004-16G-2S+', '16 × 1G, 2 × 10G SFP+, 4 ядра — 100–200 ПК'],
            ['rt_ccr2116', 'router', 'MikroTik', 'CCR2116-12G-4S+', '12 × 1G, 4 × 10G SFP+, 16 ядер — большие клубы, несколько провайдеров'],
            ['sw_pxt_48tx', 'switch_access', 'Pixietech', 'PXT-S2790G-48TX', 'L3, 48 × 1G RJ45 + аплинки 10G SFP+, для бездисковых клубов'],
            ['sw_pxt_24tx', 'switch_access', 'Pixietech', 'PXT-S2790G-24TX', 'L3, 24 × 1G RJ45 + аплинки 10G SFP+'],
            ['sw_pxt_24fx', 'switch_core', 'Pixietech', 'PXT-S2790G-24FX', 'L3, оптические порты SFP — ядро: сервер, коммутаторы доступа, роутер. Уточните число портов 10G'],
            ['dac_3m', 'cable', '—', 'Кабель DAC SFP+ 10G, 3 м', 'Сервер, коммутаторы и роутер между собой'],
            ['sfp_rj45_10g', 'cable', '—', 'Модуль SFP+ 10GBase-T', 'Если у сервера 10G RJ45 на плате'],
            ['patch_cord', 'cable', '—', 'Патч-корд Cat6, 1 м', 'Патч-панель → коммутатор'],
            ['rack_22u', 'rack', '—', 'Шкаф 19" 22U, 600 × 800', 'До 50 ПК'],
            ['rack_42u', 'rack', '—', 'Шкаф 19" 42U, 600 × 1000', 'От 100 ПК'],
            ['patch_24', 'rack', '—', 'Патч-панель 24 порта Cat6', null],
            ['org_1u', 'rack', '—', 'Кабельный органайзер 1U', null],
            ['ups_1500', 'ups', '—', 'ИБП 1500 ВА, стоечный', 'Сервер, роутер и коммутаторы до 50 ПК'],
            ['ups_3000', 'ups', '—', 'ИБП 3000 ВА, стоечный', 'Сервер и сеть от 100 ПК'],
        ];
        $sort = 0;
        return array_map(function ($r) use (&$sort) {
            return ['code' => $r[0], 'kind' => $r[1], 'brand' => $r[2], 'model' => $r[3], 'specs' => $r[4], 'sort' => $sort += 10];
        }, $rows);
    }

    /** The ready-made build for a club: equipment lines by group, the matching works and notes. */
    public static function preset(int $pcs): array
    {
        $pcs = max(1, $pcs);
        $size = collect(self::SIZES)->first(fn ($s) => $s >= $pcs) ?? 200;
        $big = $size >= 150;
        $servers = $big ? 2 : 1;
        $ports = (int) ceil($pcs * 1.1) + 4;                 // PCs + 10% spare + admin, cashier, cameras
        $access = max(1, (int) ceil($ports / 48));
        $core = $size >= 100 ? 1 : 0;
        $panels = (int) ceil($ports / 24);

        $perServer = match (true) {
            $size <= 30 => ['cpu_ultra5_245k' => 1, 'ram_32' => 2, 'nvme_4tb' => 1, 'sata_1tb' => 2],
            $size <= 50 => ['cpu_ultra7_265k' => 1, 'ram_48' => 2, 'nvme_4tb' => 1, 'sata_1tb' => 2],
            $size <= 100 => ['cpu_ultra7_265k' => 1, 'ram_32' => 4, 'nvme_4tb' => 2, 'sata_2tb' => 2],
            $size <= 150 => ['cpu_ultra7_265k' => 1, 'ram_32' => 4, 'nvme_4tb' => 2, 'sata_1tb' => 2],
            default => ['cpu_ultra9_285k' => 1, 'ram_48' => 4, 'nvme_4tb' => 2, 'sata_2tb' => 2],
        };
        $cpu = array_slice($perServer, 0, 1, true);
        $board = $size >= 100 ? 'mb_z890_tomahawk' : 'mb_z890_pro';
        $server = [$board => 1] + $cpu + ['cool_tower' => 1] + array_slice($perServer, 1, null, true) + ['sata_500' => 1, 'nic_x710' => 1, 'case_4u' => 1, 'psu_850' => 1];
        $router = $size <= 50 ? 'rt_rb5009' : ($size <= 150 ? 'rt_ccr2004' : 'rt_ccr2116');
        $uplinks = $big ? 2 : 1;                              // 2 × 10G (LACP) per access switch in big clubs
        $dac = $servers * 2 + 1 + ($core ? $access * $uplinks : max(0, $access - 1));

        $lines = [];
        foreach ($server as $code => $q) $lines[] = ['code' => $code, 'qty' => $q * $servers, 'group' => 'server'];
        $lines[] = ['code' => $router, 'qty' => 1, 'group' => 'network'];
        $lines[] = ['code' => 'sw_pxt_48tx', 'qty' => $access, 'group' => 'network'];
        if ($core) $lines[] = ['code' => 'sw_pxt_24fx', 'qty' => 1, 'group' => 'network'];
        $lines[] = ['code' => 'dac_3m', 'qty' => $dac, 'group' => 'network'];
        $lines[] = ['code' => 'patch_cord', 'qty' => $panels * 24, 'group' => 'network'];
        $lines[] = ['code' => $size <= 50 ? 'rack_22u' : 'rack_42u', 'qty' => 1, 'group' => 'power'];
        $lines[] = ['code' => 'patch_24', 'qty' => $panels, 'group' => 'power'];
        $lines[] = ['code' => 'org_1u', 'qty' => $panels, 'group' => 'power'];
        $lines[] = ['code' => $size <= 50 ? 'ups_1500' : 'ups_3000', 'qty' => $big ? 2 : 1, 'group' => 'power'];

        $works = [['code' => 'srv_diskless', 'qty' => 1], ['code' => 'net_switch_managed', 'qty' => $access + $core], ['code' => 'net_mikrotik', 'qty' => 1],
            ['code' => 'net_rack', 'qty' => 1], ['code' => 'net_patch', 'qty' => $panels], ['code' => 'cp_ups', 'qty' => $big ? 2 : 1], ['code' => 'hw_new_pc', 'qty' => $servers]];
        if ($pcs > 50) $works[] = ['code' => 'srv_diskless_pc', 'qty' => $pcs - 50];

        $notes = [
            $servers > 1 ? "Два сервера с балансировкой нагрузки: при отказе одного клуб продолжает работать." : 'Один сервер CCBoot / iCafeCloud.',
            "Портов в сети: {$ports} (ПК + 10% запаса + касса, админ, камеры).",
            $core ? 'Коммутатор ядра соединяет сервер'.($servers > 1 ? 'ы' : '').', коммутаторы доступа и роутер по 10G.' : 'Сервер и роутер подключаются к коммутатору по 10G.',
        ];
        if ($pcs > 200) $notes[] = 'Для клубов больше 200 ПК нужен отдельный проект — сборка показана для 200.';

        return ['size' => $size, 'pcs' => $pcs, 'servers' => $servers, 'ports' => $ports, 'lines' => $lines, 'works' => $works, 'notes' => $notes];
    }

    /** Prices equipment lines (no discounts on hardware). */
    public static function price(array $lines, float $rate): array
    {
        $want = [];
        foreach ($lines as $l) {
            $q = (int) round((float) ($l['qty'] ?? 0));
            if (! empty($l['code']) && $q > 0) {
                $g = in_array($l['group'] ?? '', array_keys(self::GROUPS), true) ? $l['group'] : 'network';
                $key = $g.':'.$l['code'];
                $want[$key] = ['code' => (string) $l['code'], 'group' => $g, 'qty' => min(10000, ($want[$key]['qty'] ?? 0) + $q)];
            }
        }
        if (! $want) return ['lines' => [], 'total' => 0.0, 'total_uzs' => 0, 'missing' => 0];
        $items = DB::table('equipment_items')->whereIn('code', array_column($want, 'code'))->where('active', true)->get()->keyBy('code');
        $order = array_flip(array_keys(self::GROUPS));
        $out = collect($want)->filter(fn ($w) => isset($items[$w['code']]))->map(function ($w) use ($items, $rate) {
            $it = $items[$w['code']];
            $price = $it->price_usd !== null && (float) $it->price_usd > 0 ? (float) $it->price_usd : null;
            $sum = $price !== null ? round($price * $w['qty'], 2) : null;
            return ['code' => $w['code'], 'group' => $w['group'], 'kind' => $it->kind, 'brand' => $it->brand, 'model' => $it->model, 'specs' => $it->specs,
                'qty' => $w['qty'], 'unit_price' => $price, 'sum_usd' => $sum, 'sum_uzs' => $sum !== null ? (int) (round($sum * $rate / 1000) * 1000) : null, 'sort' => (int) $it->sort];
        })->sortBy(fn ($l) => [$order[$l['group']], $l['sort']])->values();
        $total = round($out->sum(fn ($l) => $l['sum_usd'] ?? 0), 2);
        return ['lines' => $out->map(function ($l) { unset($l['sort']); return $l; })->all(), 'total' => $total,
            'total_uzs' => (int) (round($total * $rate / 1000) * 1000), 'missing' => $out->whereNull('unit_price')->count()];
    }
}
