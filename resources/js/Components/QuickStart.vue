<script setup lang="ts">
/**
 * Quick start for sellers: three questions about the club (PCs, games, growth), then a ready
 * project — server, switches, router, rack, power, cabling, works and service — as a checklist.
 * Whatever is ticked goes into the calculator.
 */
import { computed, reactive, ref } from 'vue';
import { Cable, Check, ChevronLeft, Gamepad2, HardDrive, Monitor, Network, Router, ShieldCheck, Sparkles, TrendingUp, Wrench, X, Zap, Archive } from 'lucide-vue-next';

type EqItem = { code: string; kind: string; brand: string; model: string; specs: string | null; price_usd: number | null };
type Item = { code: string; name: string; unit: string; price_usd: number | null; price_uzs: number | null; from: boolean };
type Tariff = { code: string; name: string; base_usd: number; per_pc_usd: number };
type EqLine = { code: string; qty: number; group: 'server' | 'network' | 'power' };
type Preset = { size: number; pcs: number; target: number; servers: number; ports: number; points: number; lines: EqLine[]; works: { code: string; qty: number }[]; notes: string[] };
export type QuickResult = { pcs: number; tariff: string | null; preset: Preset; lines: EqLine[]; works: { code: string; qty: number }[] };

const props = defineProps<{ equipment: EqItem[]; catalog: Item[]; tariffs: Tariff[]; initialPcs: number; currency?: 'usd' | 'uzs'; rate?: number }>();
const emit = defineEmits<{ apply: [QuickResult] }>();

const dialog = ref<HTMLDialogElement | null>(null);
const step = ref<1 | 2>(1);
const loading = ref(false);
const error = ref('');
const form = reactive({ pcs: 50, games: 50, grow: false, future: 70 });
const preset = ref<Preset | null>(null);
const picked = reactive<Record<string, boolean>>({});
const tariffPick = ref<string | null>('service');

function open() {
  form.pcs = props.initialPcs > 0 ? props.initialPcs : 50;
  form.future = Math.max(form.future, form.pcs + 20);
  step.value = 1; error.value = '';
  dialog.value?.showModal();
}
defineExpose({ open });

const usd = (v: number) => props.currency === 'uzs' && props.rate ? (Math.round(v * props.rate / 1000) * 1000).toLocaleString('ru-RU') + ' сум' : '$' + Math.round(v).toLocaleString('ru-RU');
const eqItem = (code: string) => props.equipment.find(i => i.code === code);
const svc = (code: string) => props.catalog.find(i => i.code === code);

/* Equipment blocks the seller ticks: each takes the lines of its kinds. */
const BLOCKS: { key: string; title: string; icon: unknown; kinds: string[] }[] = [
  { key: 'server', title: 'Сервер CCBoot / iCafeCloud', icon: HardDrive, kinds: ['motherboard', 'cpu', 'cooler', 'ram', 'ssd_sys', 'ssd_img', 'ssd_game', 'ssd_wb', 'ssd_save', 'nic', 'case', 'psu'] },
  { key: 'switch', title: 'Коммутаторы Pixietech', icon: Network, kinds: ['switch_access', 'switch_core'] },
  { key: 'router', title: 'Роутер MikroTik', icon: Router, kinds: ['router'] },
  { key: 'cable', title: 'Кабель и подключение', icon: Cable, kinds: ['cable'] },
  { key: 'rack', title: 'Шкаф и патч-панели', icon: Archive, kinds: ['rack'] },
  { key: 'ups', title: 'ИБП для сервера и сети', icon: Zap, kinds: ['ups'] },
];
const blocks = computed(() => {
  const p = preset.value; if (!p) return [];
  return BLOCKS.map(b => {
    const lines = p.lines.filter(l => b.kinds.includes(eqItem(l.code)?.kind ?? ''));
    let sum = 0, missing = 0;
    for (const l of lines) { const pr = eqItem(l.code)?.price_usd; if (pr && pr > 0) sum += pr * l.qty; else missing++; }
    return { ...b, lines, sum, missing, summary: summaryOf(b.key, lines) };
  }).filter(b => b.lines.length);
});
function summaryOf(key: string, lines: EqLine[]) {
  const name = (l: EqLine) => { const i = eqItem(l.code); return i ? `${i.brand !== '—' ? i.brand + ' ' : ''}${i.model}` : l.code; };
  const q = (l: EqLine) => (l.qty > 1 ? `${l.qty} × ` : '');
  const ofKind = (k: string) => lines.filter(l => eqItem(l.code)?.kind === k);
  if (key === 'server') {
    const ram = ofKind('ram').reduce((s, l) => s + l.qty * (parseInt(eqItem(l.code)?.model.match(/(\d+) ГБ/)?.[1] ?? '0', 10)), 0);
    const games = ofKind('ssd_game').map(l => q(l) + (eqItem(l.code)?.model ?? '')).join(' + ');
    return [ofKind('motherboard').map(name)[0], ofKind('cpu').map(name)[0], ram ? `${ram} ГБ DDR5` : '', games ? `игры: ${games}` : '', 'writeback: ' + ofKind('ssd_wb').map(l => q(l) + eqItem(l.code)?.model).join(', ')].filter(Boolean).join(' · ');
  }
  return lines.map(l => q(l) + name(l)).join(' · ');
}
const workRows = computed(() => (preset.value?.works ?? []).map(w => ({ ...w, item: svc(w.code) })).filter(w => w.item));
const workPrice = (w: { qty: number; item?: Item }) => w.item?.price_usd != null ? usd(w.item.price_usd * w.qty) : '';
const recommendedTariff = computed(() => form.pcs >= 60 ? 'priority' : 'service');
const monthly = (t: Tariff) => t.base_usd + form.pcs * t.per_pc_usd;

