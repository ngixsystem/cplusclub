<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import { Car, Cctv, Check, ShieldAlert, ChevronDown, HardDrive, Info, Cpu, FileText, LayoutGrid, ListChecks, Minus, Network, Package, Plus, RefreshCw, Search, Server, ShieldCheck, Sparkles, Wrench, X } from 'lucide-vue-next';
import Shell from '../../Layouts/Shell.vue';
import QuickStart, { type QuickResult } from '../../Components/QuickStart.vue';

type Item = { code: string; category: string; name: string; unit: string; price_usd: number | null; price_uzs: number | null; from: boolean;
  volume: { min: number; pct?: number; uzs?: number }[] | null; free_with_tariff: boolean; per_pc: boolean; note: string | null };
type Tariff = { code: string; name: string; base_usd: number; per_pc_usd: number; features: string[] };
type Line = { code: string; category: string; name: string; unit: string; qty: number; currency: 'usd' | 'uzs'; unit_price: number; list_usd: number; sum_usd: number; sum_uzs: number;
  sub_off: number; free: string | null; notes: string[]; from: boolean };
type EqItem = { code: string; kind: string; brand: string; model: string; specs: string | null; price_usd: number | null };
type EqLine = { code: string; qty: number; group: 'server' | 'network' | 'power' };
type EqPriced = EqLine & { kind: string; brand: string; model: string; specs: string | null; unit_price: number | null; sum_usd: number | null; sum_uzs: number | null };
type Preset = { size: number; pcs: number; servers: number; ports: number; lines: EqLine[]; works: { code: string; qty: number }[]; notes: string[] };
type Result = { equipment: { lines: EqPriced[]; total: number; total_uzs: number; missing: number; size: number | null; servers: number | null; checks?: { level: 'error' | 'warn'; text: string }[] }; rate: number; pcs: number; tariff: (Tariff & { features: string[] }) | null; discount: number; discount_scope: string; subscriber_pct: number; lines: Line[];
  totals: { equipment: number; equipment_uzs: number; equipment_missing: number; monthly_list: number; monthly_off: number; monthly: number; monthly_uzs: number; once_list: number; once_benefits: number; once_seller_off: number; once: number; once_uzs: number; first: number; first_uzs: number; saved: number; has_from: boolean } };
const props = defineProps<{ categories: Record<string, string>; catalog: Item[]; tariffs: Tariff[]; rate: { rate: number; date: string; source: string };
  maxDiscount: number; subscriberPct: number; equipment: EqItem[]; kinds: Record<string, string>; groups: Record<string, string>; sizes: number[]; edit: (Record<string, any> & { id: number; number: string }) | null }>();

/* ---------- state ---------- */
const e = props.edit;
const client = reactive({ client_name: e?.client_name ?? '', contact_name: e?.contact_name ?? '', phone: e?.phone ?? '', comment: e?.comment ?? '' });
const pcs = ref<number>(e?.pcs ?? 30);
const city = ref<'tashkent' | 'region'>(e?.city ?? 'tashkent');
const tariff = ref<string | null>(e ? (e.tariff ?? null) : 'service');
const qty = reactive<Record<string, number>>(Object.fromEntries((e?.lines ?? []).map((l: { code: string; qty: number }) => [l.code, Number(l.qty)])));
const discount = ref<number>(Number(e?.discount ?? 0));
const scope = ref<'once' | 'all'>(e?.discount_scope ?? 'once');
const showComment = ref(!!client.comment);

/* ---------- equipment (server & network build) ---------- */
const eq = reactive<{ on: boolean; size: number | null; servers: number; lines: EqLine[]; works: { code: string; qty: number }[]; notes: string[]; ports: number; worksAdded: boolean; loading: boolean }>({
  on: !!e?.equipment?.lines?.length, size: e?.equipment?.size ?? null, servers: e?.equipment?.servers ?? 1, lines: (e?.equipment?.lines ?? []).map((l: EqLine) => ({ ...l })),
  works: [], notes: [], ports: 0, worksAdded: false, loading: false });
