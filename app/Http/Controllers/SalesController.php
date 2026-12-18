<?php

namespace App\Http\Controllers;

use App\Domain\Sales\{Calculator, Deal, DealDocs, Equipment, PriceCatalog, QuotePdf, Rates};
use App\Domain\Telegram\PersonalLink;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * «Продажи»: the service calculator, quotes (КП) with a PDF and a client link, and the price list.
 * Sales staff, leads and owners sell; only owners edit prices.
 */
class SalesController extends Controller
{
    private function seller(Request $r): User
    {
        $u = $r->user();
        abort_unless($u->active && in_array($u->role, ['sales', 'owner', 'lead'], true), 403);
        return $u;
    }

    private function quote(Request $r, int $id): object
    {
        $u = $this->seller($r);
        $q = DB::table('quotes')->where('id', $id)->first();
        abort_unless($q && ($u->role !== 'sales' || (int) $q->user_id === $u->id), 404);
        return $q;
    }

    private static function catalog(): array
    {
        return DB::table('price_items')->where('active', true)->orderBy('sort')->get()->map(fn ($i) => [
            'code' => $i->code, 'category' => $i->category, 'name' => $i->name, 'unit' => $i->unit,
            'price_usd' => $i->price_usd !== null ? (float) $i->price_usd : null, 'price_uzs' => $i->price_uzs !== null ? (int) $i->price_uzs : null,
            'from' => (bool) $i->from_price, 'volume' => json_decode((string) $i->volume, true), 'free_with_tariff' => (bool) $i->free_with_tariff,
            'per_pc' => (bool) $i->per_pc, 'note' => $i->note,
        ])->all();
    }

    public function index(Request $r)
    {
        $this->seller($r);
        $edit = null;
        if ($id = (int) $r->query('quote')) {
            $q = $this->quote($r, $id);
            $edit = ['id' => $q->id, 'number' => $q->number, 'client_name' => $q->client_name, 'contact_name' => $q->contact_name, 'phone' => $q->phone,
                'comment' => $q->comment] + json_decode($q->input, true);
        }
        $set = Calculator::settings();
        return Inertia::render('Sales/Calculator', [
            'categories' => PriceCatalog::CATEGORIES, 'catalog' => self::catalog(), 'tariffs' => Calculator::tariffs(0),
            'rate' => Rates::current(), 'maxDiscount' => (float) $set['max_discount'], 'subscriberPct' => (float) $set['subscriber_pct'],
            'equipment' => self::equipmentCatalog(), 'kinds' => Equipment::KINDS, 'groups' => Equipment::GROUPS, 'sizes' => Equipment::SIZES,
            'edit' => $edit,
        ]);
    }

    private static function equipmentCatalog(): array
    {
        return DB::table('equipment_items')->where('active', true)->orderBy('sort')->get()->map(fn ($i) => ['code' => $i->code, 'kind' => $i->kind,
            'brand' => $i->brand, 'model' => $i->model, 'specs' => $i->specs, 'price_usd' => $i->price_usd !== null && (float) $i->price_usd > 0 ? (float) $i->price_usd : null])->all();
    }

    /** The ready-made build for N PCs (equipment, installation works, notes). */
    public function preset(Request $r)
    {
        $this->seller($r);
        $d = $r->validate(['pcs' => 'required|integer|min:1|max:5000', 'games' => 'nullable|integer|min:1|max:2000', 'future' => 'nullable|integer|min:1|max:5000']);
        return response()->json(Equipment::preset((int) $d['pcs'], isset($d['games']) ? (int) $d['games'] : null, isset($d['future']) ? (int) $d['future'] : null));
    }

    private static function rules(): array
    {
        return [
            'equipment' => 'nullable|array', 'equipment.size' => 'nullable|integer|min:1|max:5000', 'equipment.servers' => 'nullable|integer|min:1|max:20',
            'equipment.lines' => 'nullable|array|max:100', 'equipment.lines.*.code' => 'required|string|max:40', 'equipment.lines.*.qty' => 'required|integer|min:0|max:10000',
            'equipment.lines.*.group' => 'nullable|in:server,network,power',
            'pcs' => 'required|integer|min:0|max:5000', 'city' => 'nullable|in:tashkent,region', 'tariff' => 'nullable|string|max:30',
            'lines' => 'nullable|array|max:200', 'lines.*.code' => 'required|string|max:40', 'lines.*.qty' => 'required|numeric|min:0|max:100000',
            'discount' => 'nullable|numeric|min:0|max:100', 'discount_scope' => 'nullable|in:once,all', 'currency' => 'nullable|in:usd,uzs',
        ];
    }