const totalEq = computed(() => blocks.value.filter(b => picked['eq:' + b.key]).reduce((s, b) => s + b.sum, 0));
const missingEq = computed(() => blocks.value.filter(b => picked['eq:' + b.key]).reduce((s, b) => s + b.missing, 0));
const pickedCount = computed(() => Object.values(picked).filter(Boolean).length + (tariffPick.value ? 1 : 0));

async function build() {
  if (!(form.pcs > 0)) { error.value = 'Укажите количество ПК'; return; }
  loading.value = true; error.value = '';
  try {
    const qs = new URLSearchParams({ pcs: String(form.pcs) });
    if (form.games > 0) qs.set('games', String(form.games));
    if (form.grow && form.future > form.pcs) qs.set('future', String(form.future));
    const r = await fetch('/sales/equipment/preset?' + qs, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!r.ok) throw new Error();
    preset.value = await r.json();
    for (const k of Object.keys(picked)) delete picked[k];
    for (const b of blocks.value) picked['eq:' + b.key] = true;
    for (const w of workRows.value) picked['w:' + w.code] = true;
    tariffPick.value = recommendedTariff.value;
    step.value = 2;
  } catch { error.value = 'Не удалось подобрать сборку. Попробуйте ещё раз.'; }
  finally { loading.value = false; }
}

function apply() {
  const p = preset.value; if (!p) return;
  const keep = new Set(blocks.value.filter(b => picked['eq:' + b.key]).flatMap(b => b.lines.map(l => l.code)));
  emit('apply', { pcs: form.pcs, tariff: tariffPick.value, preset: p, lines: p.lines.filter(l => keep.has(l.code)),
    works: p.works.filter(w => picked['w:' + w.code]) });
  dialog.value?.close();
}
const setAll = (v: boolean) => { for (const k of Object.keys(picked)) picked[k] = v; };
</script>

