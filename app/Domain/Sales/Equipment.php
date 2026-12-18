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

    /** Board limits from MSI's spec pages: DIMM slots, max RAM, M.2 slots (GODLIKE: 6 onboard + 2 on the M.2 card), SATA ports. */
    public const BOARDS = [
        'mb_z890_pro' => ['dimm' => 4, 'ram' => 256, 'm2' => 4, 'sata' => 4],
        'mb_z890_tomahawk' => ['dimm' => 4, 'ram' => 256, 'm2' => 4, 'sata' => 4],
        'mb_z890_carbon' => ['dimm' => 4, 'ram' => 256, 'm2' => 5, 'sata' => 4],
        'mb_z890_godlike' => ['dimm' => 4, 'ram' => 256, 'm2' => 8, 'sata' => 4],
    ];

    /** Rack units each item takes; a rack's own size is its capacity. */
    private const UNITS = ['case_4u' => 4, 'sw_pxt_48tx' => 1, 'sw_pxt_24tx' => 1, 'sw_pxt_24fx' => 1, 'rt_rb5009' => 1, 'rt_ccr2004' => 1, 'rt_ccr2116' => 1,
        'patch_24' => 1, 'org_1u' => 1, 'ups_1500' => 2, 'ups_3000' => 2];
    private const RACKS = ['rack_22u' => 22, 'rack_42u' => 42];

    private static function modelOf(string $code): string
    {
        foreach (self::catalog() as $i) if ($i['code'] === $code) return 'MSI '.$i['model'];
        return $code;
    }

    /** RAM CCBoot recommends for the club size, GB. */
    public static function ramFor(int $pcs): int
    {
        return $pcs <= 30 ? 32 : ($pcs <= 70 ? 64 : 128);
    }

    /**
     * Compatibility of a build: board limits (RAM, M.2, SATA), the CCBoot minimums (RAM, two writeback
     * disks, a 10G card), parts per server, switch ports for the PCs and rack units.
     * @param array<int,array{code:string,kind:string,qty:int|float}> $lines priced lines
     * @return array<int,array{level:'error'|'warn',text:string}>
     */
    public static function check(array $lines, int $pcs): array
    {
        $out = [];
        $err = function (string $t) use (&$out) { $out[] = ['level' => 'error', 'text' => $t]; };
        $warn = function (string $t) use (&$out) { $out[] = ['level' => 'warn', 'text' => $t]; };
        $sum = fn (callable $f) => (int) collect($lines)->filter($f)->sum('qty');
        $kind = fn (string ...$k) => $sum(fn ($l) => in_array($l['kind'], $k, true));
        $code = fn (string $c) => $sum(fn ($l) => $l['code'] === $c);

        $boards = collect($lines)->where('kind', 'motherboard');
        $servers = (int) $boards->sum('qty');
        $serverParts = $kind('cpu', 'ram', 'ssd_sys', 'ssd_img', 'ssd_game', 'ssd_wb', 'ssd_save', 'nic', 'case', 'psu', 'cooler');
        if ($serverParts && ! $servers) $err('В сборке нет материнской платы — без неё сервер не собрать.');
        if ($servers) {
            if ($boards->count() > 1) $warn('В сборке разные материнские платы — проверьте, что это осознанно (резервный сервер другой модели).');
            $lim = self::BOARDS[$boards->first()['code']] ?? ['dimm' => 4, 'ram' => 256, 'm2' => 4, 'sata' => 4];
            $board = $boards->first()['model'] ?? 'плата';
            $per = fn (int $n) => $n / $servers;
            if ($kind('cpu') !== $servers) $err("Процессоров {$kind('cpu')}, а плат {$servers} — нужно по одному на сервер.");
            if ($kind('cooler') < $kind('cpu')) $err('Не на каждый процессор есть кулер.');
            if ($kind('psu') < $servers) $err('Не на каждый сервер есть блок питания.');
            if ($kind('case') < $servers) $warn('Не на каждый сервер есть корпус.');
            $mods = $kind('ram');
            $gbTotal = collect($lines)->where('kind', 'ram')->sum(fn ($l) => $l['qty'] * (preg_match('/(\d+)\s*ГБ/u', $l['model'] ?? '', $m) ? (int) $m[1] : 0));
            if ($per($mods) > $lim['dimm']) $err("Модулей памяти {$per($mods)} на сервер, а слотов на {$board} — {$lim['dimm']}.");
            if ($per($gbTotal) > $lim['ram']) $err("Памяти {$per($gbTotal)} ГБ на сервер — больше максимума платы ({$lim['ram']} ГБ).");
            if ($mods && $per($mods) % 2) $warn('Нечётное число модулей памяти — двухканальный режим не заработает, ставьте парами.');
            if ($pcs > 0 && $mods && $per($gbTotal) < self::ramFor($pcs)) $warn('Памяти '.$per($gbTotal).' ГБ — CCBoot для '.$pcs.' ПК рекомендует от '.self::ramFor($pcs).' ГБ.');
            $nvme = $sum(fn ($l) => str_starts_with($l['code'], 'nvme'));
            if ($per($nvme) > $lim['m2']) $err("NVMe-дисков {$per($nvme)} на сервер, а слотов M.2 на {$board} — {$lim['m2']}. Возьмите плату с большим числом M.2 или замените часть дисков на SATA.");
            $sata = $kind('ssd_sys', 'ssd_img', 'ssd_game', 'ssd_wb', 'ssd_save') - $nvme;
            if ($per($sata) > $lim['sata']) $err("SATA-дисков {$per($sata)} на сервер, а портов SATA на плате — {$lim['sata']}.");
            if ($per($kind('ssd_wb')) < 2) $warn('Writeback-дисков меньше двух — CCBoot рекомендует от двух отдельных дисков на сервер.');
            if (! $kind('ssd_game')) $warn('Нет диска под игры.');
            if (! $kind('ssd_sys')) $warn('Нет диска под систему сервера.');
            if ($pcs > 30 && $kind('nic') < $servers) $err('Нет сетевой карты 10G — CCBoot требует 10G на сервере от 30 ПК.');
            if ($code('cool_aio360') && $code('case_4u')) $warn('СЖО 360 мм обычно не помещается в корпус 4U — проверьте место под радиатор.');
        }
        $access = $code('sw_pxt_48tx') * 48 + $code('sw_pxt_24tx') * 24;
        if ($pcs > 0 && ($access || $kind('router'))) {
            $need = (int) ceil($pcs * 1.1) + 4;
            if ($access < $pcs + 2) $err("Портов на коммутаторах доступа {$access}, а ПК {$pcs} — не хватит даже без запаса.");
            elseif ($access < $need) $warn("Портов {$access} — без запаса: на {$pcs} ПК с кассой, админом и камерами нужно около {$need}.");
            $panels = $code('patch_24') * 24;
            if ($code('patch_24') && $panels < $pcs) $warn("Патч-панелей на {$panels} портов — меньше, чем ПК.");
        }
        if ($access && ! $kind('router')) $warn('В сборке нет роутера.');
        if (($code('sw_pxt_48tx') + $code('sw_pxt_24tx')) >= 3 && ! $code('sw_pxt_24fx')) $warn('Три и больше коммутатора без коммутатора ядра — сервер упрётся в один uplink.');
        $rack = collect(self::RACKS)->map(fn ($u, $c) => $u * $code($c))->sum();
        $units = collect(self::UNITS)->map(fn ($u, $c) => $u * $code($c))->sum();
        if ($rack && $units > $rack) $err("В шкаф нужно {$units}U, а он на {$rack}U — возьмите шкаф больше.");
        elseif ($rack && $units > $rack * 0.85) $warn("Шкаф заполнен на {$units} из {$rack}U — почти не остаётся места на расширение.");
        return $out;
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
            $gameNote = "Игры: {$games} шт. ≈ {$tb} ТБ → ".($n > 1 ? "{$n} × " : '').($code === 'nvme_2tb' ? 'NVMe 2 ТБ' : 'NVMe 4 ТБ').'.';
        }
        $server += ['nic_x710' => 1, 'case_4u' => 1, 'psu_850' => 1];
        $ram = ['ram_16' => 16, 'ram_32' => 32, 'ram_48' => 48];
        $ramGb = collect($server)->filter(fn ($q, $c) => isset($ram[$c]))->map(fn ($q, $c) => $q * $ram[$c])->sum();
        $m2 = collect($server)->filter(fn ($q, $c) => str_starts_with($c, 'nvme'))->sum();
        // More NVMe than the board has M.2 slots (a big game library) → the next board that fits.
        $board = array_key_first($server);
        if ($m2 > self::BOARDS[$board]['m2']) {
            $fit = collect(self::BOARDS)->filter(fn ($b) => $b['m2'] >= $m2)->sortBy('m2')->keys()->first() ?? 'mb_z890_godlike';
            $server = [$fit => 1] + array_diff_key($server, [$board => 1]);
            $notes0 = 'Дисков M.2: '.$m2.' — плата заменена на '.self::modelOf($fit).', на прежней не хватает слотов.';
        }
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

        $wbN = $server[$size <= 50 ? 'nvme_wb_500' : 'nvme_wb_1tb'];
        $notes = [
            "Сервер по CCBoot: {$ramGb} ГБ DDR5, writeback — {$wbN} × NVMe без RAID, слотов M.2 на плате: {$m2}.",
            '10G: '.($tenG > 1 ? 'оба порта' : 'один порт').' сетевой карты в коммутатор'.($core ? ' ядра' : '').', карта — в слот PCIE_1.',
            "Точек сети: {$points} (ПК + 10% + касса, админ, камеры), кабель — {$spools} бухт. по 305 м.",
        ];
        if ($gameNote) $notes[] = $gameNote;
        if (isset($notes0)) $notes[] = $notes0;
        if ($target > $pcs) $notes[] = "Сервер, коммутаторы, роутер и шкаф — с запасом до {$target} ПК, точки и кабель — на {$pcs} ПК.";
        if ($big) $notes[] = 'Один сервер тянет до 200 ПК; второй — только как резерв.';
        if ($target > 200) $notes[] = 'Больше 200 ПК — отдельный проект, сборка показана для 200.';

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
