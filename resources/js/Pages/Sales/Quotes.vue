<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Calculator, Search } from 'lucide-vue-next';
import Shell from '../../Layouts/Shell.vue';
import { statusOf } from './status';

type Row = { id: number; number: string; client_name: string; pcs: number; tariff_code: string | null; monthly_usd: string; once_usd: string; status: string; valid_until: string; created_at: string; seller: string | null };
const props = defineProps<{ quotes: Row[]; all: boolean; stats: { count: number; accepted: number; monthly: number; once: number } }>();

const usd = (v: number | string) => '$' + Number(v).toLocaleString('ru-RU', { maximumFractionDigits: 2 });
const date = (s: string) => new Date(s).toLocaleDateString('ru-RU', { day: 'numeric', month: 'short' });
const expired = (r: Row) => ['sent', 'viewed'].includes(r.status) && new Date(r.valid_until + 'T23:59:59') < new Date();
const q = ref(''), st = ref('all');
const filters = [['all', 'Все'], ['open', 'В работе'], ['accepted', 'Согласовано'], ['questions', 'Вопросы'], ['lost', 'Отказ']] as const;
const rows = computed(() => props.quotes.filter(r =>
  (st.value === 'all' || (st.value === 'open' ? ['sent', 'viewed'].includes(r.status) : r.status === st.value))
  && (!q.value.trim() || (r.client_name + ' ' + r.number + ' ' + (r.seller ?? '')).toLowerCase().includes(q.value.trim().toLowerCase()))));
const conv = computed(() => props.stats.count ? Math.round(props.stats.accepted / props.stats.count * 100) : 0);
</script>

<template>
  <Head title="Коммерческие предложения" />
  <Shell>
    <header class="head">
      <div><h1>Коммерческие предложения</h1><p>{{ all ? 'Все КП сотрудников по продажам.' : 'Ваши КП: статус, ссылка для клиента и PDF.' }}</p></div>
      <Link href="/sales" class="button"><Calculator aria-hidden="true" />Новое КП</Link>
    </header>

    <div class="kpis">
      <div><span>Всего КП</span><b>{{ stats.count }}</b></div>
      <div><span>Согласовано</span><b>{{ stats.accepted }}</b><small>конверсия {{ conv }}%</small></div>
      <div><span>Абонентка по согласованным</span><b>{{ usd(stats.monthly) }}<small>/мес</small></b></div>
      <div><span>Разовые работы по согласованным</span><b>{{ usd(stats.once) }}</b></div>
    </div>

    <section class="panel">
      <div class="tools">
        <div class="seg"><button v-for="[k, l] in filters" :key="k" type="button" :class="{ on: st === k }" @click="st = k">{{ l }}</button></div>
        <label class="search"><Search aria-hidden="true" /><input v-model="q" type="search" placeholder="Клиент, номер, продавец" aria-label="Поиск" /></label>
      </div>
      <p v-if="!quotes.length" class="empty">Пока нет ни одного КП. <Link href="/sales">Соберите первое в калькуляторе</Link>.</p>
      <p v-else-if="!rows.length" class="empty">Ничего не найдено.</p>
      <ul v-else class="list">
        <li v-for="r in rows" :key="r.id">
          <Link :href="`/sales/quotes/${r.id}`" class="row">
            <div class="c-main"><b>{{ r.client_name }}</b><small>{{ r.number }} · {{ date(r.created_at) }} · {{ r.pcs }} ПК<template v-if="all && r.seller"> · {{ r.seller }}</template></small></div>
            <div class="c-sum"><b v-if="r.tariff_code">{{ usd(r.monthly_usd) }}<small>/мес</small></b><span v-if="Number(r.once_usd)">{{ usd(r.once_usd) }} разово</span></div>
            <div class="c-st"><span class="badge" :data-tone="expired(r) ? 'warning' : statusOf(r.status).tone">{{ expired(r) ? 'Срок истёк' : statusOf(r.status).label }}</span></div>
          </Link>
        </li>
      </ul>
    </section>
  </Shell>
</template>

<style scoped>
.head { display:flex; justify-content:space-between; align-items:flex-end; gap:16px; flex-wrap:wrap; margin-bottom:16px }
.head h1 { margin:0 0 4px } .head p { margin:0; color:var(--muted) }
.head .button { display:inline-flex; align-items:center; gap:7px } .head svg { width:16px; height:16px }
.kpis { display:grid; grid-template-columns:repeat(4,1fr); gap:12px; margin-bottom:16px }
.kpis div { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius-card); padding:14px 16px; display:flex; flex-direction:column; gap:2px }
.kpis span { font-size:12.5px; color:var(--muted) } .kpis b { font-size:24px; letter-spacing:-.02em; font-variant-numeric:tabular-nums } .kpis b small, .kpis > div > small { font-size:12.5px; color:var(--muted); font-weight:500 }
.tools { display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:12px }
.seg { display:inline-flex; border:1px solid var(--border); border-radius:12px; padding:3px; background:var(--hover); flex-wrap:wrap }
.seg button { border:0; background:none; padding:7px 12px; border-radius:9px; font:inherit; font-size:13.5px; color:var(--muted); cursor:pointer }
.seg button.on { background:var(--surface); color:var(--text); box-shadow:0 1px 3px rgba(0,0,0,.12) }
.search { display:flex; align-items:center; gap:7px; border:1px solid var(--border); border-radius:10px; padding:0 10px; background:var(--field); height:38px }
.search svg { width:15px; height:15px; color:var(--muted) } .search input { border:0; background:none; outline:none; font:inherit; color:var(--text); width:220px; padding:0; height:100%; box-shadow:none }
.list { list-style:none; margin:0; padding:0; border:1px solid var(--border); border-radius:12px; overflow:hidden }
.list li + li { border-top:1px solid var(--border) }
.row { display:grid; grid-template-columns:minmax(0,1fr) 180px 130px; gap:12px; align-items:center; padding:12px 16px; color:inherit; text-decoration:none; transition:background .12s }
.row:hover { background:var(--hover) }
.c-main { display:flex; flex-direction:column; min-width:0 } .c-main b { font-size:15px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap } .c-main small { color:var(--muted); font-size:12.5px }
.c-sum { display:flex; flex-direction:column; text-align:right; font-variant-numeric:tabular-nums } .c-sum small { color:var(--muted); font-weight:500 } .c-sum span { font-size:12.5px; color:var(--muted) }
.c-st { text-align:right }
.empty { color:var(--muted); text-align:center; padding:24px 0 }
@media (max-width:800px) { .kpis { grid-template-columns:1fr 1fr } .row { grid-template-columns:1fr auto } .c-sum { display:none } .search input { width:150px } }
</style>
