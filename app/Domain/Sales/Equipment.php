<?php

namespace App\Domain\Sales;

use Illuminate\Support\Facades\DB;

/**
 * Server and network equipment for a diskless club (CCBoot / iCafeCloud): the catalogue and
 * the ready-made builds for 30, 50, 100, 150 and 200 PCs. Prices are the supplier's, entered by
 * the owner on the «Прайс» page; until then a line shows «цена по запросу».
 *
 * Sizing follows CCBoot (ccboot.com → Server requirements / Server hardware example / Network):
 *  - RAM: 10–30 PCs 32 GB, 30–70 64 GB, 70–100 128 GB+; the 100–200 example is 128 GB DDR5 (4 × 32).
 *  - Separate SSDs for Windows, the image, games and writeback; at least two writeback disks
 *    (CCBoot balances them itself, no RAID); a 4 TB NVMe for games and a save-data disk from 100 PCs.
 *  - Gaming parts: Core i5-class up to 60 PCs, i9-class with a top Z-series board for 100–200.
 *  - One 10G port on the server from 30 PCs, two 10G ports above 50 PCs, the card in PCIE_1 (x16).
 *  - One server covers up to 200 PCs; a second one is an optional reserve.
 */
final class Equipment
{
    public const SIZES = [30, 50, 100, 150, 200];

    public const KINDS = [
        'motherboard' => 'Материнская плата', 'cpu' => 'Процессор', 'cooler' => 'Охлаждение', 'ram' => 'Память',
        'ssd_sys' => 'Диск системы', 'ssd_img' => 'Диск образа', 'ssd_game' => 'Диск под игры', 'ssd_wb' => 'Диск writeback', 'ssd_save' => 'Диск сохранений', 'nic' => 'Сетевая карта',
        'case' => 'Корпус', 'psu' => 'Блок питания', 'router' => 'Роутер', 'switch_access' => 'Коммутатор доступа', 'switch_core' => 'Коммутатор ядра',
        'cable' => 'Кабели и модули', 'rack' => 'Стойка и монтаж', 'ups' => 'ИБП',
    ];

    public const GROUPS = ['server' => 'Сервер', 'network' => 'Сеть', 'power' => 'Стойка и питание'];

