<?php

namespace App\Domain\Sales;

/**
 * Contract (договор) and invoice (счёт на оплату) for a quote, with our requisites from the price page
 * and the client's from the quote. Prices are fixed in USD; payment is in UZS at the CBU rate of the
 * payment day, so the invoice shows the sum at today's rate. Missing requisites or a quote that is
 * not accepted yet give a document marked «Черновик».
 */
final class DealDocs
{
    public const COMPANY_REQUIRED = ['name', 'inn', 'address', 'bank', 'mfo', 'account', 'director'];

    public static function companyReady(array $c): bool
    {
        foreach (self::COMPANY_REQUIRED as $k) if (trim((string) ($c[$k] ?? '')) === '') return false;
        return true;
    }

    /** Payment schedule: advance on signing, the rest after the acceptance act, the service monthly. */
    public static function schedule(array $res, array $pay): array
    {
        $t = $res['totals'];
        $eq = (float) ($t['equipment'] ?? 0);
        $works = (float) ($t['once'] ?? 0);
        $eqAdv = round($eq * $pay['equipment_advance'] / 100, 2);
        $wAdv = round($works * $pay['works_advance'] / 100, 2);
        $rows = [];
        if ($eqAdv + $wAdv > 0) $rows[] = ['key' => 'advance', 'title' => 'Аванс', 'when' => 'в течение 3 банковских дней после подписания договора',
            'parts' => array_filter(['Оборудование, '.$pay['equipment_advance'].'%' => $eqAdv, 'Работы, '.$pay['works_advance'].'%' => $wAdv]), 'sum' => round($eqAdv + $wAdv, 2)];
        $rest = round($eq - $eqAdv + $works - $wAdv, 2);
        if ($rest > 0) $rows[] = ['key' => 'rest', 'title' => 'Окончательный расчёт', 'when' => 'в течение '.$pay['rest_days'].' банковских дней после подписания акта',
            'parts' => array_filter(['Оборудование' => round($eq - $eqAdv, 2), 'Работы' => round($works - $wAdv, 2)]), 'sum' => $rest];
        if (($t['monthly'] ?? 0) > 0) $rows[] = ['key' => 'monthly', 'title' => 'Абонентская плата', 'when' => 'ежемесячно до '.$pay['monthly_day'].' числа, с месяца запуска',
            'parts' => [], 'sum' => (float) $t['monthly'], 'monthly' => true];
        return $rows;
    }

    public function data(object $q): array
    {
        $set = Calculator::settings();
        $res = json_decode($q->result, true);
        $client = json_decode((string) $q->client_req, true) ?: [];
        $company = $set['company'];
        $rate = Rates::current();
        $schedule = self::schedule($res, $set['payment']);
        $missing = [];
        if (! self::companyReady($company)) $missing[] = 'наши реквизиты (Прайс и условия → Реквизиты)';
        if (trim((string) ($client['legal_name'] ?? '')) === '' || trim((string) ($client['inn'] ?? '')) === '') $missing[] = 'реквизиты клиента';
        if (! $q->accepted_at) $missing[] = 'КП ещё не принято';
        return [
            'q' => $q, 'res' => $res, 'client' => $client, 'company' => $company, 'pay' => $set['payment'], 'rate' => $rate,
            'schedule' => $schedule, 'draft' => (bool) $missing, 'missing' => $missing,
            'no' => $q->contract_no ?: 'Д-'.preg_replace('/^КП-/u', '', $q->number),
            'date' => \Illuminate\Support\Carbon::parse($q->accepted_at ?: now())->timezone('Asia/Tashkent'),
            'seller' => \Illuminate\Support\Facades\DB::table('users')->where('id', $q->user_id)->value('name'),
        ];
    }

    public function html(string $kind, object $q): string
    {
        return view($kind === 'contract' ? 'sales.contract' : 'sales.invoice', $this->data($q) + ['assets' => QuotePdf::assets()])->render();
    }

    public function pdf(string $kind, object $q): string
    {
        return QuotePdf::convert($this->html($kind, $q));
    }

    /** Russian amount in words for the invoice: «один миллион двести тысяч сум». */
    public static function words(int $n): string
    {
        if ($n === 0) return 'ноль';
        $ones = [['', 'один', 'два', 'три', 'четыре', 'пять', 'шесть', 'семь', 'восемь', 'девять'], ['', 'одна', 'две', 'три', 'четыре', 'пять', 'шесть', 'семь', 'восемь', 'девять']];
        $teens = ['десять', 'одиннадцать', 'двенадцать', 'тринадцать', 'четырнадцать', 'пятнадцать', 'шестнадцать', 'семнадцать', 'восемнадцать', 'девятнадцать'];
        $tens = ['', '', 'двадцать', 'тридцать', 'сорок', 'пятьдесят', 'шестьдесят', 'семьдесят', 'восемьдесят', 'девяносто'];
        $hund = ['', 'сто', 'двести', 'триста', 'четыреста', 'пятьсот', 'шестьсот', 'семьсот', 'восемьсот', 'девятьсот'];
        $units = [[null, null, null, 0], ['тысяча', 'тысячи', 'тысяч', 1], ['миллион', 'миллиона', 'миллионов', 0], ['миллиард', 'миллиарда', 'миллиардов', 0]];
        $out = [];
        for ($i = 0; $n > 0 && $i < 4; $i++, $n = intdiv($n, 1000)) {
            $g = $n % 1000;
            if (! $g) continue;
            $w = [$hund[intdiv($g, 100)]];
            $t = $g % 100;
            if ($t >= 10 && $t < 20) $w[] = $teens[$t - 10];
            else { $w[] = $tens[intdiv($t, 10)]; $w[] = $ones[$units[$i][3]][$t % 10]; }
            if ($i > 0) {
                $last = $t % 10;
                $w[] = ($t >= 10 && $t < 20) || $last === 0 || $last >= 5 ? $units[$i][2] : ($last === 1 ? $units[$i][0] : $units[$i][1]);
            }
            array_unshift($out, implode(' ', array_filter($w)));
        }
        return implode(' ', $out);
    }
}