<template>
  <Teleport to="body">
    <dialog ref="dialog" class="qs" aria-labelledby="qs-title" @click="($event.target === dialog) && dialog?.close()">
      <header class="qs-head">
        <button v-if="step === 2" type="button" class="icon" aria-label="Назад к вопросам" @click="step = 1"><ChevronLeft aria-hidden="true" /></button>
        <div class="qs-title"><span class="spark"><Sparkles aria-hidden="true" /></span><div><h2 id="qs-title">Quick start</h2><small>{{ step === 1 ? 'Три вопроса — и проект клуба готов' : `Проект на ${form.pcs} ПК — отметьте, что нужно клиенту` }}</small></div></div>
        <div class="dots" aria-hidden="true"><i :class="{ on: step >= 1 }"></i><i :class="{ on: step === 2 }"></i></div>
        <button type="button" class="icon" aria-label="Закрыть" @click="dialog?.close()"><X aria-hidden="true" /></button>
      </header>

      <!-- Step 1: questions -->
      <form v-if="step === 1" class="qs-body" @submit.prevent="build">
        <fieldset class="q">
          <legend><Monitor aria-hidden="true" />Сколько ПК в клубе?</legend>
          <div class="q-row">
            <input v-model.number="form.pcs" type="number" min="1" max="5000" inputmode="numeric" class="big" aria-label="Количество ПК" />
            <div class="chips"><button v-for="n in [30, 50, 70, 100, 150, 200]" :key="n" type="button" :class="{ on: form.pcs === n }" @click="form.pcs = n">{{ n }}</button></div>
          </div>
        </fieldset>
        <fieldset class="q">
          <legend><Gamepad2 aria-hidden="true" />Сколько игр будет на сервере?</legend>
          <div class="q-row">
            <input v-model.number="form.games" type="number" min="1" max="2000" inputmode="numeric" class="big" aria-label="Количество игр" />
            <div class="chips"><button v-for="n in [20, 50, 80, 120, 200]" :key="n" type="button" :class="{ on: form.games === n }" @click="form.games = n">{{ n }}</button></div>
          </div>
          <small class="hint">≈ {{ (form.games * 0.07).toFixed(1) }} ТБ под игры с запасом на обновления — от этого зависит диск сервера.</small>
        </fieldset>
        <fieldset class="q">
          <legend><TrendingUp aria-hidden="true" />Клуб будет расширяться?</legend>
          <div class="seg">
            <button type="button" :class="{ on: !form.grow }" @click="form.grow = false">Нет, ровно {{ form.pcs || 0 }} ПК</button>
            <button type="button" :class="{ on: form.grow }" @click="form.grow = true; form.future = Math.max(form.future, (form.pcs || 0) + 20)">Да, добавим ПК позже</button>
          </div>
          <div v-if="form.grow" class="q-row grow">
            <span>До скольких ПК вырастет:</span>
            <input v-model.number="form.future" type="number" :min="form.pcs + 1" max="5000" inputmode="numeric" class="mid" aria-label="ПК после расширения" />
            <small class="hint">Сервер, коммутаторы, роутер и шкаф берём с запасом — докупать не придётся. Кабель и точки — на {{ form.pcs }} ПК сейчас.</small>
          </div>
        </fieldset>
        <p v-if="error" class="err" role="alert">{{ error }}</p>
        <footer class="qs-foot">
          <button type="submit" class="cta" :disabled="loading"><Sparkles aria-hidden="true" />{{ loading ? 'Подбираю…' : 'Подобрать оборудование и работы' }}</button>
        </footer>
      </form>

      <!-- Step 2: checklist -->
      <div v-else-if="preset" class="qs-body">
        <ul class="notes"><li v-for="n in preset.notes" :key="n">{{ n }}</li></ul>
        <div class="sec-head"><h3>Оборудование</h3><span><button type="button" class="link" @click="setAll(true)">Выбрать всё</button> · <button type="button" class="link" @click="setAll(false)">Снять всё</button></span></div>
        <label v-for="b in blocks" :key="b.key" class="opt" :class="{ on: picked['eq:' + b.key] }">
          <input v-model="picked['eq:' + b.key]" type="checkbox" />
          <span class="box"><Check aria-hidden="true" /></span>
          <component :is="b.icon" class="ico" aria-hidden="true" />
          <span class="opt-main"><b>{{ b.title }}</b><small>{{ b.summary }}</small></span>
          <span class="opt-price"><b v-if="b.sum">{{ usd(b.sum) }}</b><small v-if="b.missing" class="warn">{{ b.missing }} поз. по запросу</small></span>
        </label>

        <div class="sec-head"><h3>Работы</h3></div>
        <label v-for="w in workRows" :key="w.code" class="opt compact" :class="{ on: picked['w:' + w.code] }">
          <input v-model="picked['w:' + w.code]" type="checkbox" />
          <span class="box"><Check aria-hidden="true" /></span>
          <Wrench class="ico" aria-hidden="true" />
          <span class="opt-main"><b>{{ w.item!.name }}</b><small>{{ w.qty }} {{ w.item!.unit }}</small></span>
          <span class="opt-price"><b>{{ w.item!.from ? 'от ' : '' }}{{ workPrice(w) }}</b></span>
        </label>

        <div class="sec-head"><h3>Обслуживание клуба</h3></div>
        <div class="tariffs">
          <button v-for="t in tariffs" :key="t.code" type="button" class="tar" :class="{ on: tariffPick === t.code }" @click="tariffPick = tariffPick === t.code ? null : t.code">
            <ShieldCheck aria-hidden="true" /><span><b>«{{ t.name }}»</b><small>{{ usd(monthly(t)) }} в месяц<template v-if="t.code === recommendedTariff"> · подходит</template></small></span>
          </button>
          <button type="button" class="tar" :class="{ on: !tariffPick }" @click="tariffPick = null"><X aria-hidden="true" /><span><b>Без абонентки</b><small>только разовые работы</small></span></button>
        </div>

        <footer class="qs-foot sticky">
          <div class="sum"><small>Оборудование</small><b>{{ usd(totalEq) }}</b><small v-if="missingEq" class="warn">+ {{ missingEq }} поз. по запросу</small></div>
          <button type="button" class="cta" :disabled="!pickedCount" @click="apply"><Check aria-hidden="true" />Перенести в калькулятор</button>
        </footer>
      </div>
    </dialog>
  </Teleport>
