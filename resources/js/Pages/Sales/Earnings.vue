<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { ChevronLeft, ChevronRight, Wallet } from 'lucide-vue-next';
import Shell from '../../Layouts/Shell.vue';
import { statusOf, usd } from './status';

type Com = { works: number; equipment: number; monthly: number; total: number };
type DealRow = { id: number; number: string; client_name: string; pcs: number; seller: string | null; once: number; equipment: number; monthly: number; accepted_at: string; commission: Com; paid_at: string | null };
type Open = { id: number; number: string; client_name: string; status: string; seller: string | null; commission: number };
const props = defineProps<{ month: string; all: boolean; canPay: boolean; pct: { works: number; equipment: number; monthly: number };
  deals: DealRow[]; open: Open[]; sellers: { seller: string; deals: number; total: number; unpaid: number }[];
  totals: { earned: number; paid: number; unpaid: number; pipeline: number; count: number } }>();

const title = computed(() => new Date(props.month + '-01T00:00:00').toLocaleDateString('ru-RU', { month: 'long', year: 'numeric' }));
const shift = (n: number) => { const d = new Date(props.month + '-01T00:00:00'); d.setMonth(d.getMonth() + n); return d.toISOString().slice(0, 7); };
const isCurrent = computed(() => props.month >= new Date().toISOString().slice(0, 7));
const go = (n: number) => router.get('/sales/earnings', { month: shift(n) }, { preserveScroll: true });
const deals_ = (n: number) => n + ' ' + (n % 10 === 1 && n % 100 !== 11 ? 'сделка' : [2, 3, 4].includes(n % 10) && ![12, 13, 14].includes(n % 100) ? 'сделки' : 'сделок');
const date = (s: string) => new Date(s).toLocaleDateString('ru-RU', { day: 'numeric', month: 'short' });
const pay = (d: DealRow) => router.post(`/sales/quotes/${d.id}/commission`, { paid: !d.paid_at }, { preserveScroll: true });
</script>

<template>
  <Head :title="all ? 'Комиссии продавцов' : 'Мои продажи'" />
  <Shell>
    <header class="head">
      <div><h1>{{ all ? 'Комиссии продавцов' : 'Мои продажи' }}</h1>
        <p>Комиссия начисляется, когда клиент принимает КП: {{ pct.works }}% от работ, {{ pct.equipment }}% от оборудования, {{ pct.monthly }}% от первого месяца обслуживания.</p></div>
      <div class="month">
        <button type="button" class="icon" aria-label="Предыдущий месяц" @click="go(-1)"><ChevronLeft aria-hidden="true" /></button>
        <b>{{ title }}</b>
        <button type="button" class="icon" aria-label="Следующий месяц" :disabled="isCurrent" @click="go(1)"><ChevronRight aria-hidden="true" /></button>
      </div>
    </header>

    <div class="kpis">
      <div class="hero"><span>Заработано за месяц</span><b>{{ usd(totals.earned) }}</b><small>{{ deals_(totals.count) }}</small></div>
      <div><span>К выплате</span><b>{{ usd(totals.unpaid) }}</b></div>
      <div><span>Выплачено</span><b>{{ usd(totals.paid) }}</b></div>
      <div><span>Можно заработать по открытым КП</span><b>{{ usd(totals.pipeline) }}</b><small>если клиенты примут</small></div>
    </div>

    <section v-if="all && sellers.length" class="panel">
      <h2>По продавцам</h2>
      <ul class="list">
        <li v-for="s in sellers" :key="s.seller" class="row sel"><b>{{ s.seller }}</b><span>{{ deals_(s.deals) }}</span><span class="n">{{ usd(s.total) }}</span><span class="n" :class="{ due: s.unpaid > 0 }">{{ s.unpaid > 0 ? 'к выплате ' + usd(s.unpaid) : 'выплачено' }}</span></li>
      </ul>
    </section>

    <section class="panel">
      <h2>Сделки</h2>
      <p v-if="!deals.length" class="empty"><Wallet aria-hidden="true" />В этом месяце принятых КП нет.</p>
      <ul v-else class="list">
        <li v-for="d in deals" :key="d.id" class="row deal">
          <Link :href="`/sales/quotes/${d.id}`" class="c-main"><b>{{ d.client_name }}</b><small>{{ d.number }} · {{ date(d.accepted_at) }} · {{ d.pcs }} ПК<template v-if="all && d.seller"> · {{ d.seller }}</template></small></Link>
          <div class="c-parts"><span v-if="d.commission.works">работы {{ usd(d.commission.works) }}</span><span v-if="d.commission.equipment">оборудование {{ usd(d.commission.equipment) }}</span><span v-if="d.commission.monthly">обслуживание {{ usd(d.commission.monthly) }}</span></div>
          <b class="n">{{ usd(d.commission.total) }}</b>
          <button v-if="canPay" type="button" class="badge-btn" :data-paid="!!d.paid_at" @click="pay(d)">{{ d.paid_at ? 'Выплачено' : 'Отметить выплату' }}</button>
          <span v-else class="badge" :data-tone="d.paid_at ? 'success' : 'warning'">{{ d.paid_at ? 'выплачено' : 'к выплате' }}</span>
        </li>
      </ul>
    </section>

    <section v-if="open.length" class="panel">
      <h2>Открытые КП</h2>
      <ul class="list">
        <li v-for="o in open" :key="o.id">
          <Link :href="`/sales/quotes/${o.id}`" class="row opn"><div class="c-main"><b>{{ o.client_name }}</b><small>{{ o.number }}<template v-if="all && o.seller"> · {{ o.seller }}</template></small></div>
            <span class="badge" :data-tone="statusOf(o.status).tone">{{ statusOf(o.status).label }}</span><span class="n muted">+{{ usd(o.commission) }}</span></Link>
        </li>
      </ul>
    </section>
  </Shell>
