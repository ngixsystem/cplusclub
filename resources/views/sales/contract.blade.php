@php
    use App\Domain\Sales\QuotePdf as F;
    $t = $res['totals'];
    $eqLines = $res['equipment']['lines'] ?? [];
    $hasEq = count($eqLines) > 0;
    $hasWorks = count($res['lines'] ?? []) > 0;
    $tariff = $res['tariff'] ?? null;
    $v = fn ($a, $k) => trim((string) ($a[$k] ?? '')) !== '' ? e($a[$k]) : '<span class="blank">&nbsp;</span>';
    $months = ['января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'];
    $dateStr = '«'.$date->format('d').'» '.$months[$date->month - 1].' '.$date->format('Y').' г.';
    $once = (float) ($t['once'] ?? 0); $eq = (float) ($t['equipment'] ?? 0);
@endphp
<!DOCTYPE html>
<html lang="ru"><head><meta charset="utf-8"><title>Договор {{ $no }}</title>
@include('sales._doc_style')
</head><body>
@if($draft)<div class="draft">ЧЕРНОВИК</div>@endif
<div class="bar"><img src="data:image/png;base64,{{ $assets['logo'] }}" alt="C+CLUB"><span>{{ $q->number }} · {{ $q->pcs }} ПК</span></div>

<h1>Договор № {{ $no }}</h1>
<div class="sub">на поставку оборудования, выполнение работ@if($tariff) и абонентское обслуживание@endif компьютерного клуба</div>
<div class="place"><span>г. Ташкент</span><span>{{ $dateStr }}</span></div>

<p>{!! $v($company, 'name') !!}, именуемое в дальнейшем «Исполнитель», в лице директора {!! $v($company, 'director') !!}, действующего на основании Устава, с одной стороны, и {!! $v($client, 'legal_name') !!}, именуемое в дальнейшем «Заказчик», в лице {!! $v($client, 'director') !!}, действующего на основании {{ trim((string) ($client['basis'] ?? '')) ?: 'Устава' }}, с другой стороны, заключили настоящий договор о нижеследующем.</p>

<h2>1. Предмет договора</h2>
<ol>
@if($hasEq)<li>Исполнитель поставляет Заказчику оборудование по спецификации (Приложение № 1).</li>@endif
@if($hasWorks)<li>Исполнитель выполняет работы по оснащению и настройке компьютерного клуба Заказчика «{{ $q->client_name }}» на {{ $q->pcs }} игровых мест по перечню (Приложение № 1).</li>@endif
@if($tariff)<li>Исполнитель оказывает абонентское обслуживание клуба по тарифу «{{ $tariff['name'] }}» (раздел 6).</li>@endif
</ol>

<h2>2. Стоимость и порядок расчётов</h2>
<table>
<thead><tr><th>Позиция</th><th class="n">Сумма, USD</th></tr></thead>
<tbody>
@if($hasEq)<tr><td>Оборудование по спецификации @if(($res['equipment']['missing'] ?? 0) > 0)<span class="muted small">(без {{ $res['equipment']['missing'] }} поз. с ценой по запросу — согласуются дополнительно)</span>@endif</td><td class="n">{{ F::usd($eq) }}</td></tr>@endif
@if($hasWorks)<tr><td>Работы по перечню @if(($res['discount'] ?? 0) > 0)<span class="muted small">(с учётом скидки)</span>@endif</td><td class="n">{{ F::usd($once) }}</td></tr>@endif
<tr class="tot"><td>Итого по договору (разово)</td><td class="n">{{ F::usd($eq + $once) }}</td></tr>
@if($tariff)<tr><td>Абонентская плата, в месяц</td><td class="n">{{ F::usd((float) $t['monthly']) }}</td></tr>@endif
</tbody></table>
<ol>
<li>Цены зафиксированы в долларах США. Оплата производится в национальной валюте — сумах — по курсу Центрального банка Республики Узбекистан на день оплаты.@if((float) ($company['vat_pct'] ?? 0) > 0) Цены включают НДС {{ F::qty((float) $company['vat_pct']) }}%.@else Без НДС.@endif</li>
<li>Порядок оплаты:
  <table><thead><tr><th>Платёж</th><th>Срок</th><th class="n">Сумма, USD</th></tr></thead><tbody>
  @foreach($schedule as $s)
    <tr><td><b>{{ $s['title'] }}</b>@if($s['parts'])<br><span class="muted small">@foreach($s['parts'] as $k => $p){{ $k }}: {{ F::usd($p) }}@if(! $loop->last) · @endif @endforeach</span>@endif</td><td>{{ $s['when'] }}</td><td class="n">{{ F::usd($s['sum']) }}@if(! empty($s['monthly'])) / мес@endif</td></tr>
  @endforeach
  </tbody></table>
</li>
<li>Исполнитель приступает к поставке и работам после поступления аванса.</li>
</ol>

<h2>3. Сроки, сдача и приёмка</h2>
<ol>
<li>Сроки поставки и выполнения работ согласуются сторонами в графике после поступления аванса и зависят от наличия оборудования у поставщиков.</li>
<li>По завершении работ стороны подписывают акт выполненных работ. Заказчик подписывает акт или направляет мотивированный отказ в течение 3 рабочих дней; при отсутствии ответа работы считаются принятыми.</li>
<li>Право собственности на оборудование переходит к Заказчику после полной оплаты оборудования.</li>
</ol>

<h2>4. Обязанности сторон</h2>
<ol>
<li>Исполнитель: поставить оборудование надлежащего качества; выполнить работы качественно и в согласованные сроки; передать Заказчику доступы к настроенным системам.</li>
<li>Заказчик: обеспечить доступ в помещение, электропитание и подключение к интернету; своевременно оплачивать работы и обслуживание; не допускать третьих лиц к настройкам без согласования с Исполнителем в период гарантии.</li>
</ol>

