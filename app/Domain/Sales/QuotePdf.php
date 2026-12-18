<?php

namespace App\Domain\Sales;

use Illuminate\Support\Facades\Http;

/** Quote (КП) → HTML with inlined fonts and logo → A4 PDF via the internal Gotenberg service. */
final class QuotePdf
{
    public function html(array $q): string
    {
        $asset = fn (string $f) => base64_encode((string) file_get_contents(resource_path('report/'.$f)));
        return view('sales.quote', ['q' => $q, 'assets' => [
            'logo' => $asset('logo-dark.png'), 'font_latin' => $asset('geist-latin-wght-normal.woff2'), 'font_cyr' => $asset('geist-cyrillic-wght-normal.woff2'),
        ]])->render();
    }

    public function pdf(array $q): string
    {
        return self::convert($this->html($q));
    }

    public static function assets(): array
    {
        $asset = fn (string $f) => base64_encode((string) file_get_contents(resource_path('report/'.$f)));
        return ['logo' => $asset('logo-dark.png'),
            'font_latin' => $asset('geist-latin-wght-normal.woff2'), 'font_cyr' => $asset('geist-cyrillic-wght-normal.woff2')];
    }

    public static function convert(string $html): string
    {
        $r = Http::connectTimeout(5)->timeout(60)
            ->attach('files', $html, 'index.html', ['Content-Type' => 'text/html'])
            ->post(rtrim((string) config('services.gotenberg.url'), '/').'/forms/chromium/convert/html', [
                'paperWidth' => '8.27', 'paperHeight' => '11.69', 'marginTop' => '0', 'marginBottom' => '0', 'marginLeft' => '0', 'marginRight' => '0',
                'printBackground' => 'true', 'preferCssPageSize' => 'true',
            ]);
        if (! $r->successful() || ! str_starts_with($r->body(), '%PDF')) throw new \RuntimeException('PDF не сформирован (Gotenberg HTTP '.$r->status().')');
        return $r->body();
    }

    public static function usd(float $v): string
    {
        return '$'.number_format($v, fmod($v, 1) ? 2 : 0, ',', ' ');
    }

    public static function uzs(float $v): string
    {
        return number_format($v, 0, ',', ' ').' сум';
    }

    public static function qty(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', ' '), '0'), ',');
    }
}
