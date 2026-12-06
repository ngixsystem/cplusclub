<?php

namespace App\Domain\Reports;

use App\Models\Club;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Everything the monthly presentation for a club owner shows: money and shifts, hall load,
 * games, service work, monitoring, network — each compared with the previous month where
 * that makes sense, plus a few plain-language conclusions. Finance is included only when
 * the viewer may see the club's money.
 */
final class ClubDeck
{
    public function __construct(private MonthlyReport $monthly) {}

    public function build(Club $club, string $month, bool $withFinance): array
    {
        $tz = $club->timezone ?: 'Asia/Tashkent';
        $start = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', $tz);
        $end = $start->addMonth();
        $prevMonth = $start->subMonth()->format('Y-m');
        $plain = function (array $r): array {
            // Collections from the monthly report → plain arrays, so the deck is easy to render and serialise.
            $r['top'] = collect($r['top'])->values()->all();
            $r['tickets']['categories'] = collect($r['tickets']['categories'])->map(fn ($c) => ['category' => ((array) $c)['category'] ?? null, 'n' => (int) ((array) $c)['n']])->all();
            $r['tickets']['priorities'] = collect($r['tickets']['priorities'])->all();
            return $r;
        };
        $service = $plain($this->monthly->build($club, $month));
        $servicePrev = $plain($this->monthly->build($club, $prevMonth));
        $deck = [
            'club' => ['id' => $club->id, 'name' => $club->name],
            'month' => $month,
            'label' => $service['label'],
            'prev_label' => $servicePrev['label'],
            'period' => $start->locale('ru')->isoFormat('D MMMM').' — '.$end->subDay()->locale('ru')->isoFormat('D MMMM YYYY'),
            'generated_at' => now($tz)->locale('ru')->isoFormat('D MMMM YYYY, HH:mm'),
            'currency' => $club->icafe_currency ?: 'UZS',
            'service' => $service,
            'service_prev' => $servicePrev,
            'finance' => $withFinance ? $this->finance($club, $start, $end, $tz) : null,
            'occupancy' => $this->occupancy($club, $start, $end, $tz),
            'games' => $this->games($club, $start, $end),
            'network' => $this->network($club),
            'api' => $withFinance ? $this->apiWrites($club, $start, $end) : null,
        ];
        $deck['insights'] = $this->insights($deck);
        return $deck;
    }

    private function finance(Club $club, CarbonImmutable $start, CarbonImmutable $end, string $tz): ?array
    {
        if (! $club->icafe_license) return null;
        $shifts = fn (CarbonImmutable $a, CarbonImmutable $b) => DB::table('icafe_shifts')->where('club_id', $club->id)
            ->where('started_at', '>=', $a->utc())->where('started_at', '<', $b->utc())->whereNotNull('ended_at');
        $rows = $shifts($start, $end)->get(['operator', 'started_at', 'total', 'cash', 'card', 'qr', 'refund']);
        if ($rows->isEmpty()) return null;
        $prev = (float) $shifts($start->subMonth(), $start)->sum('total');
        $total = (float) $rows->sum('total');

        $days = [];
        for ($d = $start; $d < $end; $d = $d->addDay()) $days[$d->toDateString()] = 0.0;
        foreach ($rows as $r) {
            // A night shift belongs to the day it started (club time).
            $key = CarbonImmutable::parse($r->started_at)->tz($tz)->toDateString();
            if (isset($days[$key])) $days[$key] += (float) $r->total;
        }
        $worked = array_filter($days, fn ($v) => $v > 0);
        $weekday = array_fill(1, 7, ['sum' => 0.0, 'n' => 0]);
        foreach ($worked as $date => $v) { $w = CarbonImmutable::parse($date)->isoWeekday(); $weekday[$w]['sum'] += $v; $weekday[$w]['n']++; }
        $bestDay = $worked ? array_search(max($worked), $worked, true) : null;

        $operators = $rows->groupBy('operator')->map(fn ($g, $name) => [
            'name' => $name, 'shifts' => $g->count(), 'total' => (float) $g->sum('total'),
            'avg' => $g->count() ? (float) $g->sum('total') / $g->count() : 0.0,
        ])->sortByDesc('total')->values()->take(8)->all();

        $anomalies = DB::table('outbox_events')->where('club_id', $club->id)->where('kind', 'cash_anomaly')
            ->where('created_at', '>=', $start->utc())->where('created_at', '<', $end->utc())->count();

        return [
            'total' => $total, 'prev' => $prev, 'delta' => $prev > 0 ? (int) round(($total - $prev) * 100 / $prev) : null,
            'shifts' => $rows->count(), 'avg_shift' => $total / max(1, $rows->count()),
            'avg_day' => $worked ? $total / count($worked) : 0.0,
            'cash' => (float) $rows->sum('cash'), 'card' => (float) $rows->sum('card'), 'qr' => (float) $rows->sum('qr'),
            'refund' => (float) $rows->sum(fn ($r) => (float) ($r->refund ?? 0)),
            'days' => array_map(fn ($date, $v) => ['date' => $date, 'day' => (int) substr($date, 8, 2), 'dow' => CarbonImmutable::parse($date)->isoWeekday(), 'total' => $v], array_keys($days), $days),
            'best_day' => $bestDay ? ['date' => CarbonImmutable::parse($bestDay)->locale('ru')->isoFormat('D MMMM, dddd'), 'total' => $worked[$bestDay]] : null,
            'weekday' => array_map(fn ($w) => $w['n'] ? $w['sum'] / $w['n'] : 0.0, $weekday),
            'operators' => $operators,
            'anomalies' => $anomalies,
        ];
    }