    public function preview(Request $r, Calculator $calc)
    {
        $this->seller($r);
        return response()->json($calc->price($r->validate(self::rules())));
    }

    public function store(Request $r, Calculator $calc)
    {
        $u = $this->seller($r);
        $d = $r->validate(self::rules() + [
            'client_name' => 'required|string|max:160', 'contact_name' => 'nullable|string|max:120', 'phone' => 'nullable|string|max:40',
            'comment' => 'nullable|string|max:1000', 'quote_id' => 'nullable|integer',
        ], ['client_name.required' => 'Укажите название клуба или клиента.']);
        $max = (float) Calculator::settings()['max_discount'];
        abort_if(($d['discount'] ?? 0) > $max, 422, "Скидка больше {$max}% не разрешена.");
        $input = collect($d)->only(['pcs', 'city', 'tariff', 'lines', 'discount', 'discount_scope', 'equipment', 'currency'])->all();
        $res = $calc->price($input);
        abort_if(! $res['lines'] && ! $res['tariff'] && ! $res['equipment']['lines'], 422, 'Добавьте тариф, услугу или оборудование.');
        $row = ['client_name' => trim($d['client_name']), 'contact_name' => $d['contact_name'] ?? null, 'phone' => $d['phone'] ?? null,
            'city' => $res['city'], 'pcs' => $res['pcs'], 'tariff_code' => $res['tariff']['code'] ?? null, 'discount_pct' => $res['discount'],
            'discount_scope' => $res['discount_scope'], 'comment' => $d['comment'] ?? null,
            'input' => json_encode($input, JSON_UNESCAPED_UNICODE), 'result' => json_encode($res, JSON_UNESCAPED_UNICODE),
            'rate' => $res['rate'], 'monthly_usd' => $res['totals']['monthly'], 'once_usd' => $res['totals']['once'],
            'valid_until' => now()->addDays((int) Calculator::settings()['validity_days'])->toDateString(), 'updated_at' => now()];
        if (! empty($d['quote_id'])) {
            $q = $this->quote($r, (int) $d['quote_id']);
            Deal::unaccept($q);                                  // a changed quote has to be accepted again
            DB::table('quotes')->where('id', $q->id)->update($row + ['status' => 'sent', 'answered_at' => null, 'client_answer' => null]);
            $id = $q->id;
            $action = 'sales.quote_update';
        } else {
            $id = DB::transaction(function () use ($row, $u) {
                $id = DB::table('quotes')->insertGetId($row + ['user_id' => $u->id, 'number' => 'tmp-'.Str::random(10),
                    'public_token' => Str::random(40), 'created_at' => now()]);
                DB::table('quotes')->where('id', $id)->update(['number' => 'КП-'.now()->format('y').'-'.str_pad((string) $id, 4, '0', STR_PAD_LEFT)]);
                return $id;
            });
            $action = 'sales.quote_create';
        }
        DB::table('audit_logs')->insert(['actor_id' => $u->id, 'action' => $action, 'subject' => (string) $id]);
        return redirect('/sales/quotes/'.$id)->with('success', 'КП сохранено. Отправьте клиенту ссылку или PDF.');
    }

    public function quotes(Request $r)
    {
        $u = $this->seller($r);
        $q = DB::table('quotes')->leftJoin('users', 'users.id', '=', 'quotes.user_id')
            ->select('quotes.id', 'number', 'client_name', 'pcs', 'tariff_code', 'monthly_usd', 'once_usd', 'status', 'valid_until', 'quotes.created_at', 'users.name as seller')
            ->orderByDesc('quotes.id');
        if ($u->role === 'sales') $q->where('quotes.user_id', $u->id);
        $rows = $q->limit(500)->get();
        return Inertia::render('Sales/Quotes', ['quotes' => $rows, 'all' => $u->role !== 'sales',
            'stats' => [
                'count' => $rows->count(), 'accepted' => $rows->where('status', 'accepted')->count(),
                'monthly' => round($rows->where('status', 'accepted')->sum('monthly_usd'), 2), 'once' => round($rows->where('status', 'accepted')->sum('once_usd'), 2),
            ]]);
    }

