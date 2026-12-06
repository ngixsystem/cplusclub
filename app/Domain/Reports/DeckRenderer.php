<?php

namespace App\Domain\Reports;

use Illuminate\Support\Facades\Http;

/**
 * Monthly deck → HTML (fonts and logo inlined, no external requests) → PDF via the internal
 * Gotenberg service (headless Chromium), 1280×720 px slides.
 */
final class DeckRenderer
{
    public function html(array $deck): string
    {
        $asset = fn (string $f) => base64_encode((string) file_get_contents(resource_path('report/'.$f)));
        return view('reports.deck', ['deck' => $deck, 'assets' => [
            'logo' => $asset('logo-dark.png'),
            'font_latin' => $asset('geist-latin-wght-normal.woff2'),
            'font_cyr' => $asset('geist-cyrillic-wght-normal.woff2'),
        ]])->render();
    }

    public function pdf(array $deck): string
    {
        $url = rtrim((string) config('services.gotenberg.url'), '/');
        $r = Http::connectTimeout(5)->timeout(90)
            ->attach('files', $this->html($deck), 'index.html', ['Content-Type' => 'text/html'])
            ->post($url.'/forms/chromium/convert/html', [
                'paperWidth' => '13.3333', 'paperHeight' => '7.5',
                'marginTop' => '0', 'marginBottom' => '0', 'marginLeft' => '0', 'marginRight' => '0',
                'printBackground' => 'true', 'preferCssPageSize' => 'true',
            ]);
        if (! $r->successful() || ! str_starts_with($r->body(), '%PDF')) {
            throw new \RuntimeException('PDF не сформирован (Gotenberg HTTP '.$r->status().')');
        }
        return $r->body();
    }

    public static function filename(array $deck): string
    {
        $club = preg_replace('/[^\p{L}\p{N}]+/u', '-', $deck['club']['name']);
        return trim($club, '-').'_отчёт_'.$deck['month'].'.pdf';
    }
}
