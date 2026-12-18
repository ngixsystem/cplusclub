<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Pencil, Plus, RefreshCw, Search, X } from 'lucide-vue-next';
import Shell from '../../Layouts/Shell.vue';

type Vol = { min: number; pct?: number | null; uzs?: number | null };
type Item = { id: number; code: string; category: string; name: string; unit: string; price_usd: string | null; price_uzs: number | null; from_price: boolean;
  volume: Vol[] | null; discountable: boolean; free_with_tariff: boolean; per_pc: boolean; note: string | null; active: boolean; sort: number };
type Eq = { id: number; code: string; kind: string; brand: string; model: string; specs: string | null; price_usd: number | null; active: boolean };
type Tariff = { id: number; code: string; name: string; base_usd: number; per_pc_usd: number; features: string[]; active: boolean };
const props = defineProps<{ categories: Record<string, string>; items: Item[]; tariffs: Tariff[]; settings: Record<string, any>;
  rate: { rate: number; date: string; source: string }; equipment: Eq[]; kinds: Record<string, string>; history: { subject: string; before: string | null; after: string | null; created_at: string; name: string | null }[] }>();

const tab = ref<'items' | 'equipment' | 'tariffs' | 'terms' | 'company' | 'history'>('items');

/* Equipment: supplier prices typed right in the list */
const eqPrice = ref<Record<number, string>>(Object.fromEntries(props.equipment.map(i => [i.id, i.price_usd !== null ? String(i.price_usd) : ''])));
const eqSaved = ref<Record<number, boolean>>({});
const noPrice = computed(() => props.equipment.filter(i => i.active && !(i.price_usd && i.price_usd > 0)).length);
function saveEq(i: Eq, patch: Partial<Eq> = {}) {
  const raw = eqPrice.value[i.id]?.toString().replace(',', '.').trim();
  const price = raw === '' ? null : Number(raw);
  if (raw !== '' && !Number.isFinite(price)) return;
  if (!Object.keys(patch).length && price === i.price_usd) return;
  router.post(`/sales/prices/equipment/${i.id}`, { kind: i.kind, brand: i.brand, model: i.model, specs: i.specs, price_usd: price, active: i.active, ...patch },
    { preserveScroll: true, preserveState: true, onSuccess: () => { eqSaved.value[i.id] = true; setTimeout(() => (eqSaved.value[i.id] = false), 1500); } });
}
const ef = useForm({ kind: 'switch_access', brand: '', model: '', specs: '', price_usd: '' as string | number, active: true });
const eqEditing = ref<Eq | null>(null), eqCreating = ref(false);
function openEq(i: Eq | null) {
  eqEditing.value = i; eqCreating.value = !i;
  ef.defaults({ kind: i?.kind ?? 'switch_access', brand: i?.brand ?? '', model: i?.model ?? '', specs: i?.specs ?? '', price_usd: i?.price_usd ?? '', active: i?.active ?? true }); ef.reset(); ef.clearErrors();
}
const closeEq = () => { eqEditing.value = null; eqCreating.value = false; };
const submitEq = () => ef.transform(d => ({ ...d, price_usd: d.price_usd === '' ? null : Number(d.price_usd) }))
  .post(eqEditing.value ? `/sales/prices/equipment/${eqEditing.value.id}` : '/sales/prices/equipment', { preserveScroll: true, onSuccess: closeEq });
const q = ref(''), cat = ref('all'), showOff = ref(false);
const list = computed(() => props.items.filter(i => (cat.value === 'all' || i.category === cat.value) && (showOff.value || i.active)
  && (!q.value.trim() || i.name.toLowerCase().includes(q.value.trim().toLowerCase()))));
const price = (i: Item) => (i.from_price ? 'от ' : '') + (i.price_usd !== null ? '$' + Number(i.price_usd).toLocaleString('ru-RU') : Number(i.price_uzs).toLocaleString('ru-RU') + ' сум');