    private function occupancy(Club $club, CarbonImmutable $start, CarbonImmutable $end, string $tz): ?array
    {
        $q = DB::table('hall_occupancy')->where('club_id', $club->id)->where('sampled_at', '>=', $start->utc())->where('sampled_at', '<', $end->utc())->where('total', '>', 0);
        $all = (clone $q)->selectRaw('round(avg(busy * 100.0 / total))::int as pct, count(*) as n, max(total) as seats')->first();
        if (! $all || ! $all->n) return null;
        $cells = (clone $q)->selectRaw('extract(isodow from sampled_at at time zone ?)::int as dow, extract(hour from sampled_at at time zone ?)::int as hour', [$tz, $tz])
            ->selectRaw('round(avg(busy * 100.0 / total))::int as pct, count(*) as n')->groupByRaw('1, 2')->get();
        $grid = [];
        for ($d = 1; $d <= 7; $d++) $grid[$d] = array_fill(0, 24, null);
        foreach ($cells as $c) $grid[$c->dow][$c->hour] = $c->pct;
        $solid = $cells->filter(fn ($c) => $c->n >= 2);
        $peak = $solid->sortByDesc('pct')->first(); $quiet = $solid->sortBy('pct')->first();
        $prev = DB::table('hall_occupancy')->where('club_id', $club->id)->where('sampled_at', '>=', $start->subMonth()->utc())->where('sampled_at', '<', $start->utc())
            ->where('total', '>', 0)->selectRaw('round(avg(busy * 100.0 / total))::int as pct')->value('pct');
        $hours = (clone $q)->selectRaw('extract(hour from sampled_at at time zone ?)::int as hour, round(avg(busy * 100.0 / total))::int as pct', [$tz])
            ->groupByRaw('1')->orderBy('hour')->pluck('pct', 'hour')->all();
        return ['avg' => (int) $all->pct, 'prev' => $prev !== null ? (int) $prev : null, 'seats' => (int) $all->seats, 'grid' => $grid, 'hours' => $hours,
            'peak' => $peak ? ['dow' => (int) $peak->dow, 'hour' => (int) $peak->hour, 'pct' => (int) $peak->pct] : null,
            'quiet' => $quiet ? ['dow' => (int) $quiet->dow, 'hour' => (int) $quiet->hour, 'pct' => (int) $quiet->pct] : null];
    }

    private function games(Club $club, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return DB::table('game_usage_hourly')->where('club_id', $club->id)->where('hour', '>=', $start->utc())->where('hour', '<', $end->utc())
            ->select('game')->selectRaw('sum(minutes) as m')->groupBy('game')->orderByDesc('m')->limit(8)->get()
            ->map(fn ($g) => ['game' => $g->game, 'hours' => (int) round($g->m / 60)])->filter(fn ($g) => $g['hours'] > 0)->values()->all();
    }