    public function show(Request $r, int $id)
    {
        $q = $this->quote($r, $id);
        $u = $r->user();
        $company = Calculator::settings()['company'];
        return Inertia::render('Sales/Quote', ['quote' => self::present($q) + ['link' => self::link($q), 'seller' => DB::table('users')->where('id', $q->user_id)->value('name')],
            'deal' => [
                'accepted_at' => $q->accepted_at, 'contract_no' => $q->contract_no, 'commission' => json_decode((string) $q->commission, true),
                'commission_paid_at' => $q->commission_paid_at, 'club_id' => $q->club_id, 'ticket_id' => $q->ticket_id,
                'client_req' => json_decode((string) $q->client_req, true) ?: (object) [],
                'company_ready' => DealDocs::companyReady($company), 'can_pay' => $u->role === 'owner', 'can_open' => $u->role !== 'sales',
                'estimate' => Deal::commission(json_decode($q->result, true)),
            ]]);
    }

    public function status(Request $r, int $id)
    {
        $q = $this->quote($r, $id);
        $d = $r->validate(['status' => 'required|in:sent,accepted,lost']);
        if ($d['status'] === 'accepted') {
            app(Deal::class)->accept($q->id);
            return back()->with('success', 'Сделка оформлена: комиссия начислена, клуб и заявка на внедрение созданы.');
        }
        Deal::unaccept($q);
        DB::table('quotes')->where('id', $q->id)->update(['status' => $d['status'], 'updated_at' => now()]);
        return back()->with('success', 'Статус обновлён.');
    }

    public function pdf(Request $r, int $id, QuotePdf $pdf)
    {
        $q = $this->quote($r, $id);
        return $this->pdfResponse($q, $pdf);
    }

