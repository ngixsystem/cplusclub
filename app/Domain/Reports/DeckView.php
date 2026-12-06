<?php

namespace App\Domain\Reports;

/**
 * Formatting and inline-SVG charts for the monthly deck (rendered to PDF by Chromium, so no JS).
 * Palette checked with the dataviz validator on the dark card surface #17171A:
 * categorical cash/card/QR = #86AE00 / #5B8DEF / #E0773C; a single series uses brand lime;
 * the heatmap is one hue, dark → lime.
 */
final class DeckView
{
    public const LIME = '#C2F603';
    public const CAT = ['#86AE00', '#5B8DEF', '#E0773C'];
    private const GRID = '#2A2A2F';
    private const AXIS = '#8A8A93';

    public static function e(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

    public static function currency(string $code): string { return $code === 'UZS' ? 'сум' : $code; }

    /** 12 345 678 */
    public static function num(float|int|null $v): string { return $v === null ? '—' : number_format((float) $v, 0, ',', ' '); }

    /** 12,3 млн / 845 тыс / 900 */
    public static function short(float|int|null $v): string
    {
        if ($v === null) return '—';
        $a = abs((float) $v);
        if ($a >= 1_000_000) {
            $txt = number_format($v / 1_000_000, $a >= 100_000_000 ? 0 : 1, ',', ' ');
            if (str_contains($txt, ',')) $txt = rtrim(rtrim($txt, '0'), ',');
            return $txt.' млн';
        }
        if ($a >= 10_000) return number_format($v / 1000, 0, ',', ' ').' тыс';
        return number_format((float) $v, 0, ',', ' ');
    }

    public static function delta(?int $pct, bool $higherIsBetter = true, string $unit = '%'): string
    {
        if ($pct === null) return '';
        $good = $higherIsBetter ? $pct >= 0 : $pct <= 0;
        $arrow = $pct > 0 ? '▲' : ($pct < 0 ? '▼' : '■');
        return '<span class="delta '.($pct === 0 ? 'flat' : ($good ? 'up' : 'down')).'">'.$arrow.' '.($pct > 0 ? '+' : '').$pct.$unit.'</span>';
    }

    /** 4.5 → 4,5 */
    public static function dec(float|int|null $v): string { return $v === null ? '—' : str_replace('.', ',', (string) $v); }

    public static function pctDelta(float|int|null $now, float|int|null $before): ?int
    {
        if ($now === null || $before === null || (float) $before == 0.0) return null;
        return (int) round(($now - $before) * 100 / $before);
    }

    /** Rounded-top bar anchored on the baseline (4px data-end radius). */
    private static function bar(float $x, float $y, float $w, float $h, string $fill, float $r = 4): string
    {
        if ($h <= 0) return '';
        $r = min($r, $w / 2, $h);
        $b = $y + $h;
        return sprintf('<path d="M%.1f %.1fV%.1fQ%.1f %.1f %.1f %.1fH%.1fQ%.1f %.1f %.1f %.1fV%.1fZ" fill="%s"/>',
            $x, $b, $y + $r, $x, $y, $x + $r, $y, $x + $w - $r, $x + $w, $y, $x + $w, $y + $r, $b, $fill);
    }

    private static function niceMax(float $v): float
    {
        if ($v <= 0) return 1;
        $p = 10 ** floor(log10($v));
        foreach ([1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10] as $m) if ($m * $p >= $v) return $m * $p;
        return 10 * $p;
    }

    /** Revenue per day: one series, lime bars, best day labelled, weekends marked on the axis. */
    public static function dayBars(array $days, int $w = 1120, int $h = 300): string
    {
        $pad = ['l' => 64, 'r' => 8, 't' => 28, 'b' => 30];
        $iw = $w - $pad['l'] - $pad['r']; $ih = $h - $pad['t'] - $pad['b'];
        $max = self::niceMax(max(array_column($days, 'total') ?: [0]));
        $n = max(1, count($days)); $slot = $iw / $n; $bw = max(4, $slot - 4);
        $svg = '<svg viewBox="0 0 '.$w.' '.$h.'" width="'.$w.'" height="'.$h.'" role="img" aria-label="Выручка по дням">';
        foreach ([0, 0.5, 1] as $f) {
            $y = $pad['t'] + $ih * (1 - $f);
            $svg .= '<line x1="'.$pad['l'].'" x2="'.($w - $pad['r']).'" y1="'.$y.'" y2="'.$y.'" stroke="'.self::GRID.'" stroke-width="1"/>';
            $svg .= '<text x="'.($pad['l'] - 10).'" y="'.($y + 4).'" text-anchor="end" class="ax">'.self::short($max * $f).'</text>';
        }
        $best = array_keys(array_column($days, 'total'), max(array_column($days, 'total') ?: [0]))[0] ?? null;
        foreach ($days as $i => $d) {
            $x = $pad['l'] + $i * $slot + ($slot - $bw) / 2;
            $bh = $ih * $d['total'] / $max;
            $svg .= self::bar($x, $pad['t'] + $ih - $bh, $bw, $bh, $i === $best ? self::LIME : '#8FAE2A');
            if ($d['day'] === 1 || $d['day'] % 5 === 0) {
                $svg .= '<text x="'.($x + $bw / 2).'" y="'.($h - 8).'" text-anchor="middle" class="ax">'.$d['day'].'</text>';
            }
            if ($d['dow'] >= 6) $svg .= '<rect x="'.$x.'" y="'.($pad['t'] + $ih + 4).'" width="'.$bw.'" height="3" rx="1.5" fill="#3A3A40"/>';
            if ($i === $best && $d['total'] > 0) {
                $svg .= '<text x="'.($x + $bw / 2).'" y="'.($pad['t'] + $ih - $bh - 8).'" text-anchor="middle" class="lbl">'.self::short($d['total']).'</text>';
            }
        }
        return $svg.'</svg>';
    }

    /** Hall load: 7 weekdays × 24 hours, one hue from the card surface to lime. */
    public static function heatmap(array $grid, int $w = 760, int $h = 300): string
    {
        $days = [1 => 'Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'];
        $l = 34; $t = 6; $b = 24; $cw = ($w - $l) / 24; $ch = ($h - $t - $b) / 7;
        $svg = '<svg viewBox="0 0 '.$w.' '.$h.'" width="'.$w.'" height="'.$h.'" role="img" aria-label="Загрузка зала по дням недели и часам">';
        foreach ($days as $d => $name) {
            $y = $t + ($d - 1) * $ch;
            $svg .= '<text x="0" y="'.($y + $ch / 2 + 4).'" class="ax">'.$name.'</text>';
            for ($hr = 0; $hr < 24; $hr++) {
                $v = $grid[$d][$hr] ?? null;
                $fill = $v === null ? '#1E1E22' : self::ramp($v / 100);
                $svg .= '<rect x="'.round($l + $hr * $cw + 1, 1).'" y="'.round($y + 1, 1).'" width="'.round($cw - 2, 1).'" height="'.round($ch - 2, 1).'" rx="3" fill="'.$fill.'"/>';
            }
        }
        foreach ([0, 6, 12, 18, 23] as $hr) $svg .= '<text x="'.round($l + $hr * $cw + $cw / 2, 1).'" y="'.($h - 6).'" text-anchor="middle" class="ax">'.sprintf('%02d', $hr).'</text>';
        return $svg.'</svg>';
    }

    /** Dark card → lime, perceptually even enough for 5 legend steps. */
    public static function ramp(float $f): string
    {
        $f = max(0, min(1, $f));
        $a = [0x26, 0x29, 0x22]; $b = [0xC2, 0xF6, 0x03];
        $mix = fn ($i) => (int) round($a[$i] + ($b[$i] - $a[$i]) * $f ** 0.85);
        return sprintf('#%02X%02X%02X', $mix(0), $mix(1), $mix(2));
    }

    /** Horizontal bars with the value at the end (games, categories). */
    public static function hbars(array $items, string $labelKey, string $valueKey, string $unit = '', int $w = 520, int $row = 34, ?string $color = null): string
    {
        if (! $items) return '';
        $max = max(array_column($items, $valueKey)) ?: 1;
        $lw = 170; $vw = 90; $bw = $w - $lw - $vw; $h = count($items) * $row;
        $svg = '<svg viewBox="0 0 '.$w.' '.$h.'" width="'.$w.'" height="'.$h.'" role="img">';
        foreach (array_values($items) as $i => $it) {
            $y = $i * $row;
            $len = max(3, $bw * $it[$valueKey] / $max);
            $svg .= '<text x="0" y="'.($y + $row / 2 + 5).'" class="hl">'.self::e(mb_strimwidth((string) $it[$labelKey], 0, 22, '…')).'</text>';
            $svg .= '<rect x="'.$lw.'" y="'.($y + 8).'" width="'.round($len, 1).'" height="'.($row - 16).'" rx="4" fill="'.($color ?? self::LIME).'"/>';
            $svg .= '<text x="'.($lw + $len + 10).'" y="'.($y + $row / 2 + 5).'" class="hv">'.self::num($it[$valueKey]).$unit.'</text>';
        }
        return $svg.'</svg>';
    }

    /** Payment split: one stacked bar, 2px surface gaps between segments, legend below. */
    public static function split(array $parts, int $w = 520): string
    {
        $sum = array_sum(array_column($parts, 'value'));
        if ($sum <= 0) return '';
        $x = 0; $svg = '<svg viewBox="0 0 '.$w.' 22" width="'.$w.'" height="22" role="img" aria-label="Способы оплаты">';
        $visible = array_values(array_filter($parts, fn ($p) => $p['value'] > 0));
        foreach ($visible as $i => $p) {
            $pw = $w * $p['value'] / $sum - ($i < count($visible) - 1 ? 2 : 0);
            $svg .= '<rect x="'.round($x, 1).'" y="0" width="'.round(max(2, $pw), 1).'" height="22" rx="4" fill="'.$p['color'].'"/>';
            $x += $pw + 2;
        }
        return $svg.'</svg>';
    }
}