const eqItem = (code: string) => props.equipment.find(i => i.code === code);
const sameKind = (code: string) => { const k = eqItem(code)?.kind; return props.equipment.filter(i => i.kind === k); };
async function loadPreset(n: number) {
  if (eq.on && eq.lines.length && eq.size !== n && !confirm('Заменить текущую сборку на готовую под ' + n + ' ПК? Ваши замены сбросятся.')) return;
  eq.loading = true;
  try {
    const r = await fetch('/sales/equipment/preset?pcs=' + n, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    const p: Preset = await r.json();
    Object.assign(eq, { on: true, size: p.size, servers: p.servers, lines: p.lines.map(l => ({ ...l })), works: p.works, notes: p.notes, ports: p.ports, worksAdded: false });
  } finally { eq.loading = false; }
}
const sizeFor = computed(() => props.sizes.find(s => s >= (pcs.value || 0)) ?? props.sizes[props.sizes.length - 1]);
function swap(l: EqLine, code: string) { l.code = code; }
function eqQty(l: EqLine, v: number) { l.qty = Math.max(0, Math.min(10000, Math.round(v || 0))); if (!l.qty) eq.lines.splice(eq.lines.indexOf(l), 1); }
function setServers(n: number) {
  const k = n / (eq.servers || 1);
  for (const l of eq.lines) if (l.group === 'server') l.qty = Math.max(1, Math.round(l.qty * k));
  eq.servers = n;
}
/* ---------- quick start: questions → ready project ---------- */
const quick = ref<InstanceType<typeof QuickStart> | null>(null);
async function applyQuick(r: QuickResult) {
  pcs.value = r.pcs;
  await nextTick();                                     // let per-PC services follow the new count first
  tariff.value = r.tariff;
  const p = r.preset;
  Object.assign(eq, { on: r.lines.length > 0, size: p.size, servers: p.servers, lines: r.lines.map(l => ({ ...l })), works: p.works, notes: p.notes, ports: p.ports, worksAdded: true });
  for (const w of r.works) setQty(w.code, Math.max(qty[w.code] ?? 0, w.qty));
}
/* What each ready build holds — short labels for the size tiles (mirrors Equipment::preset). */
const sizeTiles = [
  { n: 30, cpu: 'Ultra 5', ram: '32 ГБ', net: '1 свич', units: 2 },
  { n: 50, cpu: 'Ultra 5', ram: '64 ГБ', net: '2 свича', units: 3 },
  { n: 100, cpu: 'Ultra 7', ram: '128 ГБ', net: '3 свича + ядро', units: 4 },
  { n: 150, cpu: 'Ultra 9', ram: '128 ГБ', net: '4 свича + ядро', units: 5 },
  { n: 200, cpu: 'Ultra 9', ram: '128 ГБ', net: '5 свичей + ядро', units: 6 },
];
function addWorks() { for (const w of eq.works) setQty(w.code, Math.max(qty[w.code] ?? 0, w.qty)); eq.worksAdded = true; }
function dropEquipment() { if (confirm('Убрать оборудование из расчёта?')) Object.assign(eq, { on: false, size: null, lines: [], works: [], notes: [], worksAdded: false }); }
const eqGroups = computed(() => Object.entries(props.groups).map(([k, title]) => ({ key: k, title, lines: eq.lines.filter(l => l.group === k) })).filter(g => g.lines.length));
const priced = (l: EqLine) => result.value?.equipment.lines.find(x => x.code === l.code && x.group === l.group);

/* ---------- formatting ---------- */
const usd = (v: number) => '$' + v.toLocaleString('ru-RU', { minimumFractionDigits: v % 1 ? 2 : 0, maximumFractionDigits: 2 });
const uzs = (v: number) => Math.round(v).toLocaleString('ru-RU') + ' сум';
const toUzs = (v: number) => Math.round(v * props.rate.rate / 1000) * 1000;
/* Packages built for a 50-seat club follow the club's size (mirrors PriceCatalog::CLUB_SIZED). */
const CLUB_SIZED: Record<string, { base: number; name: string; note: string }> = {
  pkg_net50: { base: 50, name: 'Сеть клуба на {n} мест', note: '{n} точек, шкаф, патч-панели и управляемые коммутаторы под {n} мест, MikroTik, проект' },
  pkg_soft50: { base: 50, name: 'Запуск ПО клуба на {n} ПК', note: 'CCBoot/iCafeCloud, система управления, топ-20 игр, FACEIT на {n} ПК' },
};
const sized = (i: Item) => { const c = CLUB_SIZED[i.code]; return c && pcs.value > 0 ? c : null; };
const nameOf = (i: Item) => { const c = sized(i); return c ? c.name.replace('{n}', String(pcs.value)) : i.name; };
const noteOf = (i: Item) => { const c = sized(i); return c ? c.note.replaceAll('{n}', String(pcs.value)) : i.note; };
const priceOf = (i: Item) => { const c = sized(i); if (i.price_usd === null) return uzs(i.price_uzs ?? 0); return usd(c ? Math.round(i.price_usd * pcs.value / c.base) : i.price_usd); };
/* Per-PC services follow the PC count: «каждый ПК сверх 50» counts only the PCs above 50. */
const OVER: Record<string, number> = { srv_diskless_pc: 50, audit_pc: 30 };
const autoQty = (i: Item, n = pcs.value || 0) => Math.max(0, n - (OVER[i.code] ?? 0));
const rateDate = new Date(props.rate.date).toLocaleDateString('ru-RU', { day: 'numeric', month: 'long' });

/* ---------- tariffs (local, instant) ---------- */
const monthlyOf = (t: Tariff) => t.base_usd + Math.max(0, pcs.value || 0) * t.per_pc_usd;
const recommended = computed(() => (pcs.value || 0) >= 60 ? 'priority' : 'service');

/* ---------- catalog ---------- */
const cat = ref<string>(Object.keys(qty).length ? 'picked' : Object.keys(props.categories)[0] ?? 'all');
const catIcons: Record<string, unknown> = { packages: Package, visit: Car, network: Network, server: Server, hardware: Cpu, updates: RefreshCw, repair: Wrench, cplus: ShieldCheck, security: Cctv };
const totalIn = (c: string) => props.catalog.filter(i => i.category === c).length;
function pickCat(c: string) {
  cat.value = c;
  svcTop.value?.scrollIntoView({ block: 'start', behavior: 'smooth' });
  nextTick(() => svcTop.value?.querySelector('.side-item.on')?.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' }));
}
const svcTop = ref<HTMLElement | null>(null);
const query = ref('');
const selectedCount = computed(() => Object.values(qty).filter(v => v > 0).length);
const countIn = (c: string) => props.catalog.filter(i => i.category === c && (qty[i.code] ?? 0) > 0).length;
const visible = computed(() => {
  const q = query.value.trim().toLowerCase();
  return props.catalog.filter(i => (q || cat.value === 'all' || (cat.value === 'picked' ? (qty[i.code] ?? 0) > 0 : i.category === cat.value))
    && (!q || nameOf(i).toLowerCase().includes(q) || (noteOf(i) ?? '').toLowerCase().includes(q)));
});
const grouped = computed(() => {
  const out: { key: string; title: string; items: Item[] }[] = [];
  for (const [k, title] of Object.entries(props.categories)) {
    const items = visible.value.filter(i => i.category === k);
    if (items.length) out.push({ key: k, title, items });
  }
  return out;
});
function setQty(code: string, v: number) {
  const n = Math.max(0, Math.min(100000, Math.round((Number.isFinite(v) ? v : 0) * 100) / 100));
  if (n > 0) qty[code] = n; else delete qty[code];
}
function add(i: Item) {
  setQty(i.code, i.per_pc && pcs.value > 0 ? Math.max(1, autoQty(i)) : 1);
  // The turnkey diskless system covers 50 PCs: connect the rest right away.
  if (i.code === 'srv_diskless' && pcs.value > 50 && !(qty.srv_diskless_pc > 0)) setQty('srv_diskless_pc', pcs.value - 50);
}
// When the club's PC count changes, per-PC services set for the old count move to the new one.
watch(pcs, (n, o) => {
  for (const i of props.catalog) if (i.per_pc && qty[i.code] > 0 && qty[i.code] === autoQty(i, o || 0)) setQty(i.code, autoQty(i, n || 0));
  if (qty.srv_diskless > 0) setQty('srv_diskless_pc', Math.max(0, (n || 0) - 50));
});
const step = (i: Item, d: number) => setQty(i.code, (qty[i.code] ?? 0) + d);
const volumeHint = (i: Item) => (i.volume ?? []).map(v => v.pct ? `от ${v.min} шт −${v.pct}%` : `от ${v.min} шт — ${uzs(v.uzs ?? 0)}`).join(' · ');

/* ---------- live pricing from the server (single source of truth) ---------- */
const result = ref<Result | null>(null);
const loading = ref(false);
const failed = ref(false);
let seq = 0, timer: number | undefined;
const payload = () => ({ pcs: Math.max(0, Math.round(pcs.value || 0)), city: city.value, tariff: tariff.value,
  lines: Object.entries(qty).filter(([, v]) => v > 0).map(([code, v]) => ({ code, qty: v })),
  discount: Math.min(props.maxDiscount, Math.max(0, discount.value || 0)), discount_scope: scope.value,
  equipment: eq.on && eq.lines.length ? { size: eq.size, servers: eq.servers, lines: eq.lines.map(l => ({ code: l.code, qty: l.qty, group: l.group })) } : null });
const xsrf = () => decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] ?? '');
async function recalc() {
  const my = ++seq; loading.value = true;
  try {
    const r = await fetch('/sales/preview', { method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() }, body: JSON.stringify(payload()) });
    if (!r.ok) throw new Error();
    const d = await r.json();
    if (my === seq) { result.value = d; failed.value = false; }
  } catch { if (my === seq) failed.value = true; } finally { if (my === seq) loading.value = false; }
}
watch([pcs, city, tariff, discount, scope, () => ({ ...qty }), () => JSON.stringify(eq.on ? eq.lines : [])], () => { clearTimeout(timer); timer = window.setTimeout(recalc, 140); }, { deep: true });
onMounted(recalc);

const t = computed(() => result.value?.totals);
const freeLines = computed(() => (result.value?.lines ?? []).filter(l => l.free));

/* ---------- save ---------- */
const saving = ref(false);
const errors = ref<Record<string, string>>({});
const nameInput = ref<HTMLInputElement | null>(null);
const sheet = ref(false);
function save() {
  errors.value = {};
  if (!client.client_name.trim()) { errors.value.client_name = 'Укажите название клуба или клиента.'; sheet.value = false; nameInput.value?.focus(); nameInput.value?.scrollIntoView({ block: 'center', behavior: 'smooth' }); return; }
  if (!tariff.value && !selectedCount.value && !(eq.on && eq.lines.length)) { errors.value.form = 'Выберите тариф, услугу или оборудование.'; return; }
  router.post('/sales/quotes', { ...payload(), ...client, comment: showComment.value ? client.comment : null, quote_id: e?.id ?? null }, {
    onStart: () => { saving.value = true; }, onFinish: () => { saving.value = false; },
    onError: (err) => { errors.value = err as Record<string, string>; },
  });
}
function reset() {
  if (!confirm('Очистить калькулятор?')) return;
  Object.keys(qty).forEach(k => delete qty[k]); Object.assign(eq, { on: false, size: null, lines: [], works: [], notes: [], worksAdded: false }); discount.value = 0; scope.value = 'once'; tariff.value = 'service';
  Object.assign(client, { client_name: '', contact_name: '', phone: '', comment: '' }); pcs.value = 30; city.value = 'tashkent';
}
</script>

