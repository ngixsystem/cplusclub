@php
    use App\Domain\Sales\QuotePdf as F;
    $r = $q['result']; $t = $r['totals'];
    $date = \Illuminate\Support\Carbon::parse($q['created_at'])->timezone('Asia/Tashkent');
    $until = \Illuminate\Support\Carbon::parse($q['valid_until']);
    $groups = collect($r['lines'])->groupBy('category');
    // Sums are kept in USD; a quote made in sum shows them at its CBU rate, rounded to the thousand.
    $inUzs = ($r['currency'] ?? 'usd') === 'uzs';
    $m = fn ($v) => $inUzs ? F::uzs(round((float) $v * $r['rate'] / 1000) * 1000) : $m((float) $v);
    $alt = fn ($v) => $inUzs ? $m((float) $v) : F::uzs(round((float) $v * $r['rate'] / 1000) * 1000);
    $price = fn ($l) => $l['currency'] === 'uzs' ? F::uzs($l['unit_price']) : $m($l['unit_price']);
@endphp
<!DOCTYPE html>
<html lang="ru"><head><meta charset="utf-8"><title>{{ $q['number'] }}</title>
<style>
@font-face { font-family: Geist; src: url(data:font/woff2;base64,{{ $assets['font_latin'] }}) format('woff2'); font-weight: 100 900; unicode-range: U+0000-00FF, U+2000-206F, U+20AC, U+2122, U+2190-2199; }
@font-face { font-family: Geist; src: url(data:font/woff2;base64,{{ $assets['font_cyr'] }}) format('woff2'); font-weight: 100 900; unicode-range: U+0400-04FF; }
@page { size: A4; margin: 0 }
* { box-sizing: border-box }
body { margin: 0; font-family: Geist, Arial, sans-serif; color: #18181b; font-size: 10.5pt; line-height: 1.45; -webkit-print-color-adjust: exact; print-color-adjust: exact }
.head { background: #09090b; color: #fafafa; padding: 30px 44px 26px; display: flex; justify-content: space-between; align-items: flex-end }
.head img { height: 34px; display: block }
.head .tag { margin-top: 18px; font-size: 22pt; font-weight: 700; letter-spacing: -.02em }
.head .tag b { color: #c2f603 }
.meta { text-align: right; font-size: 9.5pt; color: #a1a1aa; line-height: 1.6 }
.meta b { color: #fafafa; font-size: 12pt; display: block }
.body { padding: 26px 44px 30px }
.client { display: flex; gap: 14px; margin-bottom: 20px }
.client > div { flex: 1; border: 1px solid #e4e4e7; border-radius: 10px; padding: 10px 14px }
.client small { display: block; color: #71717a; font-size: 8.5pt; text-transform: uppercase; letter-spacing: .05em }
.client b { font-size: 11.5pt }
h2 { font-size: 13pt; margin: 22px 0 8px; letter-spacing: -.01em }
h3 { font-size: 9pt; text-transform: uppercase; letter-spacing: .06em; color: #71717a; margin: 14px 0 4px }
.tariff { border: 1.5px solid #c2f603; background: #f8fde6; border-radius: 12px; padding: 14px 16px; display: flex; gap: 18px }
.tariff .price { min-width: 160px }
.tariff .price b { font-size: 20pt; display: block; letter-spacing: -.02em }
.tariff .price span { color: #52525b; font-size: 9pt }
.tariff ul { margin: 0; padding: 0; list-style: none; columns: 2; column-gap: 16px; font-size: 9pt; color: #3f3f46 }
.tariff li { padding-left: 13px; position: relative; break-inside: avoid; margin-bottom: 2px }
.tariff li:before { content: ''; position: absolute; left: 0; top: 6px; width: 6px; height: 6px; border-radius: 50%; background: #86ae00 }
table { width: 100%; border-collapse: collapse; font-size: 9.5pt }
th { text-align: left; font-weight: 600; color: #71717a; font-size: 8.5pt; text-transform: uppercase; letter-spacing: .04em; border-bottom: 1px solid #e4e4e7; padding: 6px 6px }
td { padding: 7px 6px; border-bottom: 1px solid #f4f4f5; vertical-align: top }
td.n, th.n { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums }
td small { display: block; color: #71717a; font-size: 8pt }
.free { color: #4d7c0f; font-weight: 600 }
.old { color: #a1a1aa; text-decoration: line-through; font-weight: 400; margin-right: 4px }
.totals { margin-top: 18px; display: flex; gap: 12px; break-inside: avoid }
.totals > div { flex: 1; border-radius: 12px; padding: 12px 16px; background: #f4f4f5 }
.totals .main { background: #09090b; color: #fafafa }
.totals small { display: block; font-size: 8.5pt; text-transform: uppercase; letter-spacing: .05em; color: #71717a }
.totals .main small { color: #a1a1aa }
.totals b { display: block; font-size: {{ (($q['result']['currency'] ?? 'usd') === 'uzs') ? '13pt' : '17pt' }}; letter-spacing: -.02em; margin-top: 2px; white-space: nowrap }
.totals .main b { color: #c2f603 }
.totals span { font-size: 9pt; color: #52525b } .totals .main span { color: #d4d4d8 }
.saved { margin-top: 10px; font-size: 9.5pt; color: #4d7c0f }
.terms { margin-top: 20px; font-size: 8.8pt; color: #52525b; break-inside: avoid }
.terms ul { margin: 4px 0 0; padding-left: 16px }
.foot { margin-top: 22px; padding-top: 12px; border-top: 1px solid #e4e4e7; display: flex; justify-content: space-between; font-size: 8.8pt; color: #71717a; break-inside: avoid }
.comment { margin-top: 12px; padding: 10px 14px; border-left: 3px solid #c2f603; background: #fafafa; font-size: 9.5pt }
</style></head>
<body>
<div class="head">
  <div><img src="data:image/png;base64,{{ $assets['logo'] }}" alt="C+club"><div class="tag">Коммерческое <b>предложение</b></div></div>
  <div class="meta"><b>{{ $q['number'] }}</b>от {{ $date->format('d.m.Y') }}<br>действует до {{ $until->format('d.m.Y') }}<br>курс ЦБ: 1 $ = {{ number_format($r['rate'], 2, ',', ' ') }} сум</div>
</div>
<div class="body">
  <div class="client">
    <div><small>Клиент</small><b>{{ $q['client_name'] }}</b>@if($q['contact_name'])<br>{{ $q['contact_name'] }}@endif @if($q['phone']) · {{ $q['phone'] }}@endif</div>
    <div><small>Клуб</small><b>{{ $r['pcs'] }} ПК</b><br>{{ $r['city'] === 'region' ? 'Ташкентская область' : 'Ташкент' }}</div>
  </div>

  @if($eq && count($eq['lines']))
    <h2>Оборудование @if($eq['size'])<span style="font-weight:500;color:#71717a;font-size:10.5pt">· сборка на {{ $eq['size'] }} ПК</span>@endif</h2>
    <table>
      <thead><tr><th>Модель</th><th class="n">Кол-во</th><th class="n">Цена</th><th class="n">Сумма</th></tr></thead>
      <tbody>
      @foreach(collect($eq['lines'])->groupBy('group') as $g => $lines)
        <tr><td colspan="4"><h3>{{ $eqTitles[$g] ?? $g }}@if($g === 'server' && ($eq['servers'] ?? 1) > 1) × {{ $eq['servers'] }}@endif</h3></td></tr>
        @foreach($lines as $l)
          <tr><td>{{ $l['brand'] !== '—' ? $l['brand'].' ' : '' }}{{ $l['model'] }}@if($l['specs'])<small>{{ $l['specs'] }}</small>@endif</td>
            <td class="n">{{ $l['qty'] }} шт</td><td class="n">{{ $l['unit_price'] ? $m($l['unit_price']) : '—' }}</td>
            <td class="n">{!! $l['sum_usd'] !== null ? e($m($l['sum_usd'])) : '<span style="color:#b45309">по запросу</span>' !!}</td></tr>
        @endforeach
      @endforeach
      </tbody>
    </table>
  @endif

  @if(count($r['lines']))
    <h2>Работы и услуги</h2>
    <table>
      <thead><tr><th>Услуга</th><th class="n">Кол-во</th><th class="n">Цена</th><th class="n">Сумма</th></tr></thead>
      <tbody>
      @foreach($groups as $cat => $lines)
        <tr><td colspan="4"><h3>{{ $q['categories'][$cat] ?? $cat }}</h3></td></tr>
        @foreach($lines as $l)
          <tr>
            <td>{{ $l['name'] }}@if($l['free'])<small class="free">Бесплатно — {{ $l['free'] }}</small>@endif @foreach($l['notes'] as $n)<small>{{ $n }}</small>@endforeach @if($l['note'] && !$l['free'])<small>{{ $l['note'] }}</small>@endif</td>
            <td class="n">{{ F::qty($l['qty']) }} {{ $l['unit'] }}</td>
            <td class="n">{{ $l['from'] ? 'от ' : '' }}{{ $price($l) }}</td>
            <td class="n">@if($l['free'])<span class="free">0</span>@else @if($l['sub_off'] > 0)<span class="old">{{ $m($l['list_usd']) }}</span>@endif{{ $m($l['sum_usd']) }}@endif</td>
          </tr>
        @endforeach
      @endforeach
      @if($r['subscriber_pct'] > 0 && $t['once_benefits'] > 0)
        <tr><td colspan="3" class="free">Скидка {{ F::qty($r['subscriber_pct']) }}% клиентам на тарифе и бесплатные позиции</td><td class="n free">−{{ $m($t['once_benefits']) }}</td></tr>
      @elseif($t['once_benefits'] > 0)
        <tr><td colspan="3" class="free">Бесплатные позиции</td><td class="n free">−{{ $m($t['once_benefits']) }}</td></tr>
      @endif
      @if($t['once_seller_off'] > 0)
        <tr><td colspan="3" class="free">Скидка {{ F::qty($r['discount']) }}%</td><td class="n free">−{{ $m($t['once_seller_off']) }}</td></tr>
      @endif
      </tbody>
    </table>
  @endif

  @if($r['tariff'])
    <h2>Абонентское обслуживание</h2>
    <div class="tariff">
      <div class="price"><span>Тариф «{{ $r['tariff']['name'] }}»</span><b>{{ $m($t['monthly']) }}<span style="font-size:10pt;font-weight:500"> / мес</span></b>
        <span>{{ $m($r['tariff']['base_usd']) }} за клуб + {{ $m($r['tariff']['per_pc_usd']) }} × {{ $r['pcs'] }} ПК</span>
        @if($t['monthly_off'] > 0)<br><span class="free">скидка {{ F::qty($r['discount']) }}%: −{{ $m($t['monthly_off']) }}</span>@endif
      </div>
      <ul>@foreach($r['tariff']['features'] as $f)<li>{{ $f }}</li>@endforeach</ul>
    </div>
  @endif

  <div class="totals">
    @if($eq && count($eq['lines']))<div><small>Оборудование</small><b>{{ $m($t['equipment'] ?? 0) }}</b><span>≈ {{ $alt($t['equipment'] ?? 0) }}@if(($t['equipment_missing'] ?? 0) > 0) · {{ $t['equipment_missing'] }} поз. по запросу@endif</span></div>@endif
    @if(count($r['lines']))<div><small>Работы{{ $t['has_from'] ? ', от' : '' }}</small><b>{{ $m($t['once']) }}</b><span>≈ {{ $alt($t['once']) }}</span></div>@endif
    @if($r['tariff'])<div><small>Каждый месяц</small><b>{{ $m($t['monthly']) }}</b><span>≈ {{ $alt($t['monthly']) }}</span></div>@endif
    <div class="main"><small>Первый платёж</small><b>{{ $m($t['first']) }}</b><span>≈ {{ $alt($t['first']) }}</span></div>
  </div>
  @if($t['saved'] > 0)<div class="saved">Ваша выгода по этому предложению: {{ $m($t['saved']) }}</div>@endif
  @if($q['comment'])<div class="comment">{{ $q['comment'] }}</div>@endif

  <div class="terms"><b>Условия</b><ul>@foreach($q['terms'] as $term)<li>{{ $term }}</li>@endforeach @if($t['has_from'])<li>Позиции «от» уточняются после осмотра на месте.</li>@endif</ul></div>
  <div class="foot"><span>C+CLUB · обслуживание компьютерных клубов · cplusclub.tech</span><span>{{ $q['seller'] ?? '' }}</span></div>
</div>
</body></html>
