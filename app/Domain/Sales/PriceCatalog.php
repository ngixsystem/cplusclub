<?php

namespace App\Domain\Sales;

/**
 * The C+CLUB price list (Oct 2026, @Shakhzod) as starting data, plus the services added in Dec 2026.
 * Prices are for work only. USD items are converted at the CBU rate; «repair» items are priced in UZS.
 * Owners edit everything later on the «Прайс» page; this is only what the migration seeds.
 */
final class PriceCatalog
{
    public const CATEGORIES = [
        'packages' => 'Готовые пакеты',
        'network' => 'Сеть: монтаж и настройка',
        'server' => 'Сервер и ПО клуба',
        'hardware' => 'Сборка и апгрейд ПК',
        'cplus' => 'C+Club',
        'security' => 'Видеонаблюдение и питание',
        'updates' => 'Обновления',
        'repair' => 'Ремонт и чистка ПК',
        'visit' => 'Выезды, аудит и часы',
    ];

    public static function tariffs(): array
    {
        return [
            ['code' => 'service', 'name' => 'Обслуживание', 'base_usd' => 100, 'per_pc_usd' => 4, 'sort' => 1, 'features' => [
                'Мониторинг и поддержка систем клуба', 'Игры, лаунчеры, FACEIT, драйверы NVIDIA', 'CCBoot, iCafeCloud, iCafeMenu, образы Windows',
                'Удалённые работы — до 6 ч/мес', 'Плановый выезд — 1 в месяц', 'Инцидент на ПК — решение до 2 ч', 'Плановые крупные работы — до 24 ч',
                'Аудит всех ПК и глубокая чистка — раз в 12 мес', 'Отчёт о выполненных работах', 'Скидка 15% на разовые услуги']],
            ['code' => 'priority', 'name' => 'Приоритет', 'base_usd' => 150, 'per_pc_usd' => 6, 'sort' => 2, 'features' => [
                'Мониторинг и поддержка систем клуба', 'Игры, лаунчеры, FACEIT, драйверы NVIDIA', 'CCBoot, iCafeCloud, iCafeMenu, образы Windows',
                'Удалённые работы — до 12 ч/мес', 'Плановые выезды — 2 в месяц', 'Инцидент на ПК — до 2 ч, вне очереди', 'Плановые крупные работы — до 24 ч',
                'Аудит всех ПК и глубокая чистка — раз в 6 мес', 'Отчёт о выполненных работах', 'Ежемесячная аналитика', 'Скидка 15% на разовые услуги']],
        ];
    }

    /**
     * Packages priced for a 50-seat club that follow the club's real size: the price scales per seat
     * and the name and contents name the club's PC count.
     */
    public const CLUB_SIZED = [
        'pkg_net50' => ['base' => 50, 'name' => 'Сеть клуба на {n} мест', 'note' => '{n} точек, шкаф, патч-панели и управляемые коммутаторы под {n} мест, MikroTik, проект'],
        'pkg_soft50' => ['base' => 50, 'name' => 'Запуск ПО клуба на {n} ПК', 'note' => 'CCBoot/iCafeCloud, система управления, топ-20 игр, FACEIT на {n} ПК'],
    ];

    /** Unit price, name and note of a club-sized package for $pcs PCs (as-is when no PCs are given). */
    public static function sized(string $code, float $price, string $name, ?string $note, int $pcs): array
    {
        $c = self::CLUB_SIZED[$code] ?? null;
        if (! $c || $pcs <= 0) return [$price, $name, $note];
        return [round($price * $pcs / $c['base']), str_replace('{n}', (string) $pcs, $c['name']), str_replace('{n}', (string) $pcs, $c['note'])];
    }

    /** code, category, name, unit, usd|null, uzs|null, from, volume rules, discountable, free with tariff, per-PC hint, note */
    /** Services kept for old quotes but hidden from the calculator: covered by other lines. */
    public const HIDDEN = ['net_switch', 'net_router', 'srv_game', 'hw_select'];