<template>
  <Head :title="e ? 'Изменить ' + e.number : 'Калькулятор услуг'" />
  <Shell>
    <header class="head">
      <div>
        <h1>{{ e ? 'Изменить ' + e.number : 'Калькулятор услуг' }}</h1>
        <p>Соберите предложение для клуба: тариф, работы и скидки считаются сразу по прайсу C+CLUB.</p>
      </div>
      <div class="head-side">
        <span class="rate" :title="rate.source === 'cbu' ? 'Курс Центрального банка Узбекистана' : 'Последний известный курс'"><i></i>1 $ = {{ rate.rate.toLocaleString('ru-RU') }} сум · ЦБ на {{ rateDate }}</span>
        <button type="button" class="quick-btn" @click="quick?.open()"><Sparkles aria-hidden="true" />Quick start</button>
        <Link href="/sales/quotes" class="button ghost small"><FileText aria-hidden="true" />Мои КП</Link>
      </div>
    </header>

    <div class="calc">
      <div class="steps">
        <!-- 1. Client -->
        <section class="card">
          <h2><span class="num">1</span>Клуб</h2>
          <div class="grid">
            <label class="wide">Название клуба или клиента<input ref="nameInput" v-model="client.client_name" maxlength="160" placeholder="Например, SPOT Gaming" :aria-invalid="!!errors.client_name" /><small v-if="errors.client_name" class="err">{{ errors.client_name }}</small></label>
            <label>Контактное лицо<input v-model="client.contact_name" maxlength="120" placeholder="Имя" /></label>
            <label>Телефон<input v-model="client.phone" maxlength="40" inputmode="tel" placeholder="+998 __ ___ __ __" /></label>
          </div>
          <div class="row2">
            <div class="field">
              <span class="lbl">Сколько ПК в клубе</span>
              <div class="pcs">
                <button type="button" class="round" aria-label="Меньше" @click="pcs = Math.max(0, (pcs || 0) - 5)"><Minus aria-hidden="true" /></button>
                <input v-model.number="pcs" type="number" min="0" max="5000" inputmode="numeric" aria-label="Количество ПК" />
                <button type="button" class="round" aria-label="Больше" @click="pcs = (pcs || 0) + 5"><Plus aria-hidden="true" /></button>
                <div class="chips"><button v-for="n in [30, 50, 70, 100]" :key="n" type="button" :class="{ on: pcs === n }" @click="pcs = n">{{ n }}</button></div>
              </div>
            </div>
            <div class="field">
              <span class="lbl">Где клуб</span>
              <div class="seg"><button type="button" :class="{ on: city === 'tashkent' }" @click="city = 'tashkent'">Ташкент</button><button type="button" :class="{ on: city === 'region' }" @click="city = 'region'">Ташкентская обл.</button></div>
            </div>
          </div>
        </section>

        <!-- 2. Equipment -->
        <section class="card eq-card">
          <h2><span class="num">2</span>Оборудование: сервер и сеть<span v-if="eq.on && eq.servers" class="pill dark">{{ eq.servers }} {{ eq.servers > 1 ? 'сервера' : 'сервер' }}</span></h2>
          <div v-if="!eq.on" class="eq-pick">
            <div class="eq-pick-head">
              <span class="eq-pick-ico"><Server aria-hidden="true" /></span>
              <div><b>Готовая сборка под размер клуба</b><p>Сервер по CCBoot на MSI Z890 и Intel Core Ultra, Pixietech, MikroTik, шкаф и ИБП. Любую позицию потом можно заменить.</p></div>
              <button type="button" class="eq-quick" @click="quick?.open()"><Sparkles aria-hidden="true" />Quick start</button>
            </div>
            <div class="eq-tiles" role="list">
              <button v-for="t in sizeTiles" :key="t.n" type="button" role="listitem" class="eq-tile" :class="{ reco: t.n === sizeFor }" :disabled="eq.loading"
                :aria-label="`Сборка на ${t.n} ПК: ${t.cpu}, ${t.ram}, ${t.net}`" @click="loadPreset(t.n)">
                <span class="tile-top"><span class="rack" aria-hidden="true"><i v-for="k in 6" :key="k" :class="{ on: k <= t.units }"></i></span>
                  <span v-if="t.n === sizeFor" class="tile-pill" title="Подходит под число ПК клуба"><Check aria-hidden="true" /></span></span>
                <span class="tile-n"><b>{{ t.n }}</b><small>ПК</small></span>
                <span class="tile-spec"><b>{{ t.cpu }} · {{ t.ram }}</b><span>{{ t.net }}</span></span>
              </button>
            </div>
          </div>
          <template v-else>
            <div class="eq-top">
              <div class="seg">
                <button v-for="n in sizes" :key="n" type="button" :class="{ on: eq.size === n }" :disabled="eq.loading" @click="loadPreset(n)">{{ n }} ПК</button>
              </div>
              <div class="eq-right">
                <label class="srv-toggle"><input type="checkbox" :checked="eq.servers > 1" @change="setServers(($event.target as HTMLInputElement).checked ? 2 : 1)" /> Резервный сервер</label>
                <button type="button" class="link muted" @click="dropEquipment">Убрать оборудование</button>
              </div>
            </div>
            <div v-if="result?.equipment?.checks?.length" class="eq-checks" role="status">
              <b><ShieldAlert aria-hidden="true" />Проверка совместимости</b>
              <ul><li v-for="c in result.equipment.checks" :key="c.text" :data-level="c.level">{{ c.text }}</li></ul>
            </div>
            <p v-else-if="result?.equipment?.lines?.length" class="eq-ok"><ShieldCheck aria-hidden="true" />Сборка совместима: слоты памяти и M.2, порты коммутаторов, место в шкафу — в порядке.</p>
            <ul v-if="eq.notes.length" class="eq-notes"><li v-for="n in eq.notes" :key="n"><Info aria-hidden="true" />{{ n }}</li></ul>
            <div v-for="g in eqGroups" :key="g.key" class="eq-grp">
              <h3>{{ g.title }}<template v-if="g.key === 'server' && eq.servers > 1"> × {{ eq.servers }} <small>(количество — на все серверы)</small></template></h3>
              <ul>
                <li v-for="l in g.lines" :key="g.key + l.code" class="eq-line">
                  <div class="eq-main">
                    <small class="kind">{{ kinds[eqItem(l.code)?.kind ?? ''] ?? '' }}</small>
                    <label class="swap" :title="'Заменить: ' + (eqItem(l.code)?.model ?? '')">
                      <select :value="l.code" :aria-label="'Модель: ' + (kinds[eqItem(l.code)?.kind ?? ''] ?? '')" @change="swap(l, ($event.target as HTMLSelectElement).value)">
                        <option v-for="o in sameKind(l.code)" :key="o.code" :value="o.code">{{ o.brand !== '—' ? o.brand + ' ' : '' }}{{ o.model }}</option>
                      </select><ChevronDown aria-hidden="true" />
                    </label>
                    <small v-if="eqItem(l.code)?.specs" class="specs">{{ eqItem(l.code)?.specs }}</small>
                  </div>
                  <div class="eq-price"><b v-if="priced(l)?.unit_price">{{ usd(priced(l)!.unit_price!) }}</b><span v-else class="ask">цена по запросу</span><small v-if="priced(l)?.sum_usd && l.qty > 1">= {{ usd(priced(l)!.sum_usd!) }}</small></div>
                  <div class="stepper sm">
                    <button type="button" aria-label="Меньше" @click="eqQty(l, l.qty - 1)"><Minus aria-hidden="true" /></button>
                    <input :value="l.qty" type="number" min="0" inputmode="numeric" :aria-label="'Количество'" @change="eqQty(l, Number(($event.target as HTMLInputElement).value))" />
                    <button type="button" aria-label="Больше" @click="eqQty(l, l.qty + 1)"><Plus aria-hidden="true" /></button>
                  </div>
                </li>
              </ul>
            </div>
            <div class="eq-foot">
              <button v-if="eq.works.length && !eq.worksAdded" type="button" class="add" @click="addWorks"><Plus aria-hidden="true" />Добавить монтаж и настройку в работы</button>
              <span v-else-if="eq.worksAdded" class="ok"><Check aria-hidden="true" />Монтаж и настройка добавлены в «Работы и услуги»</span>
              <span class="eq-total">Оборудование: <b>{{ result ? usd(result.equipment.total) : '—' }}</b><small v-if="result?.equipment.missing">+ {{ result.equipment.missing }} поз. по запросу</small></span>
            </div>
          </template>
        </section>

        <!-- 3. Works -->
        <section ref="svcTop" class="card svc-card">
          <h2><span class="num">3</span>Работы и услуги<span v-if="selectedCount" class="pill">{{ selectedCount }}</span></h2>
          <div class="svc-layout">
            <nav class="side" aria-label="Категории услуг">
              <button type="button" class="side-item" :class="{ on: cat === 'all' }" :aria-current="cat === 'all'" @click="pickCat('all')">
                <LayoutGrid aria-hidden="true" /><span>Все услуги</span><em>{{ catalog.length }}</em>
              </button>
              <button type="button" class="side-item picked" :class="{ on: cat === 'picked' }" :disabled="!selectedCount" :aria-current="cat === 'picked'" @click="pickCat('picked')">
                <ListChecks aria-hidden="true" /><span>Выбрано</span><b v-if="selectedCount">{{ selectedCount }}</b><em v-else>0</em>
              </button>
              <span class="side-sep" aria-hidden="true"></span>
              <button v-for="(title, k) in categories" :key="k" type="button" class="side-item" :class="{ on: cat === k }" :aria-current="cat === k" @click="pickCat(String(k))">
                <component :is="catIcons[String(k)] ?? Package" aria-hidden="true" /><span>{{ title }}</span>
                <b v-if="countIn(String(k))">{{ countIn(String(k)) }}</b><em v-else>{{ totalIn(String(k)) }}</em>
              </button>
            </nav>
            <div class="svc-body">
              <label class="search"><Search aria-hidden="true" /><input v-model="query" type="search" placeholder="Найти услугу: точка сети, MikroTik, чистка…" aria-label="Найти услугу" /><button v-if="query" type="button" class="clear" aria-label="Очистить" @click="query = ''"><X aria-hidden="true" /></button></label>
              <p v-if="!grouped.length" class="empty">{{ cat === 'picked' ? 'Пока ничего не выбрано.' : 'Ничего не найдено. Попробуйте другое слово.' }}</p>
              <div v-for="g in grouped" :key="g.key" class="grp">
                <h3>{{ g.title }}</h3>
                <ul>
                  <li v-for="i in g.items" :key="i.code" class="svc" :class="{ picked: (qty[i.code] ?? 0) > 0 }">
                    <div class="svc-main">
                      <b>{{ nameOf(i) }}</b>
                      <small v-if="noteOf(i)">{{ noteOf(i) }}</small>
                      <span v-if="i.free_with_tariff || volumeHint(i)" class="tags">
                        <span v-if="i.free_with_tariff" class="tag ok">на тарифе бесплатно</span>
                        <span v-if="volumeHint(i)" class="tag">{{ volumeHint(i) }}</span>
                      </span>
                    </div>
                    <div class="svc-price"><b>{{ i.from ? 'от ' : '' }}{{ priceOf(i) }}</b><small>за {{ i.unit }}</small></div>
                    <div class="svc-qty">
                      <button v-if="!(qty[i.code] > 0)" type="button" class="add icon-add" :aria-label="'Добавить: ' + nameOf(i)" title="Добавить" @click="add(i)"><Plus aria-hidden="true" /></button>
                      <template v-else>
                        <div class="stepper">
                          <button type="button" aria-label="Меньше" @click="step(i, -1)"><Minus aria-hidden="true" /></button>
                          <input :value="qty[i.code]" type="number" min="0" step="1" inputmode="decimal" :aria-label="'Количество: ' + nameOf(i)" @change="setQty(i.code, Number(($event.target as HTMLInputElement).value))" />
                          <button type="button" aria-label="Больше" @click="step(i, 1)"><Plus aria-hidden="true" /></button>
                        </div>
                        <button v-if="i.per_pc && autoQty(i) > 0 && qty[i.code] !== autoQty(i)" type="button" class="all-pc" @click="setQty(i.code, autoQty(i))">{{ OVER[i.code] ? `на ${autoQty(i)} ПК сверх ${OVER[i.code]}` : `на все ${pcs} ПК` }}</button>
                      </template>
                    </div>
                  </li>
                </ul>
              </div>
            </div>
          </div>
        </section>

        <!-- 4. Tariff -->
        <section class="card">
          <h2><span class="num">4</span>Абонентское обслуживание</h2>
          <div class="tariffs">
            <button v-for="tr in tariffs" :key="tr.code" type="button" class="tariff" :class="{ on: tariff === tr.code }" :aria-pressed="tariff === tr.code" @click="tariff = tr.code">
              <span v-if="recommended === tr.code" class="reco"><Sparkles aria-hidden="true" />Подходит для {{ pcs }} ПК</span>
              <span class="t-name">{{ tr.name }}<i class="radio"><Check v-if="tariff === tr.code" aria-hidden="true" /></i></span>
              <span class="t-price">{{ usd(monthlyOf(tr)) }}<small>/мес</small></span>
              <span class="t-uzs">≈ {{ uzs(toUzs(monthlyOf(tr))) }}</span>
              <span class="t-formula">{{ usd(tr.base_usd) }} за клуб + {{ usd(tr.per_pc_usd) }} × {{ pcs || 0 }} ПК</span>
              <ul><li v-for="f in tr.features" :key="f"><Check aria-hidden="true" />{{ f }}</li></ul>
            </button>
            <button type="button" class="tariff none" :class="{ on: tariff === null }" :aria-pressed="tariff === null" @click="tariff = null">
              <span class="t-name">Без абонентки<i class="radio"><Check v-if="tariff === null" aria-hidden="true" /></i></span>
              <span class="t-price">$0<small>/мес</small></span>
              <span class="t-formula">Только работы по прайсу — без скидки {{ subscriberPct }}% и бесплатных обновлений.</span>
            </button>
          </div>
        </section>
      </div>

      <!-- Summary -->
      <aside class="summary" :class="{ open: sheet }" aria-label="Итог">
        <div class="sum-card">
          <div class="sum-head"><h2>Итог</h2><span v-if="loading" class="dot" aria-label="Считаем"></span><button type="button" class="close-sheet" aria-label="Свернуть" @click="sheet = false"><ChevronDown aria-hidden="true" /></button></div>
          <p v-if="failed" class="err">Не удалось пересчитать. Проверьте связь — расчёт повторится при следующем изменении.</p>

          <template v-if="result && t">
            <div v-if="result.equipment.lines.length" class="block">
              <div class="b-title">Оборудование</div>
              <div class="sline"><span>{{ result.equipment.lines.length }} позиций<small v-if="result.equipment.missing">{{ result.equipment.missing }} — цена по запросу</small></span><b>{{ usd(result.equipment.total) }}</b></div>
            </div>
            <div v-if="result.lines.length" class="block">
              <div class="b-title">Работы и услуги</div>
              <div v-for="l in result.lines" :key="l.code" class="sline item">
                <span>{{ l.name }}<small>{{ l.qty.toLocaleString('ru-RU') }} {{ l.unit }}<template v-if="l.free"> · {{ l.free }}</template><template v-for="n in l.notes" :key="n"> · {{ n }}</template></small></span>
                <b v-if="l.free" class="free">бесплатно</b>
                <b v-else><s v-if="l.sub_off">{{ usd(l.list_usd) }}</s>{{ l.from ? 'от ' : '' }}{{ usd(l.sum_usd) }}</b>
              </div>
              <div v-if="result.subscriber_pct && t.once_benefits" class="sline off"><span>Скидка {{ result.subscriber_pct }}% абонентам и бесплатные позиции</span><b>−{{ usd(t.once_benefits) }}</b></div>
              <div v-else-if="t.once_benefits" class="sline off"><span>Бесплатные позиции</span><b>−{{ usd(t.once_benefits) }}</b></div>
              <div v-if="t.once_seller_off" class="sline off"><span>Скидка {{ result.discount }}%</span><b>−{{ usd(t.once_seller_off) }}</b></div>
            </div>
            <div v-if="result.tariff" class="block">
              <div class="b-title">Каждый месяц</div>
              <div class="sline"><span>Тариф «{{ result.tariff.name }}», {{ result.pcs }} ПК</span><b>{{ usd(t.monthly_list) }}</b></div>
              <div v-if="t.monthly_off" class="sline off"><span>Скидка {{ result.discount }}%</span><b>−{{ usd(t.monthly_off) }}</b></div>
            </div>

            <p v-if="!result.tariff && !result.lines.length && !result.equipment.lines.length" class="hint">Выберите тариф или добавьте услуги — итог появится здесь.</p>

            <div class="discount">
              <div class="d-top"><span>Скидка клиенту</span><span class="d-val"><input v-model.number="discount" type="number" min="0" :max="maxDiscount" step="1" aria-label="Скидка, %" />%</span></div>
              <input v-model.number="discount" class="range" type="range" min="0" :max="maxDiscount" step="1" aria-label="Скидка" :style="{ '--p': (discount / maxDiscount * 100) + '%' }" />
              <div class="seg small"><button type="button" :class="{ on: scope === 'once' }" @click="scope = 'once'">на работы</button><button type="button" :class="{ on: scope === 'all' }" :disabled="!tariff" @click="scope = 'all'">и на абонентку</button></div>
            </div>

            <div class="totals">
              <div v-if="result.equipment.lines.length" class="tot"><span>Оборудование{{ t.equipment_missing ? ', без поз. по запросу' : '' }}</span><b>{{ usd(t.equipment) }}</b><small>≈ {{ uzs(t.equipment_uzs) }}</small></div>
              <div v-if="result.lines.length" class="tot"><span>Работы{{ t.has_from ? ', от' : '' }}</span><b>{{ usd(t.once) }}</b><small>≈ {{ uzs(t.once_uzs) }}</small></div>
              <div v-if="result.tariff" class="tot"><span>Каждый месяц</span><b>{{ usd(t.monthly) }}</b><small>≈ {{ uzs(t.monthly_uzs) }}</small></div>
              <div class="tot first"><span>Первый платёж</span><b>{{ usd(t.first) }}</b><small>≈ {{ uzs(t.first_uzs) }}</small></div>
            </div>
            <p v-if="t.saved > 0" class="saved"><Sparkles aria-hidden="true" />Выгода клиента {{ usd(t.saved) }}<template v-if="freeLines.length"> · бесплатно: {{ freeLines.length }}</template></p>
          </template>

          <button v-if="!showComment" type="button" class="link" @click="showComment = true">+ Комментарий в КП</button>
          <label v-else class="comment">Комментарий в КП<textarea v-model="client.comment" rows="3" maxlength="1000" placeholder="Например: работы в ночь с понедельника на вторник"></textarea></label>

          <p v-if="errors.form" class="err">{{ errors.form }}</p>
          <p v-for="(m, k) in errors" v-show="!['form', 'client_name'].includes(String(k))" :key="k" class="err">{{ m }}</p>
          <button type="button" class="save" :disabled="saving" @click="save"><FileText aria-hidden="true" />{{ saving ? 'Сохраняем…' : e ? 'Сохранить изменения' : 'Сформировать КП' }}</button>
          <button type="button" class="link muted" @click="reset">Очистить</button>
        </div>
      </aside>
    </div>

    <!-- Mobile bar -->
    <div class="mbar" :class="{ hidden: sheet }">
      <div><small>Первый платёж</small><b>{{ t ? usd(t.first) : '—' }}</b></div>
      <button type="button" class="button ghost" @click="sheet = true">Итог</button>
      <button type="button" class="save small" :disabled="saving" @click="save">КП</button>
    </div>
    <div v-if="sheet" class="scrim" @click="sheet = false"></div>
    <QuickStart ref="quick" :equipment="equipment" :catalog="catalog" :tariffs="tariffs" :initial-pcs="pcs" @apply="applyQuick" />
  </Shell>