</template>

<style scoped>
.head { display:flex; justify-content:space-between; align-items:flex-end; gap:16px; flex-wrap:wrap; margin-bottom:16px }
.head h1 { margin:0 0 4px } .head p { margin:0; color:var(--muted); max-width:640px }
.month { display:flex; align-items:center; gap:10px } .month b { min-width:130px; text-align:center; text-transform:capitalize }
.icon { min-height:0; width:36px; height:36px; padding:0; border-radius:10px; border:1px solid var(--border); background:var(--surface); color:var(--text); display:grid; place-items:center } .icon svg { width:18px; height:18px } .icon:disabled { opacity:.4 }
.kpis { display:grid; grid-template-columns:1.3fr 1fr 1fr 1.3fr; gap:12px; margin-bottom:16px }
.kpis div { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius-card); padding:14px 16px; display:flex; flex-direction:column; gap:2px }
.kpis span { font-size:12.5px; color:var(--muted) } .kpis b { font-size:24px; letter-spacing:-.02em; font-variant-numeric:tabular-nums } .kpis small { font-size:12.5px; color:var(--muted) }
.kpis .hero { background:#c6f432; border-color:#c6f432; color:#111 } .kpis .hero span, .kpis .hero small { color:#3a4a00 } .kpis .hero b { font-size:30px }
.panel h2 { margin:0 0 10px; font-size:15px }
.panel + .panel { margin-top:14px }
.list { list-style:none; margin:0; padding:0; border:1px solid var(--border); border-radius:12px; overflow:hidden }
.list > li + li { border-top:1px solid var(--border) }
.row { display:grid; gap:12px; align-items:center; padding:12px 16px; color:inherit; text-decoration:none }
.row.deal { grid-template-columns:minmax(0,1fr) auto 110px 150px }
.row.sel { grid-template-columns:minmax(0,1fr) 110px 110px 170px }
.row.opn { grid-template-columns:minmax(0,1fr) auto 100px } a.row:hover, .row .c-main:hover b { text-decoration:underline }
.c-main { display:flex; flex-direction:column; min-width:0; color:inherit; text-decoration:none } .c-main b { overflow:hidden; text-overflow:ellipsis; white-space:nowrap } .c-main small { color:var(--muted); font-size:12.5px }
.c-parts { display:flex; gap:10px; font-size:12.5px; color:var(--muted); flex-wrap:wrap; justify-content:flex-end }
.n { text-align:right; font-variant-numeric:tabular-nums } .muted { color:var(--muted) } .due { color:var(--warning) }
.badge-btn { min-height:0; padding:6px 12px; border-radius:999px; font-size:12.5px; font-weight:600; border:1px solid var(--border); background:transparent; color:var(--text) }
.badge-btn[data-paid="true"] { background:color-mix(in srgb, var(--success) 15%, transparent); border-color:transparent; color:var(--success) }
.empty { color:var(--muted); text-align:center; padding:24px 0; display:flex; gap:8px; justify-content:center; align-items:center } .empty svg { width:18px; height:18px }
@media (max-width:900px) { .kpis { grid-template-columns:1fr 1fr } .row.deal { grid-template-columns:1fr auto } .c-parts { display:none } .row.deal .badge, .row.deal .badge-btn { grid-column:1/-1; justify-self:start } .row.sel { grid-template-columns:1fr auto } .row.sel span:nth-child(2) { display:none } }
</style>