</template>

<style scoped>
.qs { position:fixed; inset:0; margin:auto; width:min(760px, 96vw); max-height:92dvh; padding:0; border:1px solid var(--border); border-radius:20px; background:var(--surface); color:var(--text); box-shadow:0 30px 80px rgba(0,0,0,.45); overflow:clip }
.qs[open] { display:flex; flex-direction:column; animation:qs-in .22s cubic-bezier(.2,.8,.2,1) }
.qs::backdrop { background:rgba(0,0,0,.6); backdrop-filter:blur(3px) }
@keyframes qs-in { from { opacity:0; transform:translateY(12px) scale(.98) } to { opacity:1; transform:none } }
.qs-head { display:flex; align-items:center; gap:12px; padding:16px 20px; border-bottom:1px solid var(--border); flex-shrink:0 }
.qs-title { display:flex; align-items:center; gap:12px; flex:1; min-width:0 }
.qs-title h2 { margin:0; font-size:18px } .qs-title small { color:var(--muted); font-size:13px }
.spark { width:38px; height:38px; border-radius:12px; display:grid; place-items:center; background:#c6f432; color:#111; flex:none } .spark svg { width:20px; height:20px }
.dots { display:flex; gap:6px } .dots i { width:22px; height:4px; border-radius:4px; background:var(--border) } .dots i.on { background:#c6f432 }
.icon { min-height:0; width:36px; height:36px; padding:0; border-radius:10px; background:transparent; border:1px solid var(--border); color:var(--text); display:grid; place-items:center; flex:none } .icon svg { width:18px; height:18px } .icon:hover { background:var(--hover) }
.qs-body { flex:1 1 auto; min-height:0; overscroll-behavior:contain; overflow-y:auto; padding:18px 20px 0; display:flex; flex-direction:column; gap:14px }
.q { border:1px solid var(--border); border-radius:16px; padding:14px 16px; margin:0; display:flex; flex-direction:column; gap:10px; min-width:0 }
.q legend { display:flex; align-items:center; gap:8px; font-weight:700; font-size:15px; padding:0 6px } .q legend svg { width:18px; height:18px; color:#9bc400 }
.q-row { display:flex; align-items:center; gap:12px; flex-wrap:wrap }
.big { width:110px; font:inherit; font-size:26px; font-weight:800; text-align:center; padding:8px; border-radius:12px; border:1px solid var(--border); background:var(--field); color:var(--text); font-variant-numeric:tabular-nums }
.mid { width:96px; font:inherit; font-size:18px; font-weight:700; text-align:center; padding:6px; border-radius:10px; border:1px solid var(--border); background:var(--field); color:var(--text) }
.chips { display:flex; gap:6px; flex-wrap:wrap }
.chips button { min-height:0; padding:7px 13px; border-radius:999px; border:1px solid var(--border); background:transparent; color:var(--text); font-weight:600; font-size:14px } .chips button:hover { background:var(--hover) }
.chips button.on { background:var(--text); color:var(--surface); border-color:var(--text) }
.hint { color:var(--muted); font-size:12.5px; flex-basis:100% }
.grow span { color:var(--muted); font-size:14px }
.seg { display:flex; gap:4px; padding:4px; border-radius:12px; background:var(--hover); flex-wrap:wrap }
.seg button { flex:1; min-height:0; padding:9px 12px; border-radius:9px; border:0; background:transparent; color:var(--muted); font-weight:600; white-space:normal } .seg button.on { background:var(--surface); color:var(--text); box-shadow:0 1px 3px rgba(0,0,0,.2) }
.err { color:var(--error); margin:0 }
.qs-foot { display:flex; align-items:center; justify-content:flex-end; gap:16px; padding:14px 0 18px; margin-top:auto }
.qs-foot.sticky { position:sticky; bottom:0; background:linear-gradient(transparent, var(--surface) 22%); padding-top:22px; justify-content:space-between }
.cta { min-height:46px; padding:0 20px; border-radius:12px; border:0; background:#c6f432; color:#111; font-weight:700; font-size:15px; display:inline-flex; align-items:center; gap:8px } .cta svg { width:18px; height:18px } .cta:disabled { opacity:.5 }
.sum { display:flex; flex-direction:column } .sum small { color:var(--muted); font-size:12px } .sum b { font-size:22px; font-variant-numeric:tabular-nums }
.warn { color:var(--warning) !important }
.notes { list-style:none; margin:0; padding:12px 14px; border-radius:14px; background:var(--hover); display:flex; flex-direction:column; gap:5px; font-size:13px; color:var(--muted) }
.notes li::before { content:'•'; color:#9bc400; margin-right:8px }
.sec-head { display:flex; justify-content:space-between; align-items:baseline; margin-top:4px } .sec-head h3 { margin:0; font-size:12px; text-transform:uppercase; letter-spacing:.06em; color:var(--muted) } .sec-head span { font-size:13px; color:var(--muted) }
.link { min-height:0; padding:0; border:0; background:none; color:var(--text); text-decoration:underline; font-size:13px; font-weight:500 }
.opt { position:relative; display:flex; align-items:center; gap:12px; padding:13px 14px; border:1.5px solid var(--border); border-radius:14px; cursor:pointer; transition:border-color .15s, background .15s; margin-top:-6px }
.opt:hover { background:var(--hover) }
.opt.on { border-color:#9bc400; background:color-mix(in srgb, #c6f432 7%, transparent) }
.opt input { position:absolute; inset:0; margin:0; opacity:0; width:100%; height:100%; cursor:pointer; pointer-events:none }
.opt input:focus-visible + .box { outline:2px solid var(--ring); outline-offset:2px }
.box { width:22px; height:22px; border-radius:7px; border:1.5px solid var(--border-strong); display:grid; place-items:center; flex:none; transition:all .15s }
.box svg { width:14px; height:14px; opacity:0; transform:scale(.6); transition:all .15s; color:#111 }
.opt.on .box { background:#c6f432; border-color:#c6f432 } .opt.on .box svg { opacity:1; transform:none }
.ico { width:20px; height:20px; color:var(--muted); flex:none }
.opt-main { flex:1; min-width:0; display:flex; flex-direction:column; gap:2px } .opt-main b { font-size:14.5px } .opt-main small { color:var(--muted); font-size:12.5px; line-height:1.4 }
.opt-price { text-align:right; display:flex; flex-direction:column; flex:none } .opt-price b { font-variant-numeric:tabular-nums } .opt-price small { font-size:12px }
.opt.compact { padding:10px 14px }
.tariffs { display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:8px; margin-top:-6px }
.tar { min-height:0; display:flex; align-items:center; justify-content:flex-start; gap:10px; text-align:left; padding:12px 14px; border-radius:14px; border:1.5px solid var(--border); background:transparent; color:var(--text); white-space:normal }
.tar svg { width:20px; height:20px; color:var(--muted); flex:none } .tar span { display:flex; flex-direction:column } .tar small { color:var(--muted); font-weight:500; font-size:12.5px }
.tar.on { border-color:#9bc400; background:color-mix(in srgb, #c6f432 7%, transparent) } .tar.on svg { color:#9bc400 }
@media (max-width:600px) {
  .qs { width:100vw; max-width:100vw; max-height:100dvh; height:100dvh; border-radius:0 }
  .qs-head { padding:12px 14px } .qs-body { padding:14px 14px 0 } .dots { display:none }
  .opt { flex-wrap:wrap } .opt-price { flex-basis:100%; flex-direction:row; gap:8px; justify-content:flex-end }
  .cta { flex:1; justify-content:center }
}
</style>