    public static function items(): array
    {
        $vol = [['min' => 20, 'pct' => 15], ['min' => 50, 'pct' => 20]];   // hardware: volume discount
        $rows = [
            // Готовые пакеты
            ['pkg_seat', 'packages', 'Новое игровое место под ключ', 'место', 35, null, false, null, true, false, false, 'Точка сети, сборка ПК, кабель-менеджмент, подключение к образу и FACEIT'],
            ['pkg_net50', 'packages', 'Сеть клуба на 50 мест', 'клуб', 595, null, false, null, true, false, false, '50 точек, шкаф, 2 патч-панели, 3 управляемых коммутатора, MikroTik, проект'],
            ['pkg_soft50', 'packages', 'Запуск ПО клуба на 50 ПК', 'клуб', 700, null, false, null, true, false, false, 'CCBoot/iCafeCloud, система управления, топ-20 игр, FACEIT на 50 ПК'],
            // Сеть: монтаж и настройка
            ['net_project', 'network', 'Проект сети клуба: схема и смета', 'клуб', 50, null, false, null, true, false, false, 'Бесплатно при заказе монтажа от 20 точек'],
            ['net_point', 'network', 'Монтаж точки сети', 'точка', 7, null, false, null, true, false, true, 'Прокладка кабеля до 15 м, обжим, маркировка, прозвонка'],
            ['net_cable_extra', 'network', 'Кабель сверх 15 м на одну точку', '10 м', 2, null, false, null, true, false, false, null],
            ['net_duct', 'network', 'Монтаж кабель-канала или гофры', 'м', 1, null, false, null, true, false, false, null],
            ['net_rj45', 'network', 'Обжим или переобжим коннектора RJ45', 'шт', 2, null, false, null, true, false, false, null],
            ['net_test', 'network', 'Прозвонка и тест существующей линии', 'линия', 1, null, false, null, true, false, false, null],
            ['net_rack', 'network', 'Монтаж серверного или коммутационного шкафа', 'шт', 50, null, false, null, true, false, false, null],
            ['net_patch', 'network', 'Монтаж и разводка патч-панели на 24 порта', 'шт', 30, null, false, null, true, false, false, null],
            ['net_switch_managed', 'network', 'Установка и настройка управляемого коммутатора', 'шт', 25, null, false, null, true, false, false, null],
            ['net_switch', 'network', 'Установка неуправляемого коммутатора', 'шт', 10, null, false, null, true, false, false, null],
            ['net_mikrotik', 'network', 'Настройка MikroTik: 2 провайдера, балансировка, QoS для игр', 'шт', 60, null, true, null, true, false, false, null],
            ['net_router', 'network', 'Настройка роутера: интернет, DHCP, проброс портов', 'шт', 25, null, false, null, true, false, false, null],
            ['net_wifi', 'network', 'Настройка точки доступа Wi-Fi, гостевая сеть', 'шт', 15, null, false, null, true, false, false, null],
            ['cp_console', 'network', 'Консольная зона: PS5 и сеть', 'место', 10, null, false, null, true, false, false, null],
            ['net_diag', 'network', 'Диагностика сети при высоком пинге, сопровождение обращения к провайдеру', 'клуб', 20, null, false, null, true, false, false, null],
            // Сервер и ПО клуба
            ['srv_diskless', 'server', 'Бездисковая система CCBoot или iCafeCloud под ключ', 'клуб до 50 ПК', 400, null, true, null, true, false, false, 'Сервер, образ, загрузка клиентов'],
            ['srv_diskless_pc', 'server', 'Подключение каждого ПК сверх 50', 'ПК', 3, null, false, null, true, false, true, null],
            ['srv_image', 'server', 'Новый образ Windows: драйверы, оптимизация, античиты', 'образ', 50, null, false, null, true, false, false, null],
            ['srv_mgmt', 'server', 'Установка системы управления: SmartShell, Senet, LANGAME, iCafeMenu', 'клуб', 100, null, false, null, true, false, false, null],
            ['srv_top20', 'server', 'Стартовый пакет топ-20 игр', 'пакет', 50, null, false, null, true, false, false, 'CS2, Dota 2, Valorant, PUBG и др.'],
            ['srv_game', 'server', 'Установка одной игры на сервер', 'игра', 3, null, false, null, true, false, false, null],
            ['srv_faceit', 'server', 'Настройка FACEIT, Vanguard, TPM 2.0, Secure Boot', 'ПК', 3, null, false, null, true, false, true, null],
            ['srv_inputlag', 'server', 'Устранение input lag и микрофризов с тестами до/после', 'ПК', 8, null, false, null, true, false, true, null],
            ['srv_backup', 'server', 'Настройка резервного копирования сервера', 'сервер', 40, null, false, null, true, false, false, null],
            ['srv_restore', 'server', 'Восстановление сервера после сбоя', 'сервер', 80, null, true, null, true, false, false, null],
            // Сборка и апгрейд ПК
            ['hw_select', 'hardware', 'Подбор совместимых комплектующих под бюджет', 'клуб', 20, null, false, null, true, false, false, 'Бесплатно, если комплектующие ставим мы'],
            ['hw_new_pc', 'hardware', 'Сборка нового ПК с кабель-менеджментом', 'ПК', 20, null, false, $vol, true, false, true, null],
            ['net_cable_mgmt', 'hardware', 'Кабель-менеджмент игрового места', 'место', 5, null, false, null, true, true, true, 'Укладка, стяжки, органайзер. Для клиентов на тарифе — бесплатно'],
            ['hw_ram_ssd', 'hardware', 'Замена ОЗУ или SSD', 'ПК', 3, null, false, $vol, true, false, true, null],
            ['hw_gpu', 'hardware', 'Замена видеокарты', 'ПК', 5, null, false, $vol, true, false, true, null],
            ['hw_cpu', 'hardware', 'Замена процессора с термопастой', 'ПК', 8, null, false, $vol, true, false, true, null],
            ['hw_cooler', 'hardware', 'Замена кулера или СЖО', 'ПК', 8, null, false, $vol, true, false, true, null],
            ['hw_psu', 'hardware', 'Замена блока питания', 'ПК', 8, null, false, $vol, true, false, true, null],
            ['hw_mobo', 'hardware', 'Замена материнской платы (полная пересборка)', 'ПК', 15, null, false, $vol, true, false, true, null],
            ['hw_case', 'hardware', 'Перенос ПК в новый корпус', 'ПК', 12, null, false, $vol, true, false, true, null],
            ['hw_bios', 'hardware', 'Обновление BIOS', 'ПК', 3, null, false, $vol, true, false, true, null],
            ['cp_relocation', 'hardware', 'Переезд клуба: демонтаж и монтаж игрового места', 'место', 8, null, false, null, true, false, true, null],
            // C+Club
            ['cp_onboarding', 'cplus', 'Внедрение C+Club', 'клуб', 100, null, false, null, true, true, false, 'Паспорт оборудования, iCafeCloud, Telegram-группа клуба, обучение админов. На тарифе — бесплатно'],
            ['cp_steam_auto', 'cplus', 'Автообновление игр на сервере', 'сервер', 30, null, false, null, true, false, false, 'Скрипт C+Club, SteamCMD, лаунчеры Riot, Lesta, Wargaming'],
            ['cp_snmp', 'cplus', 'Мониторинг коммутаторов (SNMP)', 'клуб', 40, null, false, null, true, false, false, 'Сборщик, карта портов, ПК → порт коммутатора'],
            ['cp_training', 'cplus', 'Обучение администраторов клуба', 'час', 10, null, false, null, true, false, false, null],
            // Видеонаблюдение и питание
            ['cp_camera', 'security', 'Монтаж IP-камеры', 'шт', 10, null, false, null, true, false, false, null],
            ['cp_nvr', 'security', 'Настройка видеорегистратора', 'шт', 30, null, false, null, true, false, false, null],
            ['cp_ups', 'security', 'Установка ИБП для сервера и сети', 'шт', 15, null, false, null, true, false, false, null],
            // Обновления
            ['upd_games', 'updates', 'Обновление игр и лаунчеров на сервере', 'сеанс до 2 ч', 20, null, false, null, true, true, false, null],
            ['upd_faceit', 'updates', 'Обновление FACEIT и античитов через Super Client', 'клуб', 10, null, false, null, true, true, false, null],
            ['upd_nvidia', 'updates', 'Обновление драйверов NVIDIA в образе с проверкой', 'образ', 20, null, false, null, true, true, false, null],
            ['upd_windows', 'updates', 'Накопительные обновления Windows-образа', 'образ', 30, null, false, null, true, true, false, null],
            ['upd_system', 'updates', 'Обновление CCBoot, iCafeCloud или системы управления', 'система', 20, null, false, null, true, true, false, null],
            ['upd_firmware', 'updates', 'Прошивка BIOS/UEFI сервера, коммутатора, серверного NVMe', 'устройство', 10, null, false, null, true, true, false, null],
            ['upd_cache', 'updates', 'Очистка кеша и временных файлов сервера', 'сервер', 10, null, false, null, true, true, false, null],
            // Ремонт и чистка ПК
            ['rep_diag', 'repair', 'Диагностика ПК', 'ПК', null, 70000, false, [['min' => 10, 'uzs' => 50000]], true, false, true, null],
            ['rep_cleaning', 'repair', 'Чистка от пыли и замена термопасты', 'ПК', null, 180000, false, [['min' => 10, 'uzs' => 140000]], true, false, true, null],
            ['rep_gpu', 'repair', 'Обслуживание видеокарты: чистка, паста, термопрокладки', 'шт', null, 600000, false, [['min' => 10, 'uzs' => 400000]], true, false, false, null],
            ['rep_windows', 'repair', 'Установка Windows с драйверами на локальный диск', 'ПК', null, 180000, false, [['min' => 10, 'uzs' => 120000]], true, false, true, null],
            ['rep_periph', 'repair', 'Чистка и диагностика периферии: мышь, клавиатура, наушники', 'комплект', null, 40000, false, [['min' => 10, 'uzs' => 35000]], true, false, true, null],
            ['rep_periph_fix', 'repair', 'Мелкий ремонт периферии: кабель, разъём, свитч', 'шт', null, 100000, true, [['min' => 10, 'uzs' => 80000]], true, false, false, null],
            ['rep_electronics', 'repair', 'Ремонт у электронщика: плата, видеокарта, БП', 'шт', null, 100000, true, null, false, false, false, 'Цена мастера + 100 000 сум за доставку и контроль'],
            // Выезды, аудит и часы
            ['visit_std', 'visit', 'Выезд специалиста по Ташкенту', 'выезд', 50, null, false, null, true, false, false, 'Без тарифа или сверх плановых. Засчитывается, если за визит заказано работ от $100'],
            ['visit_urgent', 'visit', 'Срочный выезд в течение 2 ч, ночью или в выходные', 'выезд', 80, null, false, null, true, false, false, null],
            ['visit_region', 'visit', 'Выезд в Ташкентскую область', 'выезд', 80, null, false, null, true, false, false, '+ такси по тарифу агрегатора, не ниже «Комфорт+»'],
            ['audit_club', 'visit', 'Технический аудит клуба до 30 ПК', 'клуб', 80, null, false, null, true, false, false, 'Сеть, сервер, ПК, отчёт'],
            ['audit_pc', 'visit', 'Аудит каждого ПК сверх 30', 'ПК', 2, null, false, null, true, false, true, null],
            ['hours_remote', 'visit', 'Работы сверх тарифа — удалённо', 'час', 10, null, false, null, true, false, false, null],
            ['hours_onsite', 'visit', 'Работы сверх тарифа — на месте', 'час', 15, null, false, null, true, false, false, null],
        ];
        $sort = 0;
        return array_map(function ($r) use (&$sort) {
            [$code, $cat, $name, $unit, $usd, $uzs, $from, $volume, $disc, $freeTariff, $perPc, $note] = $r;
            return ['code' => $code, 'category' => $cat, 'name' => $name, 'unit' => $unit, 'price_usd' => $usd, 'price_uzs' => $uzs,
                'from_price' => $from, 'volume' => $volume, 'discountable' => $disc, 'free_with_tariff' => $freeTariff,
                'per_pc' => $perPc, 'note' => $note, 'sort' => $sort += 10];
        }, $rows);
    }

