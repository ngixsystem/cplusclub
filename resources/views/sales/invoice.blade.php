@php
    use App\Domain\Sales\QuotePdf as F;
    use App\Domain\Sales\DealDocs;
    $first = $schedule[0] ?? null;
    $rows = [];
    if ($first && $first['key'] !== 'monthly') {
        foreach ($first['parts'] as $k => $p) $rows[] = [(str_starts_with($k, 'Оборуд') ? 'Оборудование по договору № '.$no : 'Работы по договору № '.$no).' — аванс '.preg_replace('/^\D+/u', '', $k), $p];
        $title = 'аванс';
    } elseif ($first) {
        $rows[] = ['Абонентское обслуживание, тариф «'.($res['tariff']['name'] ?? '').'», '.$res['pcs'].' ПК — 1 месяц', $first['sum']];
        $title = 'абонентская плата';
    }
    $usd = round(array_sum(array_column($rows, 1)), 2);
    $r = (float) $rate['rate'];
    $toUzs = fn ($v) => (int) round($v * $r);
    $uzs = $toUzs($usd);
    $vat = (float) ($company['vat_pct'] ?? 0);
    $vatSum = $vat > 0 ? (int) round($uzs * $vat / (100 + $vat)) : 0;
    $today = now()->timezone('Asia/Tashkent');
    $v = fn ($a, $k) => trim((string) ($a[$k] ?? '')) !== '' ? e($a[$k]) : '<span class="blank">&nbsp;</span>';
@endphp
<!DOCTYPE html>
<html lang="ru"><head><meta charset="utf-8"><title>Счёт {{ $no }}-1</title>
@include('sales._doc_style')
</head><body>
@if($draft)<div class="draft">ЧЕРНОВИК</div>@endif
<div class="bar"><img src="data:image/png;base64,{{ $assets['logo'] }}" alt="C+CLUB"><span>{{ $q->number }} · договор № {{ $no }}</span></div>

<h1>Счёт на оплату № {{ $no }}-1</h1>
<div class="sub">от {{ $today->format('d.m.Y') }} · {{ $title ?? '' }}</div>

<div class="parties" style="margin-top:4px">
  <div><b class="t">Получатель</b>{!! $v($company, 'name') !!}<br>ИНН: {!! $v($company, 'inn') !!}<br>Р/с: {!! $v($company, 'account') !!}<br>Банк: {!! $v($company, 'bank') !!}<br>МФО: {!! $v($company, 'mfo') !!}<br>Адрес: {!! $v($company, 'address') !!}</div>
  <div><b class="t">Плательщик</b>{!! $v($client, 'legal_name') !!}<br>ИНН: {!! $v($client, 'inn') !!}<br>Р/с: {!! $v($client, 'account') !!}<br>Банк: {!! $v($client, 'bank') !!}<br>МФО: {!! $v($client, 'mfo') !!}<br>Адрес: {!! $v($client, 'address') !!}</div>
</div>

<table style="margin-top:14px">
<thead><tr><th>№</th><th>Наименование</th><th class="n">USD</th><th class="n">Сумма, сум</th></tr></thead>
<tbody>
@foreach($rows as $i => [$name, $sum])
<tr><td>{{ $i + 1 }}</td><td>{{ $name }}</td><td class="n">{{ F::usd($sum) }}</td><td class="n">{{ number_format($toUzs($sum), 0, ',', ' ') }}</td></tr>
@endforeach
<tr class="tot"><td></td><td>Итого к оплате</td><td class="n">{{ F::usd($usd) }}</td><td class="n">{{ number_format($uzs, 0, ',', ' ') }}</td></tr>
</tbody></table>
<p class="small">@if($vat > 0)В том числе НДС {{ F::qty($vat) }}%: {{ number_format($vatSum, 0, ',', ' ') }} сум.@else Без НДС.@endif</p>
<p><b>Всего к оплате: {{ mb_strtoupper(mb_substr(DealDocs::words($uzs), 0, 1)).mb_substr(DealDocs::words($uzs), 1) }} сум.</b></p>
<p class="small muted">Сумма в сумах рассчитана по курсу ЦБ Республики Узбекистан {{ number_format($r, 2, ',', ' ') }} сум за 1 USD на {{ \Illuminate\Support\Carbon::parse($rate['date'] ?? now())->format('d.m.Y') }}. Цены по договору зафиксированы в USD; при оплате в другой день сумма пересчитывается по курсу ЦБ на день оплаты. Счёт действителен 3 банковских дня.</p>

@if(count($schedule) > 1)
<h2>График платежей по договору</h2>
<table><thead><tr><th>Платёж</th><th>Срок</th><th class="n">USD</th></tr></thead><tbody>
@foreach($schedule as $s)<tr><td>{{ $s['title'] }}</td><td>{{ $s['when'] }}</td><td class="n">{{ F::usd($s['sum']) }}@if(! empty($s['monthly'])) / мес@endif</td></tr>@endforeach
</tbody></table>
@endif

<div class="parties" style="margin-top:26px"><div style="border:0"><div class="sign">Директор {!! $v($company, 'director') !!} &nbsp; ____________ М.П.</div></div><div style="border:0"></div></div>
@if($draft)<div class="warn">Черновик: не хватает — {{ implode('; ', $missing) }}.</div>@endif
</body></html>