</template>

<style scoped>
.head { display:flex; justify-content:space-between; align-items:flex-end; gap:16px; flex-wrap:wrap; margin-bottom:18px }
.head h1 { margin:0 0 4px } .head p { margin:0; color:var(--muted) }
.quick-btn { min-height:38px; padding:0 16px; border-radius:11px; border:0; background:#c6f432; color:#111; font-weight:700; display:inline-flex; align-items:center; gap:7px; box-shadow:0 0 0 0 rgba(198,244,50,.5); animation:qpulse 2.6s ease-out 1s 2 } .quick-btn svg { width:16px; height:16px } .quick-btn:hover { filter:brightness(1.05) }
@keyframes qpulse { 0% { box-shadow:0 0 0 0 rgba(198,244,50,.55) } 100% { box-shadow:0 0 0 14px rgba(198,244,50,0) } }
.head-side { display:flex; gap:10px; align-items:center; flex-wrap:wrap }
.head-side .button { display:inline-flex; align-items:center; gap:6px } .head-side svg { width:16px; height:16px }
.rate { display:inline-flex; align-items:center; gap:8px; font-size:13px; color:var(--muted); border:1px solid var(--border); border-radius:20px; padding:6px 12px; background:var(--surface) }
.rate i { width:7px; height:7px; border-radius:50%; background:#86ae00; box-shadow:0 0 0 3px rgba(194,246,3,.25) }

.calc { display:grid; grid-template-columns:minmax(0,1fr) 380px; gap:20px; align-items:start }
.steps { display:flex; flex-direction:column; gap:16px; min-width:0 }
.card { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius-card); padding:20px }
.card h2 { display:flex; align-items:center; gap:10px; margin:0 0 16px; font-size:17px }
.num { width:26px; height:26px; border-radius:50%; background:#09090b; color:#c2f603; display:grid; place-items:center; font-size:13px; font-weight:700 }
.pill { margin-left:4px; min-width:22px; height:22px; padding:0 7px; border-radius:11px; background:#c2f603; color:#09090b; font-size:12px; display:inline-grid; place-items:center }

.grid { display:grid; grid-template-columns:1fr 1fr; gap:12px }
.grid label, .comment { display:flex; flex-direction:column; gap:6px; font-size:13px; color:var(--muted); font-weight:500 }
.grid .wide { grid-column:1 / -1 }
.grid input, .comment textarea { font:inherit; font-size:15px; color:var(--text); background:var(--field); border:1px solid var(--border); border-radius:var(--radius-control); padding:10px 12px }
.grid input:focus, .comment textarea:focus { outline:none; border-color:var(--border-strong); box-shadow:0 0 0 3px var(--ring) }
.row2 { display:flex; gap:24px; flex-wrap:wrap; margin-top:16px }
.field { display:flex; flex-direction:column; gap:8px } .lbl { font-size:13px; color:var(--muted); font-weight:500 }
.pcs { display:flex; align-items:center; gap:8px; flex-wrap:wrap }
.pcs input { width:84px; text-align:center; font:inherit; font-size:20px; font-weight:700; font-variant-numeric:tabular-nums; border:1px solid var(--border); border-radius:var(--radius-control); padding:6px; background:var(--field); color:var(--text) }
.round { padding:0; min-height:0; width:38px; height:38px; border-radius:50%; border:1px solid var(--border); background:var(--surface); display:grid; place-items:center; cursor:pointer; color:var(--text) }
.round svg { width:16px; height:16px } .round:hover { background:var(--hover) }
.chips { display:flex; gap:6px; margin-left:6px }
.chips button { min-height:0; border:1px solid var(--border); background:var(--surface); border-radius:20px; padding:6px 12px; font:inherit; font-size:13px; color:var(--muted); cursor:pointer; white-space:nowrap }
.chips button.on { background:#09090b; color:#fafafa; border-color:#09090b }
.seg { display:inline-flex; border:1px solid var(--border); border-radius:12px; padding:3px; background:var(--surface-2, var(--hover)) }
.seg button { min-height:0; border:0; background:none; padding:8px 14px; border-radius:9px; font:inherit; font-size:14px; font-weight:500; color:var(--muted); cursor:pointer }
.seg button.on { background:var(--surface); color:var(--text); box-shadow:0 1px 3px rgba(0,0,0,.12) }
.seg button:disabled { opacity:.45; cursor:not-allowed }
.seg.small button { padding:6px 10px; font-size:12.5px }

.tariffs { display:grid; grid-template-columns:repeat(auto-fit,minmax(230px,1fr)); gap:12px; padding-top:8px }
.tariff.none { grid-column:1/-1; padding-top:14px; padding-bottom:14px } .tariff.none .t-price { display:none }
.tariff { position:relative; text-align:left; display:flex; flex-direction:column; align-items:stretch; justify-content:flex-start; white-space:normal; min-height:0; line-height:1.35; font-weight:400; gap:4px; border:1.5px solid var(--border); border-radius:14px; padding:16px; background:var(--surface); cursor:pointer; font:inherit; color:var(--text); transition:border-color .15s, box-shadow .15s, transform .15s }
.tariff:hover { border-color:var(--border-strong); transform:translateY(-1px); opacity:1 }
.tariff.on { border-color:#9bc400; box-shadow:0 0 0 4px rgba(194,246,3,.22) }
.reco { position:absolute; top:-11px; left:14px; display:inline-flex; align-items:center; gap:4px; background:#c2f603; color:#09090b; font-size:11.5px; font-weight:700; padding:3px 9px; border-radius:20px }
.reco svg { width:12px; height:12px }
.t-name { display:flex; justify-content:space-between; align-items:center; gap:8px; font-weight:700; font-size:15px; width:100% }
.radio { width:20px; height:20px; border-radius:50%; border:1.5px solid var(--border-strong); display:grid; place-items:center }
.tariff.on .radio { background:#c2f603; border-color:#9bc400; color:#09090b } .radio svg { width:13px; height:13px }
.t-price { font-size:30px; font-weight:800; letter-spacing:-.03em; font-variant-numeric:tabular-nums; margin-top:6px }
.t-price small { font-size:14px; font-weight:500; color:var(--muted); margin-left:2px }
.t-uzs { font-size:13px; color:var(--muted); font-variant-numeric:tabular-nums }
.t-formula { font-size:12.5px; color:var(--muted); margin-top:2px }
.tariff ul { list-style:none; margin:10px 0 0; padding:10px 0 0; border-top:1px dashed var(--border); display:flex; flex-direction:column; gap:5px }
.tariff li { display:flex; gap:7px; font-size:12.5px; line-height:1.35 } .tariff li svg { width:14px; height:14px; flex:none; color:#86ae00; margin-top:1px }
.tariff.none { justify-content:flex-start }

.search { display:flex; align-items:center; gap:8px; border:1px solid var(--border); border-radius:12px; padding:0 12px; background:var(--field); height:44px }
.search svg { width:17px; height:17px; color:var(--muted); flex:none }
.search input { flex:1; border:0; background:none; outline:none; font:inherit; font-size:15px; color:var(--text); min-width:0; padding:0; box-shadow:none; height:100% }
.search .clear { border:0; background:none; color:var(--muted); cursor:pointer; display:grid; place-items:center; padding:4px; min-height:0 }
.svc-card { scroll-margin-top:90px }
.svc-layout { display:grid; grid-template-columns:220px minmax(0,1fr); gap:16px; align-items:start }
.side { position:sticky; top:84px; display:flex; flex-direction:column; gap:2px; padding:6px; border:1px solid var(--border); border-radius:14px; background:var(--hover) }
.side-item { display:flex; align-items:center; justify-content:flex-start; gap:10px; width:100%; min-height:40px; padding:8px 10px; border:0; border-radius:10px;
  background:transparent; color:var(--muted); font-size:13.5px; font-weight:500; text-align:left; white-space:normal; line-height:1.25; transition:background .15s, color .15s }
.side-item:hover { background:var(--surface); color:var(--text); opacity:1 }
.side-item.on { background:#09090b; color:#fafafa; box-shadow:0 2px 8px rgba(0,0,0,.18) }
.side-item.on svg { color:#c2f603 }
.side-item span { flex:1; min-width:0 }
.side-item em { font-style:normal; font-size:12px; color:var(--subtle); font-variant-numeric:tabular-nums }
.side-item.on em { color:#a1a1aa }
.side-item b { min-width:20px; height:20px; padding:0 6px; border-radius:10px; background:#c2f603; color:#09090b; font-size:11.5px; display:inline-grid; place-items:center }
.side-item:disabled { opacity:.45; background:transparent }
.side-sep { height:1px; background:var(--border); margin:4px 8px }
.svc-body { min-width:0; display:flex; flex-direction:column }
.svc-body .grp:first-of-type h3 { margin-top:14px }
.grp h3 { font-size:12px; text-transform:uppercase; letter-spacing:.05em; color:var(--muted); margin:16px 0 6px }
.grp ul { list-style:none; margin:0; padding:0; border:1px solid var(--border); border-radius:12px; overflow:hidden }
.svc { display:grid; grid-template-columns:minmax(0,1fr) auto auto; grid-template-areas:'main price qty'; column-gap:14px; row-gap:6px; align-items:center; padding:11px 14px; border-top:1px solid var(--border); transition:background .15s }
.svc:first-child { border-top:0 }
.svc.picked { background:linear-gradient(90deg, rgba(194,246,3,.12), transparent 60%); box-shadow:inset 3px 0 0 #9bc400 }
.svc-main { grid-area:main; display:flex; flex-direction:column; gap:2px; min-width:0; align-self:center } .svc-main b { font-weight:600; font-size:14.5px }
.svc-main small { color:var(--muted); font-size:12.5px; line-height:1.35 }
.tags { display:flex; gap:5px; flex-wrap:wrap; margin-top:3px } .tag { font-size:11px; padding:2px 7px; border-radius:6px; background:var(--hover); color:var(--muted) } .tag.ok { background:var(--success-bg); color:var(--success) }
.svc-price { grid-area:price; text-align:right; display:flex; flex-direction:column; gap:0; align-items:flex-end; white-space:nowrap; align-self:center } .svc-price b { font-variant-numeric:tabular-nums; font-size:14.5px } .svc-price small { color:var(--subtle); font-size:12px }
.svc-qty { grid-area:qty; display:flex; flex-direction:column; align-items:flex-end; gap:4px; align-self:center }
.icon-add { width:36px; height:36px; padding:0 !important; justify-content:center; border-radius:10px } .icon-add svg { width:18px !important; height:18px !important }
.add { min-height:0; display:inline-flex; align-items:center; gap:5px; border:1px solid var(--border); background:var(--surface); border-radius:10px; padding:7px 12px; font:inherit; font-size:13.5px; font-weight:600; cursor:pointer; color:var(--text) }
.add:hover { border-color:#9bc400; background:rgba(194,246,3,.1) } .add svg { width:15px; height:15px }
.stepper { display:inline-flex; align-items:center; border:1px solid #9bc400; border-radius:10px; overflow:hidden; background:var(--surface) }
.stepper button { width:32px; height:34px; min-height:0; padding:0; border-radius:0; border:0; background:none; display:grid; place-items:center; cursor:pointer; color:var(--text) } .stepper button:hover { background:var(--hover) }
.stepper svg { width:14px; height:14px }
.stepper input { width:52px; text-align:center; border:0; background:none; font:inherit; font-weight:700; font-variant-numeric:tabular-nums; color:var(--text); padding:0; height:34px; box-shadow:none; -moz-appearance:textfield }
.stepper input::-webkit-inner-spin-button { -webkit-appearance:none }
.all-pc { min-height:0; border:0; background:none; color:var(--accent-text); font:inherit; font-size:12px; cursor:pointer; padding:0; text-decoration:underline; text-underline-offset:2px }
.empty { color:var(--muted); padding:20px 0; text-align:center }

.summary { position:sticky; top:84px }
.sum-card { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius-card); padding:18px; display:flex; flex-direction:column; gap:12px; max-height:calc(100dvh - 100px); overflow-y:auto; scrollbar-width:none; box-shadow:0 10px 30px rgba(9,9,11,.06) }
.sum-card::-webkit-scrollbar { display:none }
.sum-head { display:flex; align-items:center; gap:8px } .sum-head h2 { margin:0; font-size:17px; flex:1 }
.dot { width:8px; height:8px; border-radius:50%; background:#9bc400; animation:pulse 1s infinite } @keyframes pulse { 50% { opacity:.3 } }
.close-sheet { display:none; min-height:0; padding:0 }
.block { display:flex; flex-direction:column; gap:6px; padding-bottom:10px; border-bottom:1px dashed var(--border) }
.b-title { font-size:11.5px; text-transform:uppercase; letter-spacing:.05em; color:var(--muted); font-weight:600 }
.sline { display:flex; justify-content:space-between; gap:12px; font-size:13.5px } .sline > span { min-width:0 } .sline b { white-space:nowrap; font-variant-numeric:tabular-nums }
.sline small { display:block; color:var(--subtle); font-size:11.5px } .sline s { color:var(--subtle); font-weight:400; margin-right:5px }
.sline.off { color:var(--success) } .free { color:var(--success) }
.hint { color:var(--muted); font-size:13.5px; margin:0 }
.discount { display:flex; flex-direction:column; gap:8px; padding:12px; border-radius:12px; background:var(--hover) }
.d-top { display:flex; justify-content:space-between; align-items:center; font-size:13.5px; font-weight:600 }
.d-val { display:inline-flex; align-items:center; gap:2px; font-weight:700 }
.d-val input { width:48px; text-align:right; font:inherit; font-weight:700; border:1px solid var(--border); border-radius:8px; padding:3px 6px; background:var(--surface); color:var(--text) }
.discount .range { -webkit-appearance:none; appearance:none; width:100%; height:6px !important; min-height:0 !important; padding:0 !important; margin:6px 0; border:0 !important; border-radius:3px; box-shadow:none !important; background:linear-gradient(90deg,#9bc400 var(--p),var(--border-strong) var(--p)) !important; outline:none; cursor:pointer }
.discount .range::-webkit-slider-thumb { -webkit-appearance:none; appearance:none; width:20px; height:20px; border-radius:50%; background:#09090b; border:3px solid #c2f603; box-shadow:0 1px 4px rgba(0,0,0,.3) }
.discount .range::-moz-range-thumb { width:16px; height:16px; border-radius:50%; background:#09090b; border:3px solid #c2f603 }
.discount .range:focus-visible { box-shadow:0 0 0 3px var(--ring) !important }
.totals { display:flex; flex-direction:column; gap:8px }
.tot { display:grid; grid-template-columns:1fr auto; align-items:baseline; padding:10px 12px; border-radius:12px; background:var(--hover) }
.tot span { font-size:13px; color:var(--muted) } .tot b { font-size:20px; font-variant-numeric:tabular-nums; letter-spacing:-.02em } .tot small { grid-column:1 / -1; text-align:right; color:var(--muted); font-size:12px; font-variant-numeric:tabular-nums }
.tot.first { background:#09090b; color:#fafafa } .tot.first span, .tot.first small { color:#a1a1aa } .tot.first b { color:#c2f603; font-size:26px }
.saved { display:flex; align-items:center; gap:6px; margin:0; font-size:13px; color:var(--success) } .saved svg { width:15px; height:15px }
.link { min-height:0; border:0; background:none; padding:0; font:inherit; font-size:13.5px; color:var(--text); text-decoration:underline; text-underline-offset:3px; cursor:pointer; align-self:flex-start } .link.muted { color:var(--muted); align-self:center }
.save { display:inline-flex; justify-content:center; align-items:center; gap:8px; border:0; border-radius:12px; background:#c2f603; color:#09090b; font:inherit; font-size:15.5px; font-weight:700; padding:13px; cursor:pointer; transition:transform .12s, filter .15s }
.save:hover { filter:brightness(.96) } .save:active { transform:scale(.98) } .save:disabled { opacity:.6 } .save svg { width:18px; height:18px }
.err { color:var(--error); font-size:12.5px; margin:0 }
.mbar, .scrim { display:none }
.pill.dark { background:#09090b; color:#c2f603; width:auto; padding:0 9px }
.eq-pick { display:flex; flex-direction:column; gap:14px }
.eq-pick-head { display:flex; align-items:center; gap:14px }
.eq-pick-head > div { flex:1; min-width:0 } .eq-pick-head b { font-size:15px } .eq-pick-head p { margin:3px 0 0; color:var(--muted); font-size:13px; line-height:1.45 }
.eq-pick-ico { width:42px; height:42px; border-radius:12px; display:grid; place-items:center; flex:none; background:color-mix(in srgb, #c6f432 14%, transparent); color:#9bc400 } .eq-pick-ico svg { width:22px; height:22px }
.eq-quick { min-height:36px; padding:0 14px; border-radius:10px; flex:none; background:transparent; color:var(--text); border:1px solid var(--border); font-weight:600; font-size:13.5px; display:inline-flex; align-items:center; gap:7px }
.eq-quick svg { width:15px; height:15px; color:#9bc400 } .eq-quick:hover { border-color:#9bc400; background:color-mix(in srgb, #c6f432 8%, transparent) }
.eq-tiles { display:grid; grid-template-columns:repeat(5, minmax(0,1fr)); gap:10px }
.eq-tile { all:unset; box-sizing:border-box; cursor:pointer; position:relative; display:flex; flex-direction:column; gap:10px; padding:14px 14px 13px; min-width:0;
  border-radius:16px; border:1.5px solid var(--border); background:var(--surface); transition:border-color .18s, transform .18s, box-shadow .18s, background .18s }
.eq-tile:hover { border-color:color-mix(in srgb, #9bc400 70%, var(--border)); transform:translateY(-2px); box-shadow:0 10px 24px -14px rgba(0,0,0,.6) }
.eq-tile:focus-visible { outline:2px solid #c6f432; outline-offset:2px }
.eq-tile:disabled { opacity:.55; cursor:progress; transform:none }
.eq-tile.reco { border-color:#9bc400; background:linear-gradient(160deg, color-mix(in srgb, #c6f432 13%, var(--surface)), var(--surface) 70%) }
.tile-top { display:flex; justify-content:space-between; align-items:flex-start; min-height:22px }
.rack { display:flex; flex-direction:column-reverse; gap:2px; width:22px; padding:3px; border-radius:5px; border:1px solid var(--border) }
.rack i { display:block; height:2px; border-radius:2px; background:var(--border) } .rack i.on { background:var(--muted) }
.eq-tile.reco .rack { border-color:#9bc400 } .eq-tile.reco .rack i.on { background:#9bc400 }
.tile-pill { width:22px; height:22px; border-radius:50%; background:#c6f432; color:#111; display:grid; place-items:center; box-shadow:0 0 0 4px color-mix(in srgb, #c6f432 22%, transparent) } .tile-pill svg { width:13px; height:13px; stroke-width:3 }
.tile-n { display:flex; align-items:baseline; gap:5px } .tile-n b { font-size:clamp(22px, 2.2vw, 30px); font-weight:800; letter-spacing:-.03em; line-height:1; font-variant-numeric:tabular-nums } .tile-n small { font-size:13px; color:var(--muted); font-weight:600 }
.tile-spec { display:flex; flex-direction:column; gap:1px; font-size:12px; line-height:1.4; color:var(--muted); min-width:0 } .tile-spec b { color:var(--text); font-weight:600; font-size:12.5px } .tile-spec > * { overflow:hidden; text-overflow:ellipsis }
.eq-checks { border:1px solid color-mix(in srgb, var(--warning) 45%, transparent); background:color-mix(in srgb, var(--warning) 8%, transparent); border-radius:12px; padding:10px 14px; display:flex; flex-direction:column; gap:6px }
.eq-checks b { display:flex; align-items:center; gap:7px; font-size:13.5px } .eq-checks b svg { width:16px; height:16px; color:var(--warning) }
.eq-checks ul { margin:0; padding-left:18px; display:flex; flex-direction:column; gap:3px; font-size:13px }
.eq-checks li[data-level="error"] { color:var(--error); font-weight:600 }
.eq-ok { display:flex; align-items:center; gap:7px; margin:0; font-size:13px; color:var(--success) } .eq-ok svg { width:16px; height:16px; flex:none }
.eq-top { display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap }
.eq-right { display:flex; align-items:center; gap:16px; flex-wrap:wrap }
.srv-toggle { display:inline-flex; align-items:center; gap:8px; font-size:13px; color:var(--muted, #9a9a9a); cursor:pointer } .srv-toggle input { width:16px !important; height:16px; min-height:0; margin:0; accent-color:#c6f432 }
.eq-top .seg { max-width:100%; overflow-x:auto; scrollbar-width:none; flex-wrap:nowrap } .eq-top .seg::-webkit-scrollbar { display:none } .eq-top .seg button { flex:none }
.eq-notes { list-style:none; margin:12px 0 0; padding:10px 12px; border-radius:12px; background:var(--hover); display:flex; flex-direction:column; gap:5px }
.eq-notes li { display:flex; gap:7px; font-size:13px; color:var(--muted) } .eq-notes svg { width:15px; height:15px; flex:none; margin-top:2px; color:#86ae00 }
.eq-grp h3 { font-size:12px; text-transform:uppercase; letter-spacing:.05em; color:var(--muted); margin:16px 0 6px } .eq-grp h3 small { text-transform:none; letter-spacing:0; font-weight:400 }
.eq-grp ul { list-style:none; margin:0; padding:0; border:1px solid var(--border); border-radius:12px; overflow:hidden }
.eq-line { display:grid; grid-template-columns:minmax(0,1fr) auto auto; gap:14px; align-items:center; padding:10px 14px; border-top:1px solid var(--border) } .eq-line:first-child { border-top:0 }
.eq-main { display:flex; flex-direction:column; gap:1px; min-width:0 } .kind { color:var(--subtle); font-size:11.5px; text-transform:uppercase; letter-spacing:.04em }
.swap { position:relative; display:inline-flex; align-items:center; max-width:100% }
.swap select { width:auto !important; min-height:0; appearance:none; -webkit-appearance:none; font:inherit; font-size:14.5px; font-weight:600; color:var(--text); background:transparent; border:1px dashed transparent; border-radius:8px; padding:2px 26px 2px 6px; margin-left:-6px; cursor:pointer; max-width:100%; text-overflow:ellipsis }
.swap select:hover, .swap select:focus { border-color:var(--border-strong); background:var(--hover); outline:none }
.swap svg { position:absolute; right:6px; width:15px; height:15px; color:var(--muted); pointer-events:none }
.specs { color:var(--muted); font-size:12.5px; line-height:1.35 }
.eq-price { display:flex; flex-direction:column; align-items:flex-end; white-space:nowrap; font-variant-numeric:tabular-nums } .eq-price small { color:var(--muted); font-size:12px }
.ask { font-size:12.5px; color:var(--warning); background:var(--warning-bg); padding:2px 8px; border-radius:6px }
.stepper.sm button { width:28px; height:30px } .stepper.sm input { width:40px; height:30px }
.eq-foot { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-top:14px }
.eq-foot .ok { display:inline-flex; gap:6px; align-items:center; color:var(--success); font-size:13.5px } .eq-foot .ok svg { width:16px; height:16px }
.eq-total { font-size:14px; color:var(--muted) } .eq-total b { color:var(--text); font-size:18px; font-variant-numeric:tabular-nums } .eq-total small { margin-left:6px; color:var(--warning) }

@media (max-width:1360px) {
  .svc-layout { grid-template-columns:1fr; gap:12px }
  .side { position:static; flex-direction:row; overflow-x:auto; scrollbar-width:none; padding:4px; gap:4px; -webkit-mask-image:linear-gradient(90deg,#000 92%,transparent) }
  .side::-webkit-scrollbar { display:none }
  .side-item { width:auto; flex:none; white-space:nowrap; min-height:36px; padding:6px 12px }
  .side-item em { display:none } .side-sep { display:none }
}
@media (max-width:1000px) {
  .calc { grid-template-columns:1fr }
  .summary { position:fixed; left:0; right:0; bottom:0; top:auto; z-index:60; transform:translateY(105%); transition:transform .25s ease }
  .summary.open { transform:none }
  .sum-card { border-radius:20px 20px 0 0; max-height:85dvh; box-shadow:0 -10px 40px rgba(0,0,0,.25) }
  .close-sheet { display:grid; place-items:center; border:0; background:var(--hover); width:32px; height:32px; border-radius:50%; cursor:pointer; color:var(--text) } .close-sheet svg { width:18px; height:18px }
  .scrim { display:block; position:fixed; inset:0; background:rgba(0,0,0,.4); z-index:55 }
  .mbar { display:flex; align-items:center; gap:10px; position:fixed; left:12px; right:12px; bottom:12px; z-index:50; padding:10px 12px; background:#09090b; color:#fafafa; border-radius:16px; box-shadow:0 10px 30px rgba(0,0,0,.3) }
  .mbar.hidden { display:none }
  .mbar div { flex:1; display:flex; flex-direction:column } .mbar small { color:#a1a1aa; font-size:11.5px } .mbar b { color:#c2f603; font-size:19px; font-variant-numeric:tabular-nums }
  .mbar .button { color:#fafafa; border-color:#3f3f46 } .save.small { padding:10px 16px; font-size:14px }
  .steps { padding-bottom:90px }
}
@media (max-width:700px) {
  .eq-tiles { grid-template-columns:repeat(2, minmax(0,1fr)) } .eq-tile:last-child:nth-child(odd) { grid-column:1 / -1 } .eq-pick-head { flex-wrap:wrap } .eq-quick { width:100%; justify-content:center } .eq-line { grid-template-columns:1fr auto; } .eq-main { grid-column:1 / -1 }
  .grid { grid-template-columns:1fr } .tariffs { grid-template-columns:1fr }
  .svc { grid-template-columns:1fr auto; grid-template-areas:'main main' 'price qty' } .svc-price { align-items:flex-start; flex-direction:row; gap:5px; align-self:center } .svc-qty { flex-direction:row; align-items:center; align-self:center }
  .card { padding:16px } .chips { margin-left:0 }
}
@media (prefers-reduced-motion: reduce) { .tariff, .summary, .save { transition:none } .dot { animation:none } }
</style>
