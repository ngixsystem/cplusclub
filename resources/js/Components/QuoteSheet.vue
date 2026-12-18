<script setup lang="ts">
import { computed, ref } from 'vue';
import { Check, Sparkles } from 'lucide-vue-next';
import { type Quote, usd as fmtUsd, uzs } from '../Pages/Sales/status';

/** A quote (КП) as the client sees it: shared by the seller's page and the public link. */
const props = defineProps<{ quote: Quote }>();
const r = computed(() => props.quote.result);
const t = computed(() => r.value.totals);
/* Sums are kept in USD; the client (or seller) can view them in sum at the quote's CBU rate. */
const cur = ref<'usd' | 'uzs'>(r.value.currency === 'uzs' ? 'uzs' : 'usd');
const toUzs = (v: number) => Math.round(v * r.value.rate / 1000) * 1000;
const usd = (v: number) => cur.value === 'uzs' ? uzs(toUzs(v)) : fmtUsd(v);
const alt = (v: number) => cur.value === 'uzs' ? fmtUsd(v) : uzs(toUzs(v));
const groups = computed(() => {
  const out: { key: string; title: string; lines: Quote['result']['lines'] }[] = [];
  for (const l of r.value.lines) {
    let g = out.find(x => x.key === l.category);
    if (!g) { g = { key: l.category, title: props.quote.categories[l.category] ?? l.category, lines: [] }; out.push(g); }
    g.lines.push(l);
  }
  return out;
});
const eq = computed(() => r.value.equipment ?? null);
const eqGroups = computed(() => {
  const titles: Record<string, string> = { server: 'Сервер', network: 'Сеть', power: 'Стойка и питание' };
  const out: { key: string; title: string; lines: NonNullable<Quote['result']['equipment']>['lines'] }[] = [];
  for (const l of eq.value?.lines ?? []) {
    let g = out.find(x => x.key === l.group);
    if (!g) { g = { key: l.group, title: titles[l.group] ?? l.group, lines: [] }; out.push(g); }
    g.lines.push(l);
  }
  return out;
});
const price = (l: Quote['result']['lines'][number]) => (l.from ? 'от ' : '') + (l.currency === 'uzs' ? uzs(l.unit_price) : usd(l.unit_price));
const d = (s: string) => new Date(s).toLocaleDateString('ru-RU', { day: 'numeric', month: 'long', year: 'numeric' });
</script>

