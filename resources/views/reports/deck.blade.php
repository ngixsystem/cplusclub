@php
use App\Domain\Reports\DeckView as V;
$d = $deck; $s = $d['service']; $t = $s['tickets']; $sp = $d['service_prev']['tickets'];
$f = $d['finance']; $o = $d['occupancy']; $cur = V::currency($d['currency']);
$wd = [1 => 'понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота', 'воскресенье'];
$pg = new class { public int $n = 1; };
$foot = fn () => '<footer class="foot"><span>'.V::e($d['club']['name']).' · '.V::e($d['label']).'</span><span class="pg">'.(++$pg->n).'</span></footer>';
@endphp
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<title>{{ $d['club']['name'] }} — отчёт за {{ mb_strtolower($d['label']) }}</title>
<style>
@font-face{font-family:Geist;font-weight:100 900;src:url(data:font/woff2;base64,{{ $assets['font_latin'] }}) format('woff2');unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}
@font-face{font-family:Geist;font-weight:100 900;src:url(data:font/woff2;base64,{{ $assets['font_cyr'] }}) format('woff2');unicode-range:U+0301,U+0400-045F,U+0490-0491,U+04B0-04B1,U+2116}
@page{size:1280px 720px;margin:0}
*{box-sizing:border-box;margin:0;padding:0}
html,body{background:#0B0B0D}
body{font-family:Geist,system-ui,sans-serif;color:#FAFAFA;-webkit-print-color-adjust:exact;print-color-adjust:exact;font-feature-settings:"tnum" 1}
.slide{width:1280px;height:720px;position:relative;overflow:hidden;padding:56px 72px 64px;break-after:page;page-break-after:always;background:#0B0B0D}
.slide:last-child{break-after:auto;page-break-after:auto}
.kicker{display:flex;align-items:center;gap:10px;font-size:13px;letter-spacing:.14em;text-transform:uppercase;color:#A1A1AA;font-weight:500}
.kicker i{width:10px;height:10px;border-radius:3px;background:#C2F603;display:inline-block}
h1{font-size:44px;line-height:1.08;font-weight:650;letter-spacing:-.02em;margin-top:14px}
h1 em{font-style:normal;color:#C2F603}
.sub{color:#A1A1AA;font-size:17px;margin-top:10px;max-width:880px;line-height:1.45}
.foot{position:absolute;left:72px;right:72px;bottom:28px;display:flex;justify-content:space-between;font-size:12px;color:#71717A;letter-spacing:.02em}
.foot .pg{font-variant-numeric:tabular-nums}
.card{background:#17171A;border:1px solid #232327;border-radius:18px;padding:22px 24px}
.grid{display:grid;gap:16px}
.k{font-size:13px;color:#A1A1AA;font-weight:500}
.v{font-size:34px;font-weight:650;letter-spacing:-.02em;margin-top:8px;line-height:1.05}
.v small{font-size:16px;color:#A1A1AA;font-weight:500;margin-left:4px;letter-spacing:0}
.n{font-size:13px;color:#8A8A93;margin-top:8px;line-height:1.4}
.delta{font-size:13px;font-weight:600;padding:3px 8px;border-radius:999px;margin-left:8px;vertical-align:middle;letter-spacing:0}
.delta.up{background:rgba(74,222,128,.14);color:#4ADE80}.delta.down{background:rgba(251,113,133,.14);color:#FB7185}.delta.flat{background:#232327;color:#A1A1AA}
svg .ax{fill:#8A8A93;font-size:12px;font-family:Geist,sans-serif}
svg .lbl{fill:#FAFAFA;font-size:13px;font-weight:600;font-family:Geist,sans-serif}
svg .hl{fill:#E4E4E7;font-size:14px;font-family:Geist,sans-serif}
svg .hv{fill:#FAFAFA;font-size:14px;font-weight:600;font-family:Geist,sans-serif}
table{width:100%;border-collapse:collapse;font-size:15px}
th{text-align:left;color:#8A8A93;font-weight:500;font-size:12px;letter-spacing:.06em;text-transform:uppercase;padding:0 0 10px}
td{padding:11px 0;border-top:1px solid #232327}
td.r,th.r{text-align:right}
.tbar{height:6px;border-radius:3px;background:#C2F603;margin-top:7px}
.legend{display:flex;gap:22px;margin-top:14px;font-size:14px;color:#D4D4D8;flex-wrap:wrap}
.legend span{display:flex;align-items:center;gap:8px}
.legend i{width:12px;height:12px;border-radius:3px;display:inline-block}
.pill{display:inline-flex;align-items:center;gap:8px;font-size:14px;font-weight:600;padding:7px 12px;border-radius:999px}
.pill.ok{background:rgba(74,222,128,.12);color:#4ADE80}.pill.warn{background:rgba(251,191,36,.12);color:#FBBF24}
.ins{display:grid;gap:12px;margin-top:6px}
.ins li{list-style:none;display:flex;gap:14px;align-items:flex-start;font-size:18px;line-height:1.4;background:#17171A;border:1px solid #232327;border-radius:14px;padding:16px 20px}
.ins.mini{grid-template-columns:repeat(3,1fr);margin-top:16px}.ins.mini li{font-size:14px;padding:12px 14px;gap:10px}.ins.mini b{width:22px;height:22px;font-size:12px}
.ins b{flex:none;width:26px;height:26px;border-radius:8px;display:grid;place-items:center;font-size:14px;margin-top:1px}
.ins .good b{background:rgba(74,222,128,.15);color:#4ADE80}.ins .warn b{background:rgba(251,191,36,.15);color:#FBBF24}.ins .info b{background:rgba(194,246,3,.14);color:#C2F603}
/* cover */
.cover{padding:0;background:#09090B}
.cover .arc{position:absolute;right:-180px;top:-120px;width:760px;height:760px;border-radius:50%;border:64px solid #C2F603;border-left-color:transparent;border-top-color:transparent;transform:rotate(20deg);opacity:.95}
.cover .plus{position:absolute;right:300px;top:250px;width:120px;height:120px}
.cover .plus:before,.cover .plus:after{content:"";position:absolute;background:#C2F603;border-radius:10px}
.cover .plus:before{left:42px;top:0;width:36px;height:120px}.cover .plus:after{left:0;top:42px;width:120px;height:36px}
.cover .in{position:absolute;left:72px;top:64px;bottom:64px;width:640px;display:flex;flex-direction:column}
.cover img{width:220px;height:auto}
.cover .t{margin-top:auto}
.cover .t p{font-size:16px;letter-spacing:.14em;text-transform:uppercase;color:#A1A1AA}
.cover .t h1{font-size:72px;margin-top:16px;line-height:1}
.cover .t h2{font-size:30px;font-weight:500;color:#D4D4D8;margin-top:18px}
.cover .meta{margin-top:40px;display:flex;gap:28px;font-size:14px;color:#8A8A93}
.end{display:flex;flex-direction:column;justify-content:center;align-items:flex-start}
</style>
</head>
<body>

{{-- 1. Cover --}}
<section class="slide cover">
  <div class="arc"></div><div class="plus"></div>
  <div class="in">
    <img src="data:image/png;base64,{{ $assets['logo'] }}" alt="C+club">
    <div class="t">
      <p>Ежемесячный отчёт</p>
      <h1>{{ $d['label'] }}</h1>
      <h2>{{ $d['club']['name'] }}</h2>
      <div class="meta"><span>Период: {{ $d['period'] }}</span><span>Сформирован {{ $d['generated_at'] }}</span></div>
    </div>
  </div>
</section>

{{-- 2. Highlights --}}
<section class="slide">
  <div class="kicker"><i></i>Главное за месяц</div>
  <h1>Итоги: <em>{{ mb_strtolower($d['label']) }}</em></h1>
  <div class="grid" style="grid-template-columns:repeat(4,1fr);margin-top:30px">
    @if($f)
    <div class="card" style="grid-column:span 2">
      <div class="k">Выручка</div>
      <div class="v">{{ V::num($f['total']) }}<small>{{ $cur }}</small>{!! V::delta($f['delta']) !!}</div>
      <div class="n">{{ $f['shifts'] }} смен · в среднем {{ V::short($f['avg_day']) }} {{ $cur }} в день · в прошлом месяце {{ V::short($f['prev']) }}</div>
    </div>
    @endif
    @if($o)
    <div class="card">
      <div class="k">Средняя загрузка зала</div>
      <div class="v">{{ $o['avg'] }}%{!! V::delta($o['prev'] !== null ? $o['avg'] - $o['prev'] : null, true, ' п.п.') !!}</div>
      <div class="n">{{ $o['prev'] !== null ? 'в прошлом месяце '.$o['prev'].'%' : $o['seats'].' мест в зале' }}</div>
    </div>
    @endif
    <div class="card">
      <div class="k">Заявок закрыто</div>
      <div class="v">{{ $t['closed'] }}<small>из {{ $t['created'] }}</small></div>
      <div class="n">{{ $t['open_at_end'] ? 'в работе на конец месяца: '.$t['open_at_end'] : 'на конец месяца открытых нет' }}</div>
    </div>
    <div class="card">
      <div class="k">Решено за 2 часа</div>
      <div class="v">{{ $t['within_2h'] ?? '—' }}{{ $t['within_2h'] !== null ? '%' : '' }}{!! V::delta(($t['within_2h'] !== null && $sp['within_2h'] !== null) ? $t['within_2h'] - $sp['within_2h'] : null, true, ' п.п.') !!}</div>
      <div class="n">обычное время решения — {{ \App\Domain\Reports\MonthlyReport::minutes($t['median_resolve']) }}</div>
    </div>
    <div class="card">
      <div class="k">Оценка клуба</div>
      <div class="v">{{ V::dec($s['rating']['avg']) }}<small>{{ $s['rating']['avg'] !== null ? 'из 5' : '' }}</small></div>
      <div class="n">{{ $s['rating']['count'] ? 'оценок: '.$s['rating']['count'] : 'оценок в этом месяце не было' }}</div>
    </div>
    <div class="card">
      <div class="k">Обслуживание</div>
      <div class="v">{{ $s['service']['visits'] }}<small>выездов</small></div>
      <div class="n">осмотров ПК {{ $s['service']['inspections'] }} · чисток {{ $s['service']['cleanings'] }}</div>
    </div>
    @if($f)
    <div class="card">
      <div class="k">Касса</div>
      <div class="v" style="font-size:24px;margin-top:14px">@if($f['anomalies'])<span class="pill warn">⚠ {{ $f['anomalies'] }} с отклонениями</span>@else<span class="pill ok">✓ все смены сошлись</span>@endif</div>
      <div class="n">возвраты за месяц: {{ V::short($f['refund']) }} {{ $cur }}</div>
    </div>
    @endif
  </div>
  @if($d['insights'])
  <ul class="ins mini">
    @foreach(array_slice($d['insights'], 0, 3) as $i)
      <li class="{{ $i['tone'] }}"><b>{{ $i['tone'] === 'good' ? '✓' : ($i['tone'] === 'warn' ? '!' : '→') }}</b><span>{{ $i['text'] }}</span></li>
    @endforeach
  </ul>
  @endif
  {!! $foot() !!}
</section>

@if($f)
{{-- 3. Revenue by day --}}
<section class="slide">
  <div class="kicker"><i></i>Деньги</div>
  <h1>Выручка по дням</h1>
  <p class="sub">@if($f['best_day'])Лучший день — {{ $f['best_day']['date'] }}: {{ V::num($f['best_day']['total']) }} {{ $cur }}. @endif Ночная смена относится ко дню, в который она началась. Отметки под осью — выходные.</p>
  <div class="card" style="margin-top:22px;padding:20px 20px 14px">{!! V::dayBars($f['days']) !!}</div>
  <div class="grid" style="grid-template-columns:repeat(4,1fr);margin-top:16px">
    <div><div class="k">Всего</div><div class="v" style="font-size:24px">{{ V::num($f['total']) }} <small>{{ $cur }}</small></div></div>
    <div><div class="k">В среднем за день</div><div class="v" style="font-size:24px">{{ V::num($f['avg_day']) }}</div></div>
    <div><div class="k">Средняя смена</div><div class="v" style="font-size:24px">{{ V::num($f['avg_shift']) }}</div></div>
    <div><div class="k">К прошлому месяцу</div><div class="v" style="font-size:24px">{{ $f['delta'] !== null ? ($f['delta'] > 0 ? '+' : '').$f['delta'].'%' : '—' }}</div></div>
  </div>
  {!! $foot() !!}
</section>

{{-- 4. Shifts and payments --}}
<section class="slide">
  <div class="kicker"><i></i>Деньги</div>
  <h1>Смены, операторы и оплата</h1>
  <div class="grid" style="grid-template-columns:1.35fr 1fr;margin-top:28px;align-items:start">
    <div class="card">
      @php $opMax = max(array_column($f['operators'], 'total') ?: [1]); @endphp
      <table>
        <thead><tr><th>Оператор</th><th class="r">Смен</th><th class="r">Выручка</th><th class="r">Средняя смена</th></tr></thead>
        <tbody>
        @foreach($f['operators'] as $op)
          <tr><td style="width:42%">{{ $op['name'] }}<div class="tbar" style="width:{{ max(3, round($op['total'] * 100 / $opMax)) }}%"></div></td>
            <td class="r">{{ $op['shifts'] }}</td><td class="r">{{ V::num($op['total']) }}</td><td class="r">{{ V::num($op['avg']) }}</td></tr>
        @endforeach
        </tbody>
      </table>
    </div>
    <div class="grid">
      <div class="card">
        <div class="k">Способы оплаты</div>
        @php $parts = [['label' => 'Наличные', 'value' => $f['cash'], 'color' => V::CAT[0]], ['label' => 'Карта', 'value' => $f['card'], 'color' => V::CAT[1]], ['label' => 'QR', 'value' => $f['qr'], 'color' => V::CAT[2]]]; $psum = max(1, $f['cash'] + $f['card'] + $f['qr']); @endphp
        @if(count(array_filter($parts, fn ($p) => $p['value'] > 0)) > 1)
        <div style="margin-top:16px">{!! V::split($parts, 420) !!}</div>
        <div class="legend">@foreach($parts as $p)<span><i style="background:{{ $p['color'] }}"></i>{{ $p['label'] }} · {{ round($p['value'] * 100 / $psum) }}%</span>@endforeach</div>
        <div class="n" style="margin-top:14px">@foreach($parts as $p){{ $p['label'] }}: {{ V::num($p['value']) }} {{ $cur }}@if(!$loop->last) · @endif @endforeach</div>
        @else
        @php $only = collect($parts)->firstWhere(fn ($p) => $p['value'] > 0); @endphp
        <div class="v" style="font-size:24px;margin-top:12px">{{ $only ? $only['label'] : '—' }} · 100%</div>
        <div class="n">В iCafeCloud вся выручка за месяц отмечена как «{{ $only ? mb_strtolower($only['label']) : '—' }}». Если гости платят и картой или QR, операторам стоит отмечать способ оплаты — тогда здесь появится разбивка.</div>
        @endif
      </div>
      <div class="card">
        <div class="k">Контроль кассы</div>
        <div style="margin-top:12px">@if($f['anomalies'])<span class="pill warn">⚠ Смен с отклонениями: {{ $f['anomalies'] }}</span>@else<span class="pill ok">✓ Отклонений нет</span>@endif</div>
        <div class="n">C+club сверяет каждую закрытую смену с обычной выручкой оператора и сообщает о расхождениях в Telegram.</div>
      </div>
    </div>
  </div>
  {!! $foot() !!}
</section>
@endif

@if($o)
{{-- 5. Hall load --}}
<section class="slide">
  <div class="kicker"><i></i>Зал</div>
  <h1>Когда зал загружен</h1>
  <p class="sub">Средний процент занятых мест по дням недели и часам. Чем ярче клетка, тем больше людей.</p>
  <div class="grid" style="grid-template-columns:1fr 300px;margin-top:24px;align-items:start">
    <div class="card" style="padding:20px">
      {!! V::heatmap($o['grid']) !!}
      <div class="legend" style="margin-top:10px;color:#8A8A93;font-size:12px"><span>0%</span>@foreach([0.1,0.3,0.5,0.7,0.9] as $x)<i style="width:28px;background:{{ V::ramp($x) }}"></i>@endforeach<span>100%</span></div>
    </div>
    <div class="grid">
      <div class="card"><div class="k">В среднем</div><div class="v">{{ $o['avg'] }}%</div><div class="n">{{ $o['prev'] !== null ? 'в прошлом месяце '.$o['prev'].'%' : 'занято мест в среднем' }}</div></div>
      @if($o['peak'])<div class="card"><div class="k">Пик</div><div class="v" style="font-size:26px">{{ $o['peak']['pct'] }}%</div><div class="n">{{ $wd[$o['peak']['dow']] }}, около {{ sprintf('%02d:00', $o['peak']['hour']) }}</div></div>@endif
      @if($o['quiet'])<div class="card"><div class="k">Тише всего</div><div class="v" style="font-size:26px">{{ $o['quiet']['pct'] }}%</div><div class="n">{{ $wd[$o['quiet']['dow']] }}, около {{ sprintf('%02d:00', $o['quiet']['hour']) }}</div></div>@endif
    </div>
  </div>
  {!! $foot() !!}
</section>
@endif

@if($d['games'])
{{-- 6. Games --}}
<section class="slide">
  <div class="kicker"><i></i>Зал</div>
  <h1>Во что играют</h1>
  <p class="sub">Сколько часов за месяц гости провели в каждой игре. Полезно для закупки, рекламы и турниров.</p>
  <div class="card" style="margin-top:28px;padding:28px 32px">{!! V::hbars($d['games'], 'game', 'hours', ' ч', 1060, 50) !!}</div>
  {!! $foot() !!}
</section>
@endif

{{-- 7. Service --}}
<section class="slide">
  <div class="kicker"><i></i>Сервис</div>
  <h1>Заявки и скорость решения</h1>
  <div class="grid" style="grid-template-columns:repeat(4,1fr);margin-top:28px">
    <div class="card"><div class="k">Новых заявок</div><div class="v">{{ $t['created'] }}{!! V::delta(V::pctDelta($t['created'], $sp['created']), false) !!}</div><div class="n">из Telegram и мониторинга: {{ $t['from_telegram'] }}</div></div>
    <div class="card"><div class="k">Первая реакция</div><div class="v" style="font-size:28px">{{ \App\Domain\Reports\MonthlyReport::minutes($t['median_response']) }}</div><div class="n">обычное время до ответа инженера</div></div>
    <div class="card"><div class="k">Решение</div><div class="v" style="font-size:28px">{{ \App\Domain\Reports\MonthlyReport::minutes($t['median_resolve']) }}</div><div class="n">обычное время до закрытия</div></div>
    <div class="card"><div class="k">Решено за сутки</div><div class="v">{{ $t['within_24h'] ?? '—' }}{{ $t['within_24h'] !== null ? '%' : '' }}</div><div class="n">за 2 часа — {{ $t['within_2h'] ?? '—' }}{{ $t['within_2h'] !== null ? '%' : '' }}</div></div>
  </div>
  @if(count($t['categories']))
  <div class="card" style="margin-top:16px">
    <div class="k" style="margin-bottom:12px">С чем обращались</div>
    {!! V::hbars(array_map(fn ($c) => ['label' => $c['category'] ?? 'Без категории', 'n' => $c['n']], $t['categories']), 'label', 'n', '', 1080, 34) !!}
  </div>
  @endif
  {!! $foot() !!}
</section>

{{-- 8. Work and monitoring --}}
<section class="slide">
  <div class="kicker"><i></i>Сервис</div>
  <h1>Работы, мониторинг и сеть</h1>
  @php $m = $s['monitoring']; $net = $d['network']; $cards = 3 + (($net && $net['switches']) ? 2 : 0) + ($d['api'] ? 1 : 0); $pcsHere = $cards <= 3 && count($s['top']); @endphp
  <div class="grid" style="grid-template-columns:repeat(3,1fr);margin-top:28px">
    <div class="card"><div class="k">Выезды инженера</div><div class="v">{{ $s['service']['visits'] }}</div><div class="n">осмотров ПК {{ $s['service']['inspections'] }} · чисток {{ $s['service']['cleanings'] }} · других работ {{ $s['service']['other'] }}</div></div>
    <div class="card"><div class="k">Тревоги мониторинга</div><div class="v">{{ $m['link'] + $m['temperature'] }}</div><div class="n">сеть — {{ $m['link'] }} · перегрев — {{ $m['temperature'] }}</div></div>
    <div class="card"><div class="k">Кабель переподключили сами</div><div class="v">{{ $m['fixed_by_staff'] }}</div><div class="n">без выезда инженера; заявок по сети — {{ $m['link_tickets'] }}</div></div>
    @if($net && $net['switches'])
    <div class="card"><div class="k">Коммутаторы под наблюдением</div><div class="v">{{ $net['switches'] }}</div><div class="n">ПК определены на портах: {{ $net['mapped'] }} из {{ $net['pcs'] }}</div></div>
    <div class="card"><div class="k">Порты с плохим линком сейчас</div><div class="v">{{ $net['problem_ports'] }}</div><div class="n">{{ $net['problem_ports'] ? '100 Мбит/с у включённых ПК — нужен обжим кабеля' : 'все включённые ПК работают на 1 Гбит/с' }}</div></div>
    @endif
    @if($d['api'])
    <div class="card"><div class="k">Бонусы через гостевого бота</div><div class="v">{{ V::short($d['api']['bonus_sum']) }}<small>{{ $cur }}</small></div><div class="n">начислений {{ $d['api']['bonus_count'] }} · новых участников {{ $d['api']['members'] }}</div></div>
    @endif
  </div>
  @if($pcsHere)
  <div class="card" style="margin-top:16px">
    <div class="k" style="margin-bottom:8px">Компьютеры, требующие внимания</div>
    <table>
      <thead><tr><th>ПК</th><th>Место</th><th>Зона</th><th class="r">Заявок</th><th class="r">Тревог</th></tr></thead>
      <tbody>
      @foreach(array_slice($s['top'], 0, 4) as $pc)
        <tr><td style="font-weight:600">{{ $pc['name'] }}</td><td>{{ $pc['place'] ?? '—' }}</td><td>{{ $pc['zone'] ?? '—' }}</td><td class="r">{{ $pc['tickets'] }}</td><td class="r">{{ $pc['alerts'] }}</td></tr>
      @endforeach
      </tbody>
    </table>
  </div>
  @endif
  {!! $foot() !!}
</section>

@if(count($s['top']) && ! $pcsHere)
{{-- 9. Problem PCs --}}
<section class="slide">
  <div class="kicker"><i></i>Сервис</div>
  <h1>Компьютеры, требующие внимания</h1>
  <p class="sub">ПК, по которым за месяц было больше всего заявок и тревог мониторинга.</p>
  <div class="card" style="margin-top:26px">
    <table>
      <thead><tr><th>ПК</th><th>Место</th><th>Зона</th><th class="r">Заявок</th><th class="r">Тревог</th></tr></thead>
      <tbody>
      @foreach($s['top'] as $pc)
        <tr><td style="font-weight:600">{{ $pc['name'] }}</td><td>{{ $pc['place'] ?? '—' }}</td><td>{{ $pc['zone'] ?? '—' }}</td><td class="r">{{ $pc['tickets'] }}</td><td class="r">{{ $pc['alerts'] }}</td></tr>
      @endforeach
      </tbody>
    </table>
  </div>
  {!! $foot() !!}
</section>
@endif

{{-- 10. Conclusions --}}
<section class="slide">
  <div class="kicker"><i></i>Выводы</div>
  <h1>Что говорят цифры</h1>
  @if($d['insights'])
  <ul class="ins" style="margin-top:28px">
    @foreach($d['insights'] as $i)
      <li class="{{ $i['tone'] }}"><b>{{ $i['tone'] === 'good' ? '✓' : ($i['tone'] === 'warn' ? '!' : '→') }}</b><span>{{ $i['text'] }}</span></li>
    @endforeach
  </ul>
  @else
  <p class="sub" style="margin-top:24px">Данных за этот месяц пока мало для выводов.</p>
  @endif
  {!! $foot() !!}
</section>

{{-- 11. End --}}
<section class="slide cover end">
  <div class="arc"></div>
  <div class="in" style="justify-content:center">
    <img src="data:image/png;base64,{{ $assets['logo'] }}" alt="C+club" style="width:260px">
    <h1 style="font-size:46px;margin-top:40px">Спасибо, что вы с нами</h1>
    <p class="sub" style="font-size:18px">Вопросы по отчёту и заявки — в Telegram-группе клуба или в личном кабинете C+club.</p>
  </div>
</section>

</body>
</html>