    public static function settings(): array
    {
        return ['max_discount' => 30, 'subscriber_pct' => 15, 'validity_days' => 7, 'visit_credit_usd' => 100, 'net_project_free_points' => 20,
            'terms' => [
                'Цены — только за работу. Комплектующие, кабель, расходники и лицензии ПО оплачиваются отдельно.',
                'Оплата в сумах по курсу ЦБ Республики Узбекистан на день оплаты.',
                'Клиентам на абонентском обслуживании — скидка 15% на разовые услуги.',
                'Объём и стоимость работ фиксируем в договоре или акте до начала работ.',
                'Гарантия на выполненные работы — 30 дней.',
            ],
            // Seller's commission on an accepted quote: % of works, % of equipment, % of the first month of service.
            'commission' => ['works' => 10, 'equipment' => 3, 'monthly' => 50],
            // Our requisites for contracts and invoices — filled in by the owner on the price page.
            'company' => ['name' => '', 'inn' => '', 'address' => '', 'bank' => '', 'mfo' => '', 'account' => '', 'director' => '', 'phone' => '', 'vat_pct' => 0],
            // Payment schedule: equipment and part of the works in advance, the rest after the rollout.
            'payment' => ['equipment_advance' => 100, 'works_advance' => 50, 'rest_days' => 3, 'monthly_day' => 5, 'warranty_days' => 30],
        ];
    }
}