<template>
  <article class="sheet">
    <header class="s-head">
      <div><span class="kicker">Коммерческое предложение</span><h1>{{ quote.client_name }}</h1>
        <p>{{ r.pcs }} ПК · {{ r.city === 'region' ? 'Ташкентская область' : 'Ташкент' }}<template v-if="quote.contact_name"> · {{ quote.contact_name }}</template></p></div>
      <div class="s-meta"><div class="cur" role="group" aria-label="Валюта"><button type="button" :class="{ on: cur === 'usd' }" :aria-pressed="cur === 'usd'" @click="cur = 'usd'">USD</button><button type="button" :class="{ on: cur === 'uzs' }" :aria-pressed="cur === 'uzs'" @click="cur = 'uzs'">Сум</button></div><b>{{ quote.number }}</b><span>от {{ d(quote.created_at) }}</span><span>действует до {{ d(quote.valid_until) }}</span></div>
    </header>

    <section v-if="eq && eq.lines.length" class="s-works">
      <h2>Оборудование<template v-if="eq.size"> · сборка на {{ eq.size }} ПК</template></h2>
      <div v-for="g in eqGroups" :key="g.key" class="s-grp">
        <h3>{{ g.title }}<template v-if="g.key === 'server' && (eq.servers ?? 1) > 1"> × {{ eq.servers }}</template></h3>
        <div v-for="l in g.lines" :key="g.key + l.code" class="s-line">
          <div class="sl-name">{{ l.brand !== '—' ? l.brand + ' ' : '' }}{{ l.model }}<small v-if="l.specs">{{ l.specs }}</small></div>
          <div class="sl-qty">{{ l.qty }} шт<template v-if="l.unit_price"> × {{ usd(l.unit_price) }}</template></div>
          <div class="sl-sum"><template v-if="l.sum_usd !== null">{{ usd(l.sum_usd) }}</template><span v-else class="ask">по запросу</span></div>
        </div>
      </div>
    </section>

    <section v-if="r.lines.length" class="s-works">
      <h2>Работы и услуги</h2>
      <div v-for="g in groups" :key="g.key" class="s-grp">
        <h3>{{ g.title }}</h3>
        <div v-for="l in g.lines" :key="l.code" class="s-line">
          <div class="sl-name">{{ l.name }}
            <small v-if="l.free" class="ok">Бесплатно — {{ l.free }}</small>
            <small v-for="n in l.notes" :key="n">{{ n }}</small>
          </div>
          <div class="sl-qty">{{ l.qty.toLocaleString('ru-RU') }} {{ l.unit }} × {{ price(l) }}</div>
          <div class="sl-sum"><span v-if="l.free" class="ok">0</span><template v-else><s v-if="l.sub_off">{{ usd(l.list_usd) }}</s>{{ usd(l.sum_usd) }}</template></div>
        </div>
      </div>
      <div v-if="t.once_benefits" class="s-line off"><div class="sl-name">{{ r.subscriber_pct ? `Скидка ${r.subscriber_pct}% клиентам на тарифе и бесплатные позиции` : 'Бесплатные позиции' }}</div><div></div><div class="sl-sum">−{{ usd(t.once_benefits) }}</div></div>
      <div v-if="t.once_seller_off" class="s-line off"><div class="sl-name">Скидка {{ r.discount }}%</div><div></div><div class="sl-sum">−{{ usd(t.once_seller_off) }}</div></div>
    </section>

    <section v-if="r.tariff" class="s-tariff">
      <div class="st-price"><span>Абонентское обслуживание · «{{ r.tariff.name }}»</span><b>{{ usd(t.monthly) }}<small>/мес</small></b>
        <em>≈ {{ alt(t.monthly) }} · {{ usd(r.tariff.base_usd) }} за клуб + {{ usd(r.tariff.per_pc_usd) }} × {{ r.pcs }} ПК</em>
        <em v-if="t.monthly_off" class="ok">скидка {{ r.discount }}%: −{{ usd(t.monthly_off) }}</em></div>
      <ul><li v-for="f in r.tariff.features" :key="f"><Check aria-hidden="true" />{{ f }}</li></ul>
    </section>

    <section class="s-totals" :class="{ uzs: cur === 'uzs' }">
      <div v-if="eq && eq.lines.length"><span>Оборудование</span><b>{{ usd(t.equipment ?? 0) }}</b><small>≈ {{ alt(t.equipment ?? 0) }}<template v-if="t.equipment_missing"> · {{ t.equipment_missing }} поз. по запросу</template></small></div>
      <div v-if="r.lines.length"><span>Работы{{ t.has_from ? ', от' : '' }}</span><b>{{ usd(t.once) }}</b><small>≈ {{ alt(t.once) }}</small></div>
      <div v-if="r.tariff"><span>Каждый месяц</span><b>{{ usd(t.monthly) }}</b><small>≈ {{ alt(t.monthly) }}</small></div>
      <div class="first"><span>Первый платёж</span><b>{{ usd(t.first) }}</b><small>≈ {{ alt(t.first) }}</small></div>
    </section>
    <p v-if="t.saved > 0" class="s-saved"><Sparkles aria-hidden="true" />Ваша выгода по предложению — {{ usd(t.saved) }}</p>
    <p v-if="quote.comment" class="s-comment">{{ quote.comment }}</p>

    <section class="s-terms"><h2>Условия</h2><ul><li v-for="x in quote.terms" :key="x">{{ x }}</li><li v-if="t.has_from">Позиции «от» уточняются после осмотра на месте.</li>
      <li>Суммы в сумах — по курсу ЦБ {{ r.rate.toLocaleString('ru-RU') }} сум за $1 на дату предложения.</li></ul></section>
  </article>
</template>

