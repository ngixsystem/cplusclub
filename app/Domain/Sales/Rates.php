<?php

namespace App\Domain\Sales;

use Illuminate\Support\Facades\{DB, Http};

/** USD → UZS rate of the Central Bank of Uzbekistan, fetched daily; the last known rate is used otherwise. */
final class Rates
{
    public const URL = 'https://cbu.uz/ru/arkhiv-kursov-valyut/json/USD/';

    /** @return array{rate: float, date: string, source: string} */
    public static function current(): array
    {
        $r = DB::table('exchange_rates')->orderByDesc('date')->first();
        return $r ? ['rate' => (float) $r->usd, 'date' => (string) $r->date, 'source' => $r->source] : ['rate' => 12100.0, 'date' => now()->toDateString(), 'source' => 'manual'];
    }

    public static function fetch(): ?float
    {
        try {
            $res = Http::connectTimeout(5)->timeout(15)->acceptJson()->get(self::URL);
            $row = collect($res->json() ?? [])->firstWhere('Ccy', 'USD');
            $rate = $row ? (float) str_replace(',', '.', (string) $row['Rate']) : 0;
            if ($rate < 1000 || $rate > 100000) return null;           // sanity check
            $date = isset($row['Date']) && preg_match('/^(\d\d)\.(\d\d)\.(\d{4})$/', $row['Date'], $m) ? "$m[3]-$m[2]-$m[1]" : now()->toDateString();
            DB::table('exchange_rates')->upsert([['date' => $date, 'usd' => $rate, 'source' => 'cbu', 'fetched_at' => now()]], ['date'], ['usd', 'source', 'fetched_at']);
            return $rate;
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }
}
