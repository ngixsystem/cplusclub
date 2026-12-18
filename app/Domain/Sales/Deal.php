<?php

namespace App\Domain\Sales;

use App\Domain\Tickets\OpenTicket;
use App\Models\Club;
use Illuminate\Support\Facades\DB;

/**
 * A quote the client accepted becomes a deal:
 *  - the seller's commission is fixed from the quote's totals and the commission rates of that day;
 *  - the club appears in C+Club (or the existing club with the same name is used);
 *  - a «Внедрение» ticket carries the checklist of equipment and works from the quote;
 *  - the contract gets its number.
 * Taking the acceptance back voids an unpaid commission; the club and the ticket stay.
 */
final class Deal
{
    public function __construct(private OpenTicket $tickets) {}

    public static function commission(array $result, ?array $pct = null): array
    {
        $pct ??= Calculator::settings()['commission'];
        $t = $result['totals'] ?? [];
        $parts = [
            'works' => round(($t['once'] ?? 0) * ($pct['works'] ?? 0) / 100, 2),
            'equipment' => round(($t['equipment'] ?? 0) * ($pct['equipment'] ?? 0) / 100, 2),
            'monthly' => round(($t['monthly'] ?? 0) * ($pct['monthly'] ?? 0) / 100, 2),
        ];
        return $parts + ['pct' => $pct, 'total' => round(array_sum($parts), 2)];
    }

    public function accept(int $quoteId): object
    {
        return DB::transaction(function () use ($quoteId) {
            $q = DB::table('quotes')->where('id', $quoteId)->lockForUpdate()->first();
            $res = json_decode($q->result, true);
            $upd = ['status' => 'accepted', 'updated_at' => now()];
            if (! $q->accepted_at) $upd += ['accepted_at' => now(), 'commission' => json_encode(self::commission($res), JSON_UNESCAPED_UNICODE)];
            if (! $q->contract_no) $upd['contract_no'] = 'Д-'.preg_replace('/^КП-/u', '', $q->number);
            if (! $q->club_id) $upd['club_id'] = $this->club($q)->id;
            DB::table('quotes')->where('id', $q->id)->update($upd);
            $q = DB::table('quotes')->where('id', $q->id)->first();
            if (! $q->ticket_id) {
                $ticket = $this->tickets->execute(['club_id' => $q->club_id, 'category' => 'Внедрение', 'priority' => 'normal',
                    'description' => self::checklist($q, $res)], (int) $q->user_id);
                DB::table('quotes')->where('id', $q->id)->update(['ticket_id' => $ticket->id]);
            }
            DB::table('audit_logs')->insert(['actor_id' => $q->user_id, 'club_id' => $q->club_id, 'action' => 'sales.deal', 'subject' => (string) $q->id]);
            return DB::table('quotes')->where('id', $q->id)->first();
        });
    }

    /** Leaves «accepted»: an unpaid commission is voided. A paid one blocks the change. */
    public static function unaccept(object $q): void
    {
        if (! $q->accepted_at) return;
        abort_if($q->commission_paid_at, 422, 'Комиссия по этому КП уже выплачена — статус менять нельзя.');
        DB::table('quotes')->where('id', $q->id)->update(['accepted_at' => null, 'commission' => null]);
    }

    private function club(object $q): Club
    {
        $name = trim($q->client_name);
        $found = Club::whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        if ($found) return $found;
        $seller = DB::table('users')->where('id', $q->user_id)->value('name');
        return Club::create([
            'name' => $name,
            'address' => ($q->city === 'region' ? 'Ташкентская обл.' : 'Ташкент').' — уточнить адрес',
            'contacts' => trim(implode(', ', array_filter([$q->contact_name, $q->phone]))) ?: null,
            'notes' => "Клиент из {$q->number}, продавец {$seller}. {$q->pcs} ПК.",
        ]);
    }

    /** The rollout checklist: equipment to deliver, works to do, the service plan. */
    public static function checklist(object $q, array $res): string
    {
        $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
        $out = ["Внедрение по {$q->number}: {$q->client_name}, {$q->pcs} ПК.", ''];
        $eq = $res['equipment']['lines'] ?? [];
        if ($eq) {
            $out[] = 'Оборудование — поставить и установить:';
            foreach ($eq as $l) $out[] = '☐ '.trim(($l['brand'] ?? '') !== '—' ? ($l['brand'] ?? '').' '.$l['model'] : $l['model']).' — '.$qty($l['qty']).' шт';
            $out[] = '';
        }
        if ($res['lines'] ?? []) {
            $out[] = 'Работы:';
            foreach ($res['lines'] as $l) $out[] = '☐ '.$l['name'].' — '.$qty($l['qty']).' '.$l['unit'];
            $out[] = '';
        }
        if ($res['tariff'] ?? null) $out[] = "Обслуживание: тариф «{$res['tariff']['name']}», {$res['pcs']} ПК — подключить мониторинг и обновления.";
        $out[] = '☐ Подписать акт выполненных работ';
        return implode("\n", $out);
    }
}