/* Item editor */
const editing = ref<Item | null>(null), creating = ref(false);
const blank = () => ({ category: 'network', name: '', unit: 'шт', currency: 'usd' as 'usd' | 'uzs', price: 0 as number | string, from_price: false, discountable: true,
  free_with_tariff: false, per_pc: false, note: '', active: true, volume: [] as Vol[] });
const f = useForm(blank());
function open(i: Item | null) {
  editing.value = i; creating.value = !i;
  const b = blank();
  if (i) Object.assign(b, { category: i.category, name: i.name, unit: i.unit, currency: i.price_usd !== null ? 'usd' : 'uzs', price: i.price_usd !== null ? Number(i.price_usd) : i.price_uzs ?? 0,
    from_price: i.from_price, discountable: i.discountable, free_with_tariff: i.free_with_tariff, per_pc: i.per_pc, note: i.note ?? '', active: i.active, volume: (i.volume ?? []).map(v => ({ ...v })) });
  f.defaults(b); f.reset(); f.clearErrors();
}
const close = () => { editing.value = null; creating.value = false; };
function saveItem() {
  f.transform(d => ({ category: d.category, name: d.name, unit: d.unit, price_usd: d.currency === 'usd' ? Number(d.price) : null, price_uzs: d.currency === 'uzs' ? Math.round(Number(d.price)) : null,
    from_price: d.from_price, discountable: d.discountable, free_with_tariff: d.free_with_tariff, per_pc: d.per_pc, note: d.note || null, active: d.active,
    volume: d.volume.filter(v => v.min > 1).map(v => d.currency === 'usd' ? { min: v.min, pct: Number(v.pct ?? 0) } : { min: v.min, uzs: Number(v.uzs ?? 0) }) }))
    .post(editing.value ? `/sales/prices/items/${editing.value.id}` : '/sales/prices/items', { preserveScroll: true, onSuccess: close });
}

/* Tariffs */
const tf = ref<Record<number, { name: string; base_usd: number; per_pc_usd: number; features: string; active: boolean }>>(
  Object.fromEntries(props.tariffs.map(t => [t.id, { name: t.name, base_usd: t.base_usd, per_pc_usd: t.per_pc_usd, features: t.features.join('\n'), active: t.active }])));
const saveTariff = (id: number) => router.post(`/sales/prices/tariffs/${id}`, { ...tf.value[id], features: tf.value[id].features.split('\n').map(s => s.trim()).filter(Boolean) }, { preserveScroll: true });

/* Terms */
const sf = useForm({ max_discount: props.settings.max_discount, subscriber_pct: props.settings.subscriber_pct, validity_days: props.settings.validity_days,
  visit_credit_usd: props.settings.visit_credit_usd, net_project_free_points: props.settings.net_project_free_points, terms: (props.settings.terms ?? []).join('\n') });
const saveSettings = () => sf.transform(d => ({ ...d, terms: String(d.terms).split('\n').map(s => s.trim()).filter(Boolean) })).post('/sales/prices/settings', { preserveScroll: true });
/* Requisites, payment schedule, commission */
const cf = useForm({ commission: { ...props.settings.commission }, company: { ...props.settings.company }, payment: { ...props.settings.payment } });
const saveCompany = () => cf.post('/sales/prices/company', { preserveScroll: true });
const companyFields: [string, string, string][] = [['name', 'Название компании', 'ООО «C+CLUB»'], ['director', 'Директор, Ф. И. О.', ''], ['inn', 'ИНН', '9 цифр'], ['phone', 'Телефон', '+998'],
  ['address', 'Юридический адрес', ''], ['bank', 'Банк', ''], ['mfo', 'МФО', '5 цифр'], ['account', 'Расчётный счёт', '20 цифр']];