<h2>5. Гарантии</h2>
<ol>
<li>На оборудование действует гарантия производителя; гарантийное обслуживание организует Исполнитель.</li>
<li>Гарантия на выполненные работы — {{ $pay['warranty_days'] }} дней с даты подписания акта.</li>
</ol>

@if($tariff)
<h2>6. Абонентское обслуживание</h2>
<ol>
<li>Тариф «{{ $tariff['name'] }}», {{ $res['pcs'] }} ПК, {{ F::usd((float) $t['monthly']) }} в месяц. В обслуживание входит:
  <ul class="small">@foreach($tariff['features'] ?? [] as $f)<li>{{ $f }}</li>@endforeach</ul></li>
<li>Обслуживание начинается с месяца запуска клуба. Плата вносится ежемесячно до {{ $pay['monthly_day'] }} числа.</li>
<li>Каждая сторона может прекратить обслуживание, письменно предупредив другую сторону за 30 дней.</li>
</ol>
@endif

<h2>{{ $tariff ? 7 : 6 }}. Ответственность и споры</h2>
<ol>
<li>Стороны несут ответственность в соответствии с законодательством Республики Узбекистан.</li>
<li>Споры решаются переговорами, а при недостижении согласия — в суде по месту нахождения Исполнителя.</li>
<li>Договор вступает в силу с даты подписания и действует до полного исполнения обязательств; в части обслуживания — до его прекращения по п. {{ $tariff ? '6.3' : '—' }}.</li>
</ol>

<h2>{{ $tariff ? 8 : 7 }}. Реквизиты и подписи сторон</h2>
<div class="parties">
  <div><b class="t">Исполнитель</b>
    {!! $v($company, 'name') !!}<br>Адрес: {!! $v($company, 'address') !!}<br>ИНН: {!! $v($company, 'inn') !!}<br>
    Р/с: {!! $v($company, 'account') !!}<br>Банк: {!! $v($company, 'bank') !!}, МФО {!! $v($company, 'mfo') !!}@if(! empty($company['phone']))<br>Тел.: {{ $company['phone'] }}@endif
    <div class="sign">Директор {!! $v($company, 'director') !!} &nbsp; ____________ М.П.</div></div>
  <div><b class="t">Заказчик</b>
    {!! $v($client, 'legal_name') !!}<br>Адрес: {!! $v($client, 'address') !!}<br>ИНН: {!! $v($client, 'inn') !!}<br>
    Р/с: {!! $v($client, 'account') !!}<br>Банк: {!! $v($client, 'bank') !!}, МФО {!! $v($client, 'mfo') !!}@if($q->phone)<br>Тел.: {{ $q->phone }}@endif
    <div class="sign">{!! $v($client, 'director') !!} &nbsp; ____________ М.П.</div></div>
</div>
@if($draft)<div class="warn">Черновик: не хватает — {{ implode('; ', $missing) }}.</div>@endif

<div class="page">
<div class="bar"><img src="data:image/png;base64,{{ $assets['logo'] }}" alt="C+CLUB"><span>Приложение № 1 к договору № {{ $no }}</span></div>
<h1>Спецификация</h1>
<div class="sub">к договору № {{ $no }} от {{ $dateStr }}</div>
@if($hasEq)
<h2>Оборудование</h2>
<table><thead><tr><th>№</th><th>Наименование</th><th class="n">Кол-во</th><th class="n">Цена, USD</th><th class="n">Сумма, USD</th></tr></thead><tbody>
@foreach($eqLines as $i => $l)
<tr><td>{{ $i + 1 }}</td><td>{{ ($l['brand'] ?? '—') !== '—' ? $l['brand'].' ' : '' }}{{ $l['model'] }}@if(! empty($l['specs']))<br><span class="muted small">{{ $l['specs'] }}</span>@endif</td>
<td class="n">{{ F::qty($l['qty']) }} шт</td><td class="n">{{ $l['unit_price'] !== null ? F::usd($l['unit_price']) : 'по запросу' }}</td><td class="n">{{ $l['sum_usd'] !== null ? F::usd($l['sum_usd']) : '—' }}</td></tr>
@endforeach
<tr class="tot"><td></td><td>Итого оборудование</td><td></td><td></td><td class="n">{{ F::usd($eq) }}</td></tr>
</tbody></table>
@endif
@if($hasWorks)
<h2>Работы</h2>
<table><thead><tr><th>№</th><th>Наименование</th><th class="n">Кол-во</th><th class="n">Сумма</th></tr></thead><tbody>
@foreach($res['lines'] as $i => $l)
<tr><td>{{ $i + 1 }}</td><td>{{ $l['name'] }}@if(! empty($l['free']))<br><span class="muted small">бесплатно: {{ $l['free'] }}</span>@endif</td><td class="n">{{ F::qty($l['qty']) }} {{ $l['unit'] }}</td>
<td class="n">{{ ! empty($l['free']) ? '0' : F::usd((float) ($l['sum_usd'] ?? 0)) }}</td></tr>
@endforeach
@if(($t['saved'] ?? 0) > 0)<tr><td></td><td class="muted">Скидки</td><td></td><td class="n muted">−{{ F::usd((float) $t['saved']) }}</td></tr>@endif
<tr class="tot"><td></td><td>Итого работы</td><td></td><td class="n">{{ F::usd($once) }}</td></tr>
</tbody></table>
@endif
<div class="parties"><div><div class="sign">Исполнитель ____________</div></div><div><div class="sign">Заказчик ____________</div></div></div>
</div>
</body></html>
