<?php

namespace App\Domain\Games;

use Illuminate\Support\Facades\Http;

/** The Steam / CS2 status as a PNG card for Telegram: rendered from HTML by Gotenberg's screenshot route. */
final class StatusCard
{
    public function html(array $payload): string
    {
        $asset = fn (string $f) => base64_encode((string) file_get_contents(resource_path('report/'.$f)));
        return view('status.card', ['p' => $payload, 'items' => SteamStatus::snapshot(), 'assets' => [
            'logo' => $asset('logo-dark.png'), 'font_latin' => $asset('geist-latin-wght-normal.woff2'), 'font_cyr' => $asset('geist-cyrillic-wght-normal.woff2'),
        ]])->render();
    }

    public function png(array $payload): string
    {
        $r = Http::connectTimeout(5)->timeout(60)
            ->attach('files', $this->html($payload), 'index.html', ['Content-Type' => 'text/html'])
            ->post(rtrim((string) config('services.gotenberg.url'), '/').'/forms/chromium/screenshot/html', [
                'width' => '960', 'height' => '540', 'format' => 'png', 'clip' => 'true',
            ]);
        if (! $r->successful() || substr($r->body(), 1, 3) !== 'PNG') throw new \RuntimeException('Снимок статуса не сформирован (Gotenberg HTTP '.$r->status().')');
        return $r->body();
    }
}