const when = (s: string) => new Date(s).toLocaleString('ru-RU', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const diff = (h: { before: string | null; after: string | null }) => {
  const b = h.before ? JSON.parse(h.before) : null, a = h.after ? JSON.parse(h.after) : null;
  const p = (o: any) => o ? (o.price_usd != null ? '$' + o.price_usd : o.price_uzs != null ? o.price_uzs + ' сум' : o.base_usd != null ? `$${o.base_usd} + $${o.per_pc_usd}/ПК` : '') : '';
  return b ? `${p(b)} → ${p(a)}` : (a && (a.price_usd != null || a.price_uzs != null) ? 'новая: ' + p(a) : 'изменены');
};
</script>

<template>
  <Head title="Прайс и условия" />
  <Shell>
    <header class="head">
      <div><h1>Прайс и условия</h1><p>Цены калькулятора и КП. Изменения применяются к новым расчётам — выданные КП остаются как были.</p></div>
      <div class="rate"><span><i></i>1 $ = {{ rate.rate.toLocaleString('ru-RU') }} сум · {{ rate.source === 'cbu' ? 'ЦБ' : 'вручную' }} на {{ new Date(rate.date).toLocaleDateString('ru-RU') }}</span>
        <button type="button" class="button ghost small" @click="router.post('/sales/prices/rate', {}, { preserveScroll: true })"><RefreshCw aria-hidden="true" />Обновить курс</button></div>
    </header>

    <div class="tabs" role="tablist">
      <button v-for="[k, l] in [['items', 'Услуги'], ['equipment', 'Оборудование'], ['tariffs', 'Тарифы'], ['terms', 'Скидки и условия'], ['company', 'Реквизиты и комиссия'], ['history', 'История']]" :key="k" type="button" role="tab" :aria-selected="tab === k" :class="{ on: tab === k }" @click="tab = k as any">{{ l }}</button>
    </div>

    <section v-if="tab === 'items'" class="panel">
      <div class="tools">
        <label class="search"><Search aria-hidden="true" /><input v-model="q" type="search" placeholder="Найти услугу" aria-label="Найти услугу" /></label>
        <select v-model="cat" aria-label="Категория"><option value="all">Все категории</option><option v-for="(t, k) in categories" :key="k" :value="k">{{ t }}</option></select>
        <label class="chk"><input v-model="showOff" type="checkbox" />Показать скрытые</label>
        <button type="button" class="button" @click="open(null)"><Plus aria-hidden="true" />Добавить услугу</button>
      </div>
      <template v-for="(title, k) in categories" :key="k">
        <div v-if="list.some(i => i.category === k)" class="grp">
          <h3>{{ title }}</h3>
          <ul>
            <li v-for="i in list.filter(x => x.category === k)" :key="i.id" :class="{ off: !i.active }">
              <div class="i-name"><b>{{ i.name }}</b><small>{{ i.unit }}<template v-if="i.note"> · {{ i.note }}</template></small>
                <span class="tags"><span v-if="i.free_with_tariff" class="tag ok">на тарифе бесплатно</span><span v-if="!i.discountable" class="tag">без скидки абонентам</span>
                  <span v-if="i.volume?.length" class="tag">объёмная цена</span><span v-if="!i.active" class="tag warn">скрыта</span></span></div>
              <b class="i-price">{{ price(i) }}</b>
              <button type="button" class="button ghost small" @click="open(i)"><Pencil aria-hidden="true" />Изменить</button>
            </li>
          </ul>
        </div>
      </template>
    </section>

    <section v-if="tab === 'equipment'" class="panel">
      <div class="tools">
        <p class="eq-hint">Впишите цену поставщика в долларах — она сохраняется сразу, когда вы уходите из поля. Без цены позиция идёт в КП как «по запросу».<b v-if="noPrice"> Без цены: {{ noPrice }}.</b></p>
        <button type="button" class="button" @click="openEq(null)"><Plus aria-hidden="true" />Добавить оборудование</button>
      </div>
      <template v-for="(title, k) in kinds" :key="k">
        <div v-if="equipment.some(i => i.kind === k)" class="grp">
          <h3>{{ title }}</h3>
          <ul>
            <li v-for="i in equipment.filter(x => x.kind === k)" :key="i.id" class="eqrow" :class="{ off: !i.active }">
              <div class="i-name"><b>{{ i.brand !== '—' ? i.brand + ' ' : '' }}{{ i.model }}</b><small v-if="i.specs">{{ i.specs }}</small></div>
              <label class="price-in" :class="{ empty: !eqPrice[i.id], saved: eqSaved[i.id] }"><span>$</span><input v-model="eqPrice[i.id]" inputmode="decimal" placeholder="цена" :aria-label="'Цена ' + i.model" @blur="saveEq(i)" @keydown.enter.prevent="($event.target as HTMLInputElement).blur()" /></label>
              <label class="chk small"><input type="checkbox" :checked="i.active" @change="saveEq(i, { active: ($event.target as HTMLInputElement).checked })" />в подборе</label>
              <button type="button" class="button ghost small" @click="openEq(i)"><Pencil aria-hidden="true" /></button>
            </li>
          </ul>
        </div>
      </template>
    </section>

    <section v-if="tab === 'tariffs'" class="tariffs">
      <form v-for="t in tariffs" :key="t.id" class="panel tform" @submit.prevent="saveTariff(t.id)">
        <label>Название<input v-model="tf[t.id].name" required /></label>
        <div class="two"><label>За клуб, $/мес<input v-model.number="tf[t.id].base_usd" type="number" min="0" step="0.01" required /></label><label>За ПК, $/мес<input v-model.number="tf[t.id].per_pc_usd" type="number" min="0" step="0.01" required /></label></div>
        <label>Что входит — по строке<textarea v-model="tf[t.id].features" rows="10"></textarea></label>
        <label class="chk"><input v-model="tf[t.id].active" type="checkbox" />Показывать в калькуляторе</label>
        <button type="submit" class="button">Сохранить тариф</button>
      </form>
    </section>

    <form v-if="tab === 'terms'" class="panel terms" @submit.prevent="saveSettings">
      <div class="grid">
        <label>Максимальная скидка продавца, %<input v-model.number="sf.max_discount" type="number" min="0" max="90" required /></label>
        <label>Скидка абонентам на разовые, %<input v-model.number="sf.subscriber_pct" type="number" min="0" max="90" required /></label>
        <label>Срок действия КП, дней<input v-model.number="sf.validity_days" type="number" min="1" max="90" required /></label>
        <label>Выезд засчитывается от, $<input v-model.number="sf.visit_credit_usd" type="number" min="0" required /></label>
        <label>Проект сети бесплатно от, точек<input v-model.number="sf.net_project_free_points" type="number" min="1" required /></label>
      </div>
      <label>Условия в КП — по строке<textarea v-model="sf.terms" rows="7"></textarea></label>
      <button type="submit" class="button" :disabled="sf.processing">Сохранить условия</button>
    </form>

    <form v-if="tab === 'company'" class="panel terms" @submit.prevent="saveCompany">
      <h3>Комиссия продавца</h3>
      <p class="hint">Начисляется, когда клиент принимает КП, и фиксируется на этот момент.</p>
      <div class="grid">
        <label>От работ, %<input v-model.number="cf.commission.works" type="number" min="0" max="100" step="0.5" required /></label>
        <label>От оборудования, %<input v-model.number="cf.commission.equipment" type="number" min="0" max="100" step="0.5" required /></label>
        <label>От первого месяца обслуживания, %<input v-model.number="cf.commission.monthly" type="number" min="0" max="300" step="5" required /></label>
      </div>
      <h3>Реквизиты компании</h3>
      <p class="hint">Идут в договор и счёт. Пока не заполнены, документы выходят с пометкой «Черновик».</p>
      <div class="grid">
        <label v-for="[k, l, ph] in companyFields" :key="k" :class="{ wide: k === 'name' || k === 'address' || k === 'bank' }">{{ l }}<input v-model="cf.company[k]" :placeholder="ph" /></label>
        <label>НДС, % (0 — без НДС)<input v-model.number="cf.company.vat_pct" type="number" min="0" max="30" required /></label>
      </div>
      <h3>Оплата и гарантия</h3>
      <div class="grid">
        <label>Аванс за оборудование, %<input v-model.number="cf.payment.equipment_advance" type="number" min="0" max="100" required /></label>
        <label>Аванс за работы, %<input v-model.number="cf.payment.works_advance" type="number" min="0" max="100" required /></label>
        <label>Остаток — дней после акта<input v-model.number="cf.payment.rest_days" type="number" min="0" max="60" required /></label>
        <label>Абонентка — до какого числа<input v-model.number="cf.payment.monthly_day" type="number" min="1" max="28" required /></label>
        <label>Гарантия на работы, дней<input v-model.number="cf.payment.warranty_days" type="number" min="0" max="730" required /></label>
      </div>
      <button type="submit" class="button" :disabled="cf.processing">Сохранить</button>
    </form>

    <section v-if="tab === 'history'" class="panel">
      <p v-if="!history.length" class="muted">Изменений пока не было.</p>
      <ul v-else class="hist"><li v-for="(h, n) in history" :key="n"><b>{{ h.subject }}</b><span>{{ diff(h) }}</span><small>{{ h.name ?? '—' }} · {{ when(h.created_at) }}</small></li></ul>
    </section>

    <div v-if="eqEditing || eqCreating" class="scrim" @click.self="closeEq">
      <form class="drawer" @submit.prevent="submitEq">
        <div class="d-head"><h2>{{ eqEditing ? 'Изменить оборудование' : 'Новое оборудование' }}</h2><button type="button" class="x" aria-label="Закрыть" @click="closeEq"><X aria-hidden="true" /></button></div>
        <label>Тип<select v-model="ef.kind"><option v-for="(t, k) in kinds" :key="k" :value="k">{{ t }}</option></select></label>
        <div class="two"><label>Бренд<input v-model="ef.brand" required maxlength="60" placeholder="MSI, MikroTik, Pixietech" /></label><label>Модель<input v-model="ef.model" required maxlength="120" /></label></div>
        <label>Характеристики<input v-model="ef.specs" maxlength="300" placeholder="Порты, объём, для скольких ПК" /></label>
        <label>Цена поставщика, $<input v-model="ef.price_usd" type="number" min="0" step="any" /></label>
        <label class="chk"><input v-model="ef.active" type="checkbox" />Доступно в подборе</label>
        <p class="muted">Новую модель продавец сможет выбрать вместо модели того же типа в готовой сборке.</p>
        <p v-for="e in ef.errors" :key="e" class="err">{{ e }}</p>
        <button type="submit" class="button" :disabled="ef.processing">Сохранить</button>
      </form>
    </div>

    <!-- Item editor drawer -->
    <div v-if="editing || creating" class="scrim" @click.self="close">
      <form class="drawer" @submit.prevent="saveItem">
        <div class="d-head"><h2>{{ editing ? 'Изменить услугу' : 'Новая услуга' }}</h2><button type="button" class="x" aria-label="Закрыть" @click="close"><X aria-hidden="true" /></button></div>
        <label>Категория<select v-model="f.category"><option v-for="(t, k) in categories" :key="k" :value="k">{{ t }}</option></select></label>
        <label>Название<input v-model="f.name" required maxlength="200" /></label>
        <div class="two"><label>Единица<input v-model="f.unit" required maxlength="40" placeholder="шт, ПК, точка" /></label>
          <label>Цена<div class="money"><input v-model="f.price" type="number" min="0" step="any" required /><select v-model="f.currency" aria-label="Валюта"><option value="usd">$</option><option value="uzs">сум</option></select></div></label></div>
        <label>Пояснение<input v-model="f.note" maxlength="300" placeholder="Что входит, условия" /></label>
        <div class="flags">
          <label class="chk"><input v-model="f.from_price" type="checkbox" />Цена «от» (уточняется на месте)</label>
          <label class="chk"><input v-model="f.discountable" type="checkbox" />Скидка абонентам действует</label>
          <label class="chk"><input v-model="f.free_with_tariff" type="checkbox" />На тарифе бесплатно</label>
          <label class="chk"><input v-model="f.per_pc" type="checkbox" />Обычно на каждый ПК (кнопка «на все ПК»)</label>
          <label class="chk"><input v-model="f.active" type="checkbox" />Показывать в калькуляторе</label>
        </div>
        <fieldset><legend>Цена за объём</legend>
          <div v-for="(v, n) in f.volume" :key="n" class="vol">от<input v-model.number="v.min" type="number" min="2" aria-label="От количества" />шт —
            <template v-if="f.currency === 'usd'"><input v-model.number="v.pct" type="number" min="0" max="90" aria-label="Скидка, %" />%</template>
            <template v-else><input v-model.number="v.uzs" type="number" min="0" aria-label="Цена, сум" />сум</template>
            <button type="button" class="x" aria-label="Убрать" @click="f.volume.splice(n, 1)"><X aria-hidden="true" /></button></div>
          <button type="button" class="link" @click="f.volume.push({ min: 10, pct: 10, uzs: 0 })">+ Добавить порог</button>
        </fieldset>
        <p v-for="e in f.errors" :key="e" class="err">{{ e }}</p>
        <button type="submit" class="button" :disabled="f.processing">Сохранить</button>
      </form>
    </div>
  </Shell>
</template>

<style scoped>
.head { display:flex; justify-content:space-between; align-items:flex-end; gap:16px; flex-wrap:wrap; margin-bottom:14px } .head h1 { margin:0 0 4px } .head p { margin:0; color:var(--muted); max-width:640px }
.rate { display:flex; gap:10px; align-items:center; flex-wrap:wrap; font-size:13px; color:var(--muted) } .rate span { display:inline-flex; align-items:center; gap:7px } .rate i { width:7px; height:7px; border-radius:50%; background:#86ae00 }
.rate .button { display:inline-flex; gap:6px; align-items:center } .rate svg { width:14px; height:14px }
.tabs { display:inline-flex; border:1px solid var(--border); border-radius:12px; padding:3px; background:var(--hover); margin-bottom:14px; flex-wrap:wrap }
.tabs button { border:0; background:none; padding:8px 14px; border-radius:9px; font:inherit; font-size:14px; font-weight:500; color:var(--muted); cursor:pointer } .tabs button.on { background:var(--surface); color:var(--text); box-shadow:0 1px 3px rgba(0,0,0,.12) }
.tools { display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-bottom:6px } .tools > * { flex:none; margin:0 } .tools select { width:230px } .tools .button { margin-left:auto; display:inline-flex; gap:6px; align-items:center } .tools .button svg { width:16px; height:16px }
.search { display:flex; align-items:center; gap:7px; border:1px solid var(--border); border-radius:10px; padding:0 10px; background:var(--field); height:38px } .search svg { width:15px; height:15px; color:var(--muted) }
.search input { border:0; background:none; outline:none; font:inherit; color:var(--text); width:200px; padding:0; height:100%; box-shadow:none }
.chk { display:inline-flex !important; flex-direction:row !important; align-items:center; gap:8px; font-size:14px; color:var(--text) !important }
.grp h3 { font-size:12px; text-transform:uppercase; letter-spacing:.05em; color:var(--muted); margin:18px 0 6px }
.grp ul { list-style:none; margin:0; padding:0; border:1px solid var(--border); border-radius:12px; overflow:hidden }
.grp li { display:grid; grid-template-columns:minmax(0,1fr) 120px 120px; gap:12px; align-items:center; padding:10px 14px; border-top:1px solid var(--border) } .grp li:first-child { border-top:0 }
.grp li.off { opacity:.55 }
.i-name { display:flex; flex-direction:column; min-width:0 } .i-name small { color:var(--muted); font-size:12.5px }
.tags { display:flex; gap:5px; flex-wrap:wrap; margin-top:3px } .tag { font-size:11px; padding:2px 7px; border-radius:6px; background:var(--hover); color:var(--muted) } .tag.ok { background:var(--success-bg); color:var(--success) } .tag.warn { background:var(--warning-bg); color:var(--warning) }
.i-price { text-align:right; font-variant-numeric:tabular-nums } .grp .button { display:inline-flex; gap:5px; align-items:center; justify-self:end } .grp .button svg { width:14px; height:14px }
.eq-hint { margin:0; color:var(--muted); font-size:13.5px; max-width:680px } .eq-hint b { color:var(--warning) }
.eqrow { grid-template-columns:minmax(0,1fr) 130px auto auto !important }
.price-in { display:flex !important; flex-direction:row !important; align-items:center; gap:4px; border:1px solid var(--border); border-radius:10px; padding:0 10px; background:var(--field); height:36px; transition:border-color .2s, box-shadow .2s }
.price-in span { color:var(--muted) } .price-in input { border:0 !important; background:none !important; outline:none; width:100%; padding:0 !important; font-variant-numeric:tabular-nums; font-weight:600; box-shadow:none !important; min-height:0 }
.price-in.empty { border-color:color-mix(in srgb,var(--warning) 45%,transparent); background:var(--warning-bg) }
.price-in.saved { border-color:var(--success); box-shadow:0 0 0 3px var(--success-bg) }
.chk.small { font-size:12.5px !important; color:var(--muted) !important }
.tariffs { display:grid; grid-template-columns:1fr 1fr; gap:14px }
.tform, .terms, .drawer { display:flex; flex-direction:column; gap:12px }
.terms h3 { margin:8px 0 -6px; font-size:15px } .terms .hint { margin:0; color:var(--muted); font-size:13px } .terms .grid .wide { grid-column:span 2 }
.tform label, .terms label, .drawer label { display:flex; flex-direction:column; gap:6px; font-size:13px; color:var(--muted); font-weight:500 }
.tform input, .tform textarea, .terms input, .terms textarea, .drawer input, .drawer select, .drawer textarea, .tools select { font:inherit; font-size:14.5px; color:var(--text); background:var(--field); border:1px solid var(--border); border-radius:10px; padding:9px 11px }
.two { display:grid; grid-template-columns:1fr 1fr; gap:10px } .grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(230px,1fr)); gap:12px }
.tform .button, .terms .button, .drawer > .button { align-self:flex-start }
.hist { list-style:none; margin:0; padding:0; display:flex; flex-direction:column } .hist li { display:grid; grid-template-columns:minmax(0,1fr) 220px 200px; gap:12px; padding:9px 0; border-bottom:1px solid var(--border); font-size:14px }
.hist span { color:var(--muted); font-variant-numeric:tabular-nums } .hist small { color:var(--muted); text-align:right }
.scrim { position:fixed; inset:0; background:rgba(0,0,0,.45); z-index:80; display:flex; justify-content:flex-end }
.drawer { width:min(480px,100%); height:100%; overflow-y:auto; background:var(--surface); padding:20px; box-shadow:-10px 0 40px rgba(0,0,0,.25) }
.d-head { display:flex; justify-content:space-between; align-items:center } .d-head h2 { margin:0; font-size:18px }
.x { border:0; background:var(--hover); width:30px; height:30px; border-radius:50%; display:grid; place-items:center; cursor:pointer; color:var(--text) } .x svg { width:15px; height:15px }
.money { display:flex; gap:6px } .money input { flex:1; min-width:0 } .money select { width:76px }
.flags { display:flex; flex-direction:column; gap:8px; padding:12px; border-radius:12px; background:var(--hover) }
fieldset { border:1px solid var(--border); border-radius:12px; padding:10px 12px; display:flex; flex-direction:column; gap:8px } legend { font-size:13px; color:var(--muted); padding:0 4px }
.vol { display:flex; align-items:center; gap:6px; font-size:14px } .vol input { width:80px; font:inherit; border:1px solid var(--border); border-radius:8px; padding:6px 8px; background:var(--field); color:var(--text) }
.link { border:0; background:none; padding:0; font:inherit; font-size:13.5px; text-decoration:underline; cursor:pointer; color:var(--text); align-self:flex-start }
.err { color:var(--error); margin:0; font-size:13px } .muted { color:var(--muted) }
@media (max-width:800px) { .tariffs { grid-template-columns:1fr } .grp li { grid-template-columns:1fr auto } .grp li .button { grid-column:1 / -1; justify-self:start } .hist li { grid-template-columns:1fr } .hist small { text-align:left } .tools .button { margin-left:0 } }
</style>