<style scoped>
.sheet { background:var(--surface); border:1px solid var(--border); border-radius:20px; overflow:hidden }
.s-head { display:flex; justify-content:space-between; gap:16px; flex-wrap:wrap; padding:26px 28px; background:#09090b; color:#fafafa }
.kicker { font-size:12px; text-transform:uppercase; letter-spacing:.08em; color:#c2f603; font-weight:700 }
.cur { display:inline-flex; align-self:flex-end; padding:2px; border-radius:9px; background:rgba(255,255,255,.08); margin-bottom:6px }
.cur button { min-height:0; padding:4px 10px; border:0; border-radius:7px; background:transparent; color:#a1a1aa; font-size:12px; font-weight:600 }
.cur button.on { background:#fafafa; color:#09090b }
.s-head h1 { margin:6px 0 4px; font-size:28px; letter-spacing:-.02em; color:#fafafa } .s-head p { margin:0; color:#a1a1aa }
.s-meta { display:flex; flex-direction:column; text-align:right; color:#a1a1aa; font-size:13px; gap:2px } .s-meta b { color:#fafafa; font-size:16px }
.s-tariff { margin:22px 28px 0; padding:18px; border-radius:16px; border:1.5px solid #9bc400; background:linear-gradient(135deg, rgba(194,246,3,.14), rgba(194,246,3,.03)); display:grid; grid-template-columns:260px 1fr; gap:20px }
.st-price { display:flex; flex-direction:column; gap:2px } .st-price span { font-size:13px; color:var(--muted); font-weight:600 }
.st-price b { font-size:34px; letter-spacing:-.03em; font-variant-numeric:tabular-nums } .st-price b small { font-size:15px; color:var(--muted); font-weight:500 }
.st-price em { font-style:normal; font-size:12.5px; color:var(--muted) } .ok { color:var(--success) !important }
.s-tariff ul { list-style:none; margin:0; padding:0; columns:2; column-gap:18px } .s-tariff li { display:flex; gap:7px; font-size:13.5px; margin-bottom:6px; break-inside:avoid } .s-tariff li svg { width:15px; height:15px; flex:none; color:#86ae00; margin-top:2px }
.s-works, .s-terms { padding:0 28px } .s-works h2, .s-terms h2 { font-size:17px; margin:24px 0 6px }
.s-grp h3 { font-size:11.5px; text-transform:uppercase; letter-spacing:.06em; color:var(--muted); margin:14px 0 4px }
.s-line { display:grid; grid-template-columns:minmax(0,1fr) auto 110px; gap:14px; padding:9px 0; border-bottom:1px solid var(--border); font-size:14px; align-items:baseline }
.sl-name small { display:block; font-size:12px; color:var(--muted) } .sl-qty { color:var(--muted); font-size:13px; white-space:nowrap; font-variant-numeric:tabular-nums }
.sl-sum { text-align:right; font-weight:600; font-variant-numeric:tabular-nums; white-space:nowrap } .sl-sum s { color:var(--subtle); font-weight:400; margin-right:6px }
.ask { color:var(--warning); font-weight:500; font-size:12.5px }
.s-line.off { color:var(--success); border-bottom:0 }
.s-totals.uzs b { font-size:clamp(17px, 2vw, 21px) !important; white-space:nowrap }
.s-totals { display:flex; gap:12px; padding:20px 28px 0; flex-wrap:wrap }
.s-totals div { flex:1; min-width:170px; padding:14px 16px; border-radius:14px; background:var(--hover); display:flex; flex-direction:column }
.s-totals span { font-size:12.5px; color:var(--muted); text-transform:uppercase; letter-spacing:.04em } .s-totals b { font-size:24px; letter-spacing:-.02em; font-variant-numeric:tabular-nums } .s-totals small { color:var(--muted); font-variant-numeric:tabular-nums }
.s-totals .first { background:#09090b } .s-totals .first span, .s-totals .first small { color:#a1a1aa } .s-totals .first b { color:#c2f603; font-size:30px }
.s-saved { display:flex; align-items:center; gap:6px; margin:12px 28px 0; color:var(--success); font-size:14px } .s-saved svg { width:16px; height:16px }
.s-comment { margin:14px 28px 0; padding:12px 14px; border-left:3px solid #c2f603; background:var(--hover); border-radius:0 10px 10px 0 }
.s-terms { padding-bottom:26px } .s-terms ul { margin:0; padding-left:18px; color:var(--muted); font-size:13.5px; line-height:1.6 }
@media (max-width:700px) {
  .s-head, .s-works, .s-terms { padding-left:18px; padding-right:18px } .s-tariff, .s-saved, .s-comment { margin-left:18px; margin-right:18px }
  .s-totals { padding:18px 18px 0 } .s-tariff { grid-template-columns:1fr } .s-tariff ul { columns:1 } .s-meta { text-align:left } .s-meta .cur { align-self:flex-start }
  .s-line { grid-template-columns:1fr auto } .sl-qty { grid-column:1; grid-row:2 } .sl-sum { grid-row:1 / span 2; grid-column:2; align-self:center }
}
</style>
