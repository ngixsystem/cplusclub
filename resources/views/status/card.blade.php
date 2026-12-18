@php
    $phase = $p['phase'] ?? 'down';
    $tone = ['ok' => ['#22c55e', 'работает'], 'degraded' => ['#f59e0b', 'с перебоями'], 'down' => ['#ef4444', 'не работает'], 'unknown' => ['#71717a', 'нет данных']];
    $now = now()->timezone('Asia/Tashkent');
@endphp
<!DOCTYPE html>
<html lang="ru"><head><meta charset="utf-8">
<style>
@font-face { font-family: Geist; src: url(data:font/woff2;base64,{{ $assets['font_latin'] }}) format('woff2'); font-weight: 100 900; unicode-range: U+0000-00FF, U+2000-206F; }
@font-face { font-family: Geist; src: url(data:font/woff2;base64,{{ $assets['font_cyr'] }}) format('woff2'); font-weight: 100 900; unicode-range: U+0400-04FF; }
* { box-sizing: border-box; margin: 0 }
html, body { width: 960px; height: 540px; background: #09090b; color: #fafafa; font-family: Geist, Arial, sans-serif }
.wrap { padding: 36px 52px; height: 100%; display: flex; flex-direction: column }
.top { display: flex; justify-content: space-between; align-items: center }
.top img { height: 30px }
.top span { color: #71717a; font-size: 18px }
h1 { margin-top: 26px; font-size: 42px; font-weight: 700; letter-spacing: -.02em; line-height: 1.1 }
h1 em { font-style: normal; color: {{ $phase === 'up' ? '#c6f432' : '#f87171' }} }
.sub { margin-top: 10px; color: #a1a1aa; font-size: 20px }
.list { margin-top: 26px; border-top: 1px solid #27272a }
.row { display: flex; align-items: center; gap: 14px; padding: 10px 0; border-bottom: 1px solid #27272a; font-size: 20px }
.row i { width: 11px; height: 11px; border-radius: 50%; flex: none }
.row b { font-weight: 500; flex: 1 }
.row small { color: #a1a1aa; font-size: 17px }
.row .st { min-width: 150px; text-align: right; font-size: 17px }
</style></head><body><div class="wrap">
<div class="top"><img src="data:image/png;base64,{{ $assets['logo'] }}" alt=""><span>{{ $now->format('d.m.Y · H:i') }}</span></div>
@if($phase === 'up')
<h1>Steam и CS2 <em>снова работают</em></h1>
<div class="sub">Можно перезапускать игру на ПК.</div>
@else
<h1>Сбой на стороне <em>{{ collect($p['components'] ?? [])->contains(fn ($c) => str_starts_with($c['key'], 'cs2')) ? 'CS2 / Steam' : 'Steam' }}</em></h1>
<div class="sub">Это не поломка в клубе — ПК и сеть перезагружать не нужно.</div>
@endif
<div class="list">
@foreach(array_slice($items, 0, 6) as $it)
@php [$c, $label] = $tone[$it['state']] ?? $tone['unknown']; @endphp
<div class="row"><i style="background: {{ $c }}"></i><b>{{ $it['name'] }}</b>@if($it['detail'])<small>{{ $it['detail'] }}</small>@endif<span class="st" style="color: {{ $c }}">{{ $label }}</span></div>
@endforeach
</div>
</div></body></html>