    /** Network health right now (switch ports), shown on the last service slide. */
    private function network(Club $club): ?array
    {
        $switches = DB::table('equipment')->where('club_id', $club->id)->where('type', 'switch')->pluck('id');
        $pcs = DB::table('equipment')->where('club_id', $club->id)->whereIn('type', ['pc', 'server'])->count();
        if ($switches->isEmpty()) return $pcs ? ['switches' => 0, 'pcs' => $pcs] : null;
        $problem = 0; $standby = 0;
        foreach ($switches as $id) {
            foreach (\App\Http\Controllers\SnmpController::portStates((int) $id, $club->id) as $p) {
                if (in_array($p['state'], ['slow', 'slow_unknown'], true)) $problem++;
                if ($p['state'] === 'standby') $standby++;
            }
        }
        return ['switches' => $switches->count(), 'pcs' => $pcs,
            'mapped' => DB::table('equipment_ports')->whereIn('switch_id', $switches)->count(),
            'ports_up' => DB::table('switch_ports')->whereIn('switch_id', $switches)->where('up', true)->where('uplink', false)->count(),
            'problem_ports' => $problem, 'standby_ports' => $standby];
    }

    private function apiWrites(Club $club, CarbonImmutable $start, CarbonImmutable $end): ?array
    {
        $q = DB::table('api_write_ops')->where('club_id', $club->id)->where('status', 'done')->where('created_at', '>=', $start->utc())->where('created_at', '<', $end->utc());
        $bonus = (clone $q)->where('kind', 'bonus')->selectRaw('count(*) as n, coalesce(sum(amount), 0) as s')->first();
        $members = (clone $q)->where('kind', 'member')->count();
        if (! $bonus->n && ! $members) return null;
        return ['bonus_count' => (int) $bonus->n, 'bonus_sum' => (int) $bonus->s, 'members' => $members];
    }

    /** Short conclusions in plain words; only what the numbers actually say. */
    private function insights(array $d): array
    {
        $out = [];
        $f = $d['finance']; $o = $d['occupancy']; $s = $d['service']['tickets']; $sp = $d['service_prev']['tickets'];
        $day = ['', 'понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота', 'воскресенье'];
        $onDay = ['', 'в понедельник', 'во вторник', 'в среду', 'в четверг', 'в пятницу', 'в субботу', 'в воскресенье'];
        if ($f && $f['delta'] !== null) {
            $out[] = ['tone' => $f['delta'] >= 0 ? 'good' : 'warn', 'text' => 'Выручка '.($f['delta'] >= 0 ? 'выросла на '.$f['delta'] : 'снизилась на '.abs($f['delta'])).'% к прошлому месяцу.'];
        }
        if ($f) {
            $w = $f['weekday']; arsort($w); $best = array_key_first($w);
            if ($w[$best] > 0) $out[] = ['tone' => 'info', 'text' => 'Самый денежный день недели — '.$day[$best].'.'];
            if ($f['anomalies']) $out[] = ['tone' => 'warn', 'text' => 'Смен с отклонениями по кассе: '.$f['anomalies'].'. Стоит разобрать с операторами.'];
            elseif ($f['shifts']) $out[] = ['tone' => 'good', 'text' => 'Касса без отклонений: все '.$f['shifts'].' смен сошлись.'];
        }
        if ($o && $o['quiet'] && $o['quiet']['pct'] < 25) {
            $out[] = ['tone' => 'info', 'text' => 'Тише всего '.$onDay[$o['quiet']['dow']].' около '.sprintf('%02d:00', $o['quiet']['hour']).' ('.$o['quiet']['pct'].'% загрузки) — время для акций и обслуживания ПК.'];
        }
        if ($s['within_2h'] !== null) {
            $out[] = ['tone' => $s['within_2h'] >= 70 ? 'good' : 'warn', 'text' => $s['within_2h'].'% заявок решено в течение 2 часов'.($sp['within_2h'] !== null ? ' (в прошлом месяце '.$sp['within_2h'].'%)' : '').'.'];
        }
        if ($d['network'] && ($d['network']['problem_ports'] ?? 0)) {
            $out[] = ['tone' => 'warn', 'text' => 'Сейчас '.$d['network']['problem_ports'].' порт(а) коммутаторов работают на 100 Мбит/с у включённых ПК — нужен обжим кабеля.'];
        }
        if ($d['service']['top']) {
            $t = $d['service']['top'][0];
            if ($t['tickets'] + $t['alerts'] >= 3) $out[] = ['tone' => 'warn', 'text' => (ctype_digit((string) $t['name']) ? 'ПК ' : '').$t['name'].' — самый проблемный ПК месяца: заявок '.$t['tickets'].', тревог '.$t['alerts'].'. Кандидат на диагностику.'];
        }
        return array_slice($out, 0, 6);
    }
}