    private function pdfResponse(object $q, QuotePdf $pdf)
    {
        try { $body = $pdf->pdf(self::present($q) + ['seller' => DB::table('users')->where('id', $q->user_id)->value('name')]); }
        catch (\Throwable $e) { report($e); return back()->with('error', 'PDF не сформирован, попробуйте ещё раз.'); }
        return response($body, 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"quote.pdf\"; filename*=UTF-8''".rawurlencode($q->number.' '.$q->client_name.'.pdf')]);
    }

    /* ---------- client link (no login) ---------- */

    private static function link(object $q): string
    {
        return rtrim((string) config('app.url'), '/').'/q/'.$q->public_token;
    }

    private static function byToken(string $token): object
    {
        abort_unless(strlen($token) === 40, 404);
        $q = DB::table('quotes')->where('public_token', $token)->first();
        abort_unless($q, 404);
        return $q;
    }

    public function publicShow(string $token)
    {
        $q = self::byToken($token);
        if (! $q->viewed_at) DB::table('quotes')->where('id', $q->id)->update(['viewed_at' => now(), 'status' => $q->status === 'sent' ? 'viewed' : $q->status]);
        $seller = DB::table('users')->where('id', $q->user_id)->first(['name', 'email']);
        return Inertia::render('Sales/PublicQuote', ['quote' => self::present($q) + ['token' => $token, 'seller' => $seller?->name]]);
    }

    public function publicPdf(string $token, QuotePdf $pdf)
    {
        return $this->pdfResponse(self::byToken($token), $pdf);
    }

    public function publicAnswer(Request $r, string $token, PersonalLink $tg)
    {
        $q = self::byToken($token);
        $d = $r->validate(['answer' => 'required|in:accepted,questions', 'text' => 'nullable|string|max:1000', 'name' => 'nullable|string|max:120']);
        abort_if(in_array($q->status, ['accepted', 'lost'], true), 422, 'По этому предложению уже есть решение.');
        DB::table('quotes')->where('id', $q->id)->update(['status' => $d['answer'], 'answered_at' => now(), 'updated_at' => now(),
            'client_answer' => trim(($d['name'] ?? '') ? $d['name'].': ' : '').($d['text'] ?? '')]);
        if ($d['answer'] === 'accepted') {
            try { app(Deal::class)->accept($q->id); } catch (\Throwable $e) { report($e); }   // the client's answer is kept either way
        }
        // The seller and the owners hear about it in their personal Telegram (if linked).
        $msg = ($d['answer'] === 'accepted' ? "✅ Клиент согласен с КП {$q->number}" : "❓ У клиента вопросы по КП {$q->number}")
            ."\n{$q->client_name} · \${$q->monthly_usd}/мес · \${$q->once_usd} разово"
            .(! empty($d['text']) ? "\n«".mb_substr($d['text'], 0, 400).'»' : '')
            ."\n".rtrim((string) config('app.url'), '/').'/sales/quotes/'.$q->id;
        $to = User::where('active', true)->where(fn ($w) => $w->where('id', $q->user_id)->orWhere('role', 'owner'))->get();
        foreach ($to as $u) { try { $tg->send($u, $msg); } catch (\Throwable $e) { report($e); } }
        return back()->with('success', $d['answer'] === 'accepted' ? 'Спасибо! Менеджер свяжется с вами, чтобы согласовать договор и сроки.' : 'Спасибо! Менеджер свяжется с вами и ответит на вопросы.');
    }

    /** Snapshot of a quote for the pages and the PDF (prices as they were when the quote was made). */
    public static function present(object $q): array
    {
        return ['id' => $q->id, 'number' => $q->number, 'client_name' => $q->client_name, 'contact_name' => $q->contact_name, 'phone' => $q->phone,
            'comment' => $q->comment, 'status' => $q->status, 'created_at' => \Illuminate\Support\Carbon::parse($q->created_at)->toIso8601String(),
            'valid_until' => (string) $q->valid_until, 'viewed_at' => $q->viewed_at, 'answered_at' => $q->answered_at, 'client_answer' => $q->client_answer,
            'result' => json_decode($q->result, true), 'terms' => Calculator::settings()['terms'], 'categories' => PriceCatalog::CATEGORIES];
    }

    /* ---------- deal: client requisites, contract, invoice, commission ---------- */

    public function clientReq(Request $r, int $id)
    {
        $q = $this->quote($r, $id);
        $d = $r->validate(['legal_name' => 'required|string|max:200', 'inn' => 'nullable|string|max:20', 'address' => 'nullable|string|max:300',
            'bank' => 'nullable|string|max:200', 'mfo' => 'nullable|string|max:10', 'account' => 'nullable|string|max:30',
            'director' => 'nullable|string|max:120', 'basis' => 'nullable|string|max:120'],
            ['legal_name.required' => 'Укажите юридическое название клиента.']);
        DB::table('quotes')->where('id', $q->id)->update(['client_req' => json_encode(array_map(fn ($v) => is_string($v) ? trim($v) : $v, $d), JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        return back()->with('success', 'Реквизиты клиента сохранены.');
    }

    public function document(Request $r, int $id, string $kind, DealDocs $docs)
    {
        $q = $this->quote($r, $id);
        try { $body = $docs->pdf($kind, $q); }
        catch (\Throwable $e) { report($e); return back()->with('error', 'Документ не сформирован, попробуйте ещё раз.'); }
        $name = ($kind === 'contract' ? 'Договор ' : 'Счёт ').($q->contract_no ?: $q->number).' '.$q->client_name.'.pdf';
        return response($body, 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$kind}.pdf\"; filename*=UTF-8''".rawurlencode($name)]);
    }

    public function earnings(Request $r)
    {
        $u = $this->seller($r);
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $r->query('month')) ? $r->query('month') : now()->format('Y-m');
        $from = \Illuminate\Support\Carbon::parse($month.'-01')->startOfMonth();
        $mine = $u->role === 'sales';
        $base = DB::table('quotes')->leftJoin('users', 'users.id', '=', 'quotes.user_id')->when($mine, fn ($w) => $w->where('quotes.user_id', $u->id));
        $deals = (clone $base)->whereNotNull('accepted_at')->whereBetween('accepted_at', [$from, $from->copy()->endOfMonth()])
            ->orderByDesc('accepted_at')->get(['quotes.id', 'number', 'client_name', 'pcs', 'once_usd', 'monthly_usd', 'result', 'accepted_at', 'commission', 'commission_paid_at', 'users.name as seller', 'quotes.user_id'])
            ->map(function ($q) {
                $c = json_decode((string) $q->commission, true) ?? ['total' => 0];
                $eq = (float) (json_decode($q->result, true)['totals']['equipment'] ?? 0);
                return ['id' => $q->id, 'number' => $q->number, 'client_name' => $q->client_name, 'pcs' => $q->pcs, 'seller' => $q->seller, 'user_id' => $q->user_id,
                    'once' => (float) $q->once_usd, 'equipment' => $eq, 'monthly' => (float) $q->monthly_usd, 'accepted_at' => $q->accepted_at,
                    'commission' => $c, 'paid_at' => $q->commission_paid_at];
            });
        // Open quotes: what the seller could earn if they are accepted at today's rates.
        $open = (clone $base)->whereIn('status', ['sent', 'viewed', 'questions'])->whereDate('valid_until', '>=', now()->subDays(30))
            ->get(['quotes.id', 'number', 'client_name', 'status', 'result', 'users.name as seller'])
            ->map(fn ($q) => ['id' => $q->id, 'number' => $q->number, 'client_name' => $q->client_name, 'status' => $q->status, 'seller' => $q->seller,
                'commission' => Deal::commission(json_decode($q->result, true))['total']]);
        $sellers = $mine ? [] : $deals->groupBy('user_id')->map(fn ($g) => ['seller' => $g->first()['seller'], 'deals' => $g->count(),
            'total' => round($g->sum('commission.total'), 2), 'unpaid' => round($g->whereNull('paid_at')->sum('commission.total'), 2)])->values();
        return Inertia::render('Sales/Earnings', [
            'month' => $month, 'all' => ! $mine, 'canPay' => $u->role === 'owner', 'pct' => Calculator::settings()['commission'],
            'deals' => $deals->values(), 'open' => $open->sortByDesc('commission')->values()->take(30), 'sellers' => $sellers,
            'totals' => ['earned' => round($deals->sum('commission.total'), 2), 'paid' => round($deals->whereNotNull('paid_at')->sum('commission.total'), 2),
                'unpaid' => round($deals->whereNull('paid_at')->sum('commission.total'), 2), 'pipeline' => round($open->sum('commission'), 2), 'count' => $deals->count()],
        ]);
    }

    public function markPaid(Request $r, int $id)
    {
        $u = $this->owner($r);
        $q = DB::table('quotes')->where('id', $id)->first();
        abort_unless($q && $q->accepted_at, 404);
        $paid = $r->boolean('paid');
        DB::table('quotes')->where('id', $id)->update(['commission_paid_at' => $paid ? now() : null]);
        DB::table('audit_logs')->insert(['actor_id' => $u->id, 'action' => $paid ? 'sales.commission_paid' : 'sales.commission_unpaid', 'subject' => (string) $id]);
        return back()->with('success', $paid ? 'Комиссия отмечена выплаченной.' : 'Отметка о выплате снята.');
    }

    /* ---------- price list (owners) ---------- */

    private function owner(Request $r): User
    {
        $u = $r->user();
        abort_unless($u->active && $u->role === 'owner', 403);
        return $u;
    }

    public function prices(Request $r)
    {
        $this->owner($r);
        return Inertia::render('Sales/Prices', [
            'categories' => PriceCatalog::CATEGORIES,
            'items' => DB::table('price_items')->orderBy('sort')->get()->map(fn ($i) => (array) $i + ['volume' => json_decode((string) $i->volume, true)])->map(function ($i) { unset($i['created_at']); return $i; }),
            'tariffs' => DB::table('sales_tariffs')->orderBy('sort')->get()->map(fn ($t) => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'base_usd' => (float) $t->base_usd,
                'per_pc_usd' => (float) $t->per_pc_usd, 'features' => json_decode($t->features, true), 'active' => (bool) $t->active]),
            'settings' => Calculator::settings(), 'rate' => Rates::current(),
            'equipment' => DB::table('equipment_items')->orderBy('sort')->get()->map(fn ($i) => ['id' => $i->id, 'code' => $i->code, 'kind' => $i->kind, 'brand' => $i->brand,
                'model' => $i->model, 'specs' => $i->specs, 'price_usd' => $i->price_usd !== null ? (float) $i->price_usd : null, 'active' => (bool) $i->active]),
            'kinds' => Equipment::KINDS,
            'history' => DB::table('price_changes')->leftJoin('users', 'users.id', '=', 'price_changes.user_id')->orderByDesc('price_changes.id')->limit(30)
                ->get(['price_changes.subject', 'price_changes.before', 'price_changes.after', 'price_changes.created_at', 'users.name']),
        ]);
    }

    public function saveItem(Request $r, ?int $id = null)
    {
        $u = $this->owner($r);
        $d = $r->validate([
            'category' => 'required|in:'.implode(',', array_keys(PriceCatalog::CATEGORIES)), 'name' => 'required|string|max:200', 'unit' => 'required|string|max:40',
            'price_usd' => 'nullable|required_without:price_uzs|numeric|min:0|max:1000000', 'price_uzs' => 'nullable|required_without:price_usd|integer|min:0|max:10000000000',
            'from_price' => 'boolean', 'discountable' => 'boolean', 'free_with_tariff' => 'boolean', 'per_pc' => 'boolean', 'active' => 'boolean',
            'note' => 'nullable|string|max:300',
            'volume' => 'nullable|array|max:5', 'volume.*.min' => 'required|integer|min:2', 'volume.*.pct' => 'nullable|numeric|min:0|max:90', 'volume.*.uzs' => 'nullable|integer|min:0',
        ]);
        if (! empty($d['price_usd'])) $d['price_uzs'] = null;
        $d['volume'] = ! empty($d['volume']) ? json_encode(array_values(collect($d['volume'])->sortBy('min')->map(fn ($v) => array_filter($v, fn ($x) => $x !== null))->all())) : null;
        $before = $id ? DB::table('price_items')->where('id', $id)->first() : null;
        if ($id) {
            abort_unless($before, 404);
            DB::table('price_items')->where('id', $id)->update($d + ['updated_at' => now()]);
        } else {
            $id = DB::table('price_items')->insertGetId($d + ['code' => 'x_'.Str::lower(Str::random(8)),
                'sort' => (int) DB::table('price_items')->where('category', $d['category'])->max('sort') + 5, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('price_changes')->insert(['user_id' => $u->id, 'subject' => 'Услуга: '.mb_substr($d['name'], 0, 50),
            'before' => $before ? json_encode(['price_usd' => $before->price_usd, 'price_uzs' => $before->price_uzs, 'active' => $before->active], JSON_UNESCAPED_UNICODE) : null,
            'after' => json_encode(['price_usd' => $d['price_usd'], 'price_uzs' => $d['price_uzs'], 'active' => $d['active'] ?? true], JSON_UNESCAPED_UNICODE)]);
        return back()->with('success', 'Прайс сохранён. Уже выданные КП не меняются.');
    }

    public function saveEquipment(Request $r, ?int $id = null)
    {
        $u = $this->owner($r);
        $d = $r->validate(['kind' => 'required|in:'.implode(',', array_keys(Equipment::KINDS)), 'brand' => 'required|string|max:60', 'model' => 'required|string|max:120',
            'specs' => 'nullable|string|max:300', 'price_usd' => 'nullable|numeric|min:0|max:1000000', 'active' => 'boolean']);
        $before = $id ? DB::table('equipment_items')->where('id', $id)->first() : null;
        if ($id) {
            abort_unless($before, 404);
            DB::table('equipment_items')->where('id', $id)->update($d + ['updated_at' => now()]);
        } else {
            DB::table('equipment_items')->insert($d + ['code' => 'eq_'.Str::lower(Str::random(8)), 'sort' => (int) DB::table('equipment_items')->where('kind', $d['kind'])->max('sort') + 5,
                'created_at' => now(), 'updated_at' => now()]);
        }
        if (! $before || (string) $before->price_usd !== (string) ($d['price_usd'] ?? null) || ! $before->active !== ! ($d['active'] ?? true)) {
            DB::table('price_changes')->insert(['user_id' => $u->id, 'subject' => 'Оборудование: '.mb_substr($d['brand'].' '.$d['model'], 0, 45),
                'before' => $before ? json_encode(['price_usd' => $before->price_usd]) : null, 'after' => json_encode(['price_usd' => $d['price_usd'] ?? null])]);
        }
        return back()->with('success', 'Оборудование сохранено.');
    }

    public function saveTariff(Request $r, int $id)
    {
        $u = $this->owner($r);
        $d = $r->validate(['name' => 'required|string|max:80', 'base_usd' => 'required|numeric|min:0|max:100000', 'per_pc_usd' => 'required|numeric|min:0|max:10000',
            'features' => 'array|max:30', 'features.*' => 'string|max:200', 'active' => 'boolean']);
        $before = DB::table('sales_tariffs')->where('id', $id)->first();
        abort_unless($before, 404);
        DB::table('sales_tariffs')->where('id', $id)->update(['features' => json_encode(array_values(array_filter($d['features'] ?? [], 'trim')), JSON_UNESCAPED_UNICODE)] + $d + ['updated_at' => now()]);
        DB::table('price_changes')->insert(['user_id' => $u->id, 'subject' => 'Тариф: '.$d['name'],
            'before' => json_encode(['base_usd' => $before->base_usd, 'per_pc_usd' => $before->per_pc_usd]), 'after' => json_encode(['base_usd' => $d['base_usd'], 'per_pc_usd' => $d['per_pc_usd']])]);
        return back()->with('success', 'Тариф сохранён.');
    }

    public function saveSettings(Request $r)
    {
        $u = $this->owner($r);
        $d = $r->validate(['max_discount' => 'required|numeric|min:0|max:90', 'subscriber_pct' => 'required|numeric|min:0|max:90',
            'validity_days' => 'required|integer|min:1|max:90', 'visit_credit_usd' => 'required|numeric|min:0|max:100000',
            'net_project_free_points' => 'required|integer|min:1|max:10000', 'terms' => 'array|max:20', 'terms.*' => 'string|max:300']);
        $d['terms'] = array_values(array_filter($d['terms'] ?? [], 'trim'));
        foreach ($d as $k => $v) DB::table('sales_settings')->upsert([['key' => $k, 'value' => json_encode($v, JSON_UNESCAPED_UNICODE)]], ['key'], ['value']);
        DB::table('price_changes')->insert(['user_id' => $u->id, 'subject' => 'Условия продаж', 'after' => json_encode($d, JSON_UNESCAPED_UNICODE)]);
        return back()->with('success', 'Условия сохранены.');
    }

    public function saveCompany(Request $r)
    {
        $u = $this->owner($r);
        $d = $r->validate([
            'commission.works' => 'required|numeric|min:0|max:100', 'commission.equipment' => 'required|numeric|min:0|max:100', 'commission.monthly' => 'required|numeric|min:0|max:300',
            'company.name' => 'nullable|string|max:200', 'company.inn' => 'nullable|string|max:20', 'company.address' => 'nullable|string|max:300',
            'company.bank' => 'nullable|string|max:200', 'company.mfo' => 'nullable|string|max:10', 'company.account' => 'nullable|string|max:30',
            'company.director' => 'nullable|string|max:120', 'company.phone' => 'nullable|string|max:60', 'company.vat_pct' => 'required|numeric|min:0|max:30',
            'payment.equipment_advance' => 'required|integer|min:0|max:100', 'payment.works_advance' => 'required|integer|min:0|max:100',
            'payment.rest_days' => 'required|integer|min:0|max:60', 'payment.monthly_day' => 'required|integer|min:1|max:28', 'payment.warranty_days' => 'required|integer|min:0|max:730',
        ]);
        foreach (['commission', 'company', 'payment'] as $k) {
            $v = array_map(fn ($x) => is_string($x) ? trim($x) : $x, $d[$k]);
            DB::table('sales_settings')->upsert([['key' => $k, 'value' => json_encode($v, JSON_UNESCAPED_UNICODE)]], ['key'], ['value']);
        }
        DB::table('price_changes')->insert(['user_id' => $u->id, 'subject' => 'Комиссия, реквизиты и оплата', 'after' => json_encode($d, JSON_UNESCAPED_UNICODE)]);
        return back()->with('success', 'Сохранено.');
    }

    public function refreshRate(Request $r)
    {
        $this->owner($r);
        return Rates::fetch() ? back()->with('success', 'Курс ЦБ обновлён.') : back()->with('error', 'Сайт ЦБ не ответил. Остался последний известный курс.');
    }
}