    /** code, kind, brand, model, specs */
    public static function catalog(): array
    {
        $rows = [
            ['mb_z890_pro', 'motherboard', 'MSI', 'PRO Z890-A WIFI', 'LGA1851, 4 × DDR5, 2 × PCIe x16, M.2 NVMe под writeback и игры, ATX — до 60 ПК'],
            ['mb_z890_tomahawk', 'motherboard', 'MSI', 'MAG Z890 TOMAHAWK WIFI', 'LGA1851, игровая серия MAG, 4 × DDR5, 2 × PCIe x16, ATX — 60–100 ПК'],
            ['mb_z890_godlike', 'motherboard', 'MSI', 'MEG Z890 GODLIKE', 'LGA1851, топовая серия MEG, много слотов M.2 — 100–200 ПК (CCBoot для этого размера берёт MEG GODLIKE)'],
            ['mb_z890_carbon', 'motherboard', 'MSI', 'MPG Z890 CARBON WIFI', 'LGA1851, игровая серия MPG, 4 × DDR5, ATX'],
            ['cpu_ultra5_245k', 'cpu', 'Intel', 'Core Ultra 5 245K', '14 ядер (6P + 8E), со встроенной графикой — уровень Core i5, до 60 ПК'],
            ['cpu_ultra7_265k', 'cpu', 'Intel', 'Core Ultra 7 265K', '20 ядер (8P + 12E), со встроенной графикой — 60–100 ПК'],
            ['cpu_ultra9_285k', 'cpu', 'Intel', 'Core Ultra 9 285K', '24 ядра (8P + 16E), со встроенной графикой — уровень Core i9, 100–200 ПК'],
            ['cool_tower', 'cooler', '—', 'Башенный кулер LGA1851, 2 вентилятора', 'Высота до 160 мм — входит в корпус 4U'],
            ['cool_aio360', 'cooler', '—', 'СЖО 360 мм LGA1851', 'Если корпус с местом под радиатор'],
            ['ram_16', 'ram', 'Kingston', 'FURY Beast DDR5 16 ГБ 6000', 'Игровая DDR5, без подсветки'],
            ['ram_32', 'ram', 'Kingston', 'FURY Beast DDR5 32 ГБ 6000', 'Игровая DDR5, без подсветки'],
            ['ram_48', 'ram', 'Kingston', 'FURY Beast DDR5 48 ГБ 6000', 'Игровая DDR5, без подсветки'],
            ['sata_500', 'ssd_sys', 'Samsung', '870 EVO 500 ГБ', 'SATA SSD — Windows Server и CCBoot'],
            ['sys_1tb', 'ssd_sys', 'Samsung', '870 EVO 1 ТБ', 'SATA SSD — Windows Server и CCBoot'],
            ['img_500', 'ssd_img', 'Samsung', '870 EVO 500 ГБ', 'SATA SSD — отдельный диск под образ клиентов'],
            ['nvme_2tb', 'ssd_game', 'Samsung', '990 PRO 2 ТБ', 'NVMe — онлайн-игры'],
            ['nvme_4tb', 'ssd_game', 'Samsung', '990 PRO 4 ТБ', 'NVMe — онлайн-игры'],
            ['nvme_wb_500', 'ssd_wb', 'Samsung', '980 PRO 500 ГБ', 'NVMe — writeback, отдельными дисками без RAID'],
            ['nvme_wb_1tb', 'ssd_wb', 'Samsung', '980 PRO 1 ТБ', 'NVMe — writeback, отдельными дисками без RAID'],
            ['sata_1tb', 'ssd_wb', 'Samsung', '870 EVO 1 ТБ', 'SATA SSD — writeback (дешевле NVMe)'],
            ['sata_2tb', 'ssd_wb', 'Samsung', '870 EVO 2 ТБ', 'SATA SSD — writeback (дешевле NVMe)'],
            ['nvme_save_2tb', 'ssd_save', 'Samsung', '990 PRO 2 ТБ', 'NVMe — сохранения игр и профили'],
            ['sata_offline_2tb', 'ssd_save', 'Samsung', 'PM893 1,92 ТБ', 'SATA SSD — офлайн-игры (по желанию)'],
            ['nic_x710', 'nic', 'Intel', 'X710-DA2', '2 × 10G SFP+, в слот PCIE_1 (x16). До 50 ПК занят 1 порт, больше 50 — оба'],
            ['nic_x550', 'nic', 'Intel', 'X550-T2', '2 × 10GBase-T (RJ45) — если коммутатор с медными 10G'],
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
            ['cable_cat6_305', 'cable', '—', 'Бухта кабеля Cat6, 305 м', 'Витая пара для прокладки точек сети, ~15 м на место'],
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
    public static function preset(int $pcs, ?int $games = null, ?int $future = null): array
    {
        $pcs = max(1, $pcs);
        $target = max($pcs, (int) $future);                  // infrastructure is built for the planned size
        $size = collect(self::SIZES)->first(fn ($s) => $s >= $target) ?? 200;
        $big = $size >= 150;
        $servers = 1;                                         // CCBoot: one server up to 200 PCs; a reserve is optional
        $ports = (int) ceil($target * 1.1) + 4;              // PCs + 10% spare + admin, cashier, cameras
        $points = (int) ceil($pcs * 1.1) + 4;                // network points laid now
        $access = max(1, (int) ceil($ports / 48));
        $core = $size >= 100 ? 1 : 0;
        $panels = (int) ceil($ports / 24);
        $tenG = $size > 50 ? 2 : 1;                           // 10G ports used on the server

        // Order inside a server: board, CPU, cooler, RAM, disks, NIC, case, PSU.
        $server = match (true) {
            $size <= 30 => ['mb_z890_pro' => 1, 'cpu_ultra5_245k' => 1, 'cool_tower' => 1, 'ram_16' => 2,                // 32 GB
                'sata_500' => 1, 'img_500' => 1, 'nvme_2tb' => 1, 'nvme_wb_500' => 2],
            $size <= 50 => ['mb_z890_pro' => 1, 'cpu_ultra5_245k' => 1, 'cool_tower' => 1, 'ram_32' => 2,                // 64 GB
                'sata_500' => 1, 'img_500' => 1, 'nvme_2tb' => 1, 'nvme_wb_500' => 2],
            $size <= 100 => ['mb_z890_tomahawk' => 1, 'cpu_ultra7_265k' => 1, 'cool_tower' => 1, 'ram_32' => 4,         // 128 GB
                'sys_1tb' => 1, 'img_500' => 1, 'nvme_4tb' => 1, 'nvme_wb_1tb' => 3],
            default => ['mb_z890_godlike' => 1, 'cpu_ultra9_285k' => 1, 'cool_tower' => 1, 'ram_32' => 4,               // 128 GB
                'sys_1tb' => 1, 'img_500' => 1, 'nvme_4tb' => 1, 'nvme_wb_1tb' => 3, 'nvme_save_2tb' => 1],
        };
        // Game library: ~60 GB a game on average, ~15% headroom for updates.
        $gameNote = null;
        if ($games) {
            $tb = round($games * 0.07, 1);
            unset($server['nvme_2tb'], $server['nvme_4tb']);
            [$code, $n] = $tb <= 1.8 ? ['nvme_2tb', 1] : ['nvme_4tb', max(1, (int) ceil($tb / 3.6))];
            $wb = array_filter($server, fn ($q, $c) => str_starts_with($c, 'nvme_wb') || $c === 'nvme_save_2tb', ARRAY_FILTER_USE_BOTH);
            $server = array_diff_key($server, $wb) + [$code => $n] + $wb;
            $gameNote = "Игр: {$games} — примерно {$tb} ТБ с запасом на обновления → ".($n > 1 ? "{$n} × " : '').($code === 'nvme_2tb' ? 'NVMe 2 ТБ' : 'NVMe 4 ТБ').' под игры.';
        }
        $server += ['nic_x710' => 1, 'case_4u' => 1, 'psu_850' => 1];
        $ram = ['ram_16' => 16, 'ram_32' => 32, 'ram_48' => 48];
        $ramGb = collect($server)->filter(fn ($q, $c) => isset($ram[$c]))->map(fn ($q, $c) => $q * $ram[$c])->sum();
        $m2 = collect($server)->filter(fn ($q, $c) => str_starts_with($c, 'nvme'))->sum();
        $router = $size <= 50 ? 'rt_rb5009' : ($size <= 150 ? 'rt_ccr2004' : 'rt_ccr2116');
        $uplinks = $big ? 2 : 1;                              // 2 × 10G (LACP) per access switch in big clubs
        $dac = $servers * $tenG + 1 + ($core ? $access * $uplinks : max(0, $access - 1));
        $spools = max(1, (int) ceil($points * 15 / 305));    // ~15 m to a seat, 305 m spool

        $lines = [];
        foreach ($server as $code => $q) $lines[] = ['code' => $code, 'qty' => $q * $servers, 'group' => 'server'];
        $lines[] = ['code' => $router, 'qty' => 1, 'group' => 'network'];
        $lines[] = ['code' => 'sw_pxt_48tx', 'qty' => $access, 'group' => 'network'];
        if ($core) $lines[] = ['code' => 'sw_pxt_24fx', 'qty' => 1, 'group' => 'network'];
        $lines[] = ['code' => 'dac_3m', 'qty' => $dac, 'group' => 'network'];
        $lines[] = ['code' => 'cable_cat6_305', 'qty' => $spools, 'group' => 'network'];
        $lines[] = ['code' => 'patch_cord', 'qty' => $points, 'group' => 'network'];
        $lines[] = ['code' => $size <= 50 ? 'rack_22u' : 'rack_42u', 'qty' => 1, 'group' => 'power'];
        $lines[] = ['code' => 'patch_24', 'qty' => $panels, 'group' => 'power'];
        $lines[] = ['code' => 'org_1u', 'qty' => $panels, 'group' => 'power'];
        $lines[] = ['code' => $size <= 50 ? 'ups_1500' : 'ups_3000', 'qty' => $big ? 2 : 1, 'group' => 'power'];

        $works = [['code' => 'net_point', 'qty' => $points], ['code' => 'net_project', 'qty' => 1], ['code' => 'srv_diskless', 'qty' => 1],
            ['code' => 'net_switch_managed', 'qty' => $access + $core], ['code' => 'net_mikrotik', 'qty' => 1],
            ['code' => 'net_rack', 'qty' => 1], ['code' => 'net_patch', 'qty' => $panels], ['code' => 'cp_ups', 'qty' => $big ? 2 : 1], ['code' => 'hw_new_pc', 'qty' => $servers]];
        if ($pcs > 50) $works[] = ['code' => 'srv_diskless_pc', 'qty' => $pcs - 50];

        $notes = [
            "Сборка по рекомендациям CCBoot: {$ramGb} ГБ DDR5, отдельные SSD под систему, образ, игры и writeback".($size >= 150 ? ', диск под сохранения' : '').'.',
            "Writeback — {$server[$size <= 50 ? 'nvme_wb_500' : 'nvme_wb_1tb']} отдельных диска без RAID: CCBoot сам распределяет нагрузку. Нужно слотов M.2 на плате: {$m2}.",
            'Сетевая карта 10G — в слот PCIE_1 (x16); '.($tenG > 1 ? 'больше 50 ПК — к коммутатору идут оба порта 10G.' : 'к коммутатору идёт один порт 10G.'),
            "Точек сети сейчас: {$points} (ПК + 10% запаса + касса, админ, камеры) — кабель: {$spools} бухт по 305 м.",
            $core ? 'Коммутатор ядра соединяет сервер, коммутаторы доступа и роутер по 10G.' : 'Сервер и роутер подключаются к коммутатору по 10G.',
        ];
        if ($gameNote) $notes[] = $gameNote;
        if ($target > $pcs) $notes[] = "Сервер, коммутаторы, роутер и шкаф — с запасом на расширение до {$target} ПК (портов {$ports}); точки сети и кабель — на {$pcs} ПК сейчас.";
        if ($big) $notes[] = 'Один сервер тянет до 200 ПК. Для резерва можно добавить второй такой же сервер.';
        if ($target > 200) $notes[] = 'Для клубов больше 200 ПК нужен отдельный проект — сборка показана для 200.';

        return ['size' => $size, 'pcs' => $pcs, 'target' => $target, 'games' => $games, 'servers' => $servers, 'ports' => $ports, 'points' => $points,
            'lines' => $lines, 'works' => $works, 'notes' => $notes];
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
