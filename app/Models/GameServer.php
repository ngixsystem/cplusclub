<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A club game server running the Steam auto-update script; it reports with a ccg_ token. */
class GameServer extends Model
{
    protected $hidden = ['token_hash'];
    protected $casts = ['last_seen_at' => 'datetime', 'revoked_at' => 'datetime', 'launchers' => 'array'];

    /** @return array{0: self, 1: string} the server and its plain token, shown once. */
    public static function issue(int $clubId, string $name): array
    {
        $token = 'ccg_'.Str::random(44);
        $s = new self();
        $s->club_id = $clubId; $s->name = $name;
        $s->token_hash = hash('sha256', $token); $s->token_hint = substr($token, -4);
        $s->save();
        return [$s, $token];
    }

    public static function findByToken(?string $token): ?self
    {
        if (! $token || ! str_starts_with($token, 'ccg_') || strlen($token) > 100) return null;
        return self::where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->first();
    }
}
