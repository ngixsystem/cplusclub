<script setup lang="ts">
/** Quote side panel: commission, the deal in C+Club, client requisites, contract and invoice. */
import { Link, useForm, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Building2, CircleCheck, FileSignature, Receipt, Ticket, TriangleAlert, Wallet } from 'lucide-vue-next';
import { usd } from '../Pages/Sales/status';

type Commission = { works: number; equipment: number; monthly: number; total: number; pct: { works: number; equipment: number; monthly: number } };
type Req = { legal_name?: string; inn?: string; address?: string; bank?: string; mfo?: string; account?: string; director?: string; basis?: string };
export type Deal = { accepted_at: string | null; contract_no: string | null; commission: Commission | null; commission_paid_at: string | null; club_id: number | null;
  ticket_id: number | null; client_req: Req; company_ready: boolean; can_pay: boolean; can_open: boolean; estimate: Commission };

const props = defineProps<{ quoteId: number; deal: Deal }>();
const c = computed(() => props.deal.commission ?? props.deal.estimate);
const accepted = computed(() => !!props.deal.accepted_at);
const reqOpen = ref(false);
const form = useForm({ legal_name: '', inn: '', address: '', bank: '', mfo: '', account: '', director: '', basis: '', ...props.deal.client_req });
const reqReady = computed(() => !!(props.deal.client_req.legal_name && props.deal.client_req.inn));
function saveReq() { form.post(`/sales/quotes/${props.quoteId}/client`, { preserveScroll: true, onSuccess: () => (reqOpen.value = false) }); }
const pay = (paid: boolean) => router.post(`/sales/quotes/${props.quoteId}/commission`, { paid }, { preserveScroll: true });
const date = (s: string | null) => s ? new Date(s).toLocaleDateString('ru-RU', { day: 'numeric', month: 'long' }) : '';
const fields: [keyof Req, string, string][] = [['legal_name', 'Юр. название', 'ООО «Клуб»'], ['inn', 'ИНН', '9 цифр'], ['director', 'Руководитель', 'Ф. И. О.'], ['basis', 'Действует на основании', 'Устава'],
  ['address', 'Юр. адрес', ''], ['bank', 'Банк', ''], ['mfo', 'МФО', '5 цифр'], ['account', 'Расчётный счёт', '20 цифр']];
</script>

<template>
  <div class="box deal">
    <h3><Wallet aria-hidden="true" />{{ accepted ? 'Комиссия продавца' : 'Комиссия, если клиент примет' }}</h3>
    <div class="com"><b>{{ usd(c.total) }}</b>
      <span v-if="accepted" class="badge" :data-tone="deal.commission_paid_at ? 'success' : 'warning'">{{ deal.commission_paid_at ? 'выплачена ' + date(deal.commission_paid_at) : 'к выплате' }}</span></div>
    <ul class="parts">
      <li v-if="c.works"><span>Работы · {{ c.pct.works }}%</span><span>{{ usd(c.works) }}</span></li>
      <li v-if="c.equipment"><span>Оборудование · {{ c.pct.equipment }}%</span><span>{{ usd(c.equipment) }}</span></li>
      <li v-if="c.monthly"><span>1-й месяц обслуживания · {{ c.pct.monthly }}%</span><span>{{ usd(c.monthly) }}</span></li>
    </ul>
    <button v-if="accepted && deal.can_pay" type="button" class="button secondary" @click="pay(!deal.commission_paid_at)">{{ deal.commission_paid_at ? 'Снять отметку о выплате' : 'Отметить выплаченной' }}</button>
  </div>

  <div v-if="accepted" class="box">
    <h3><CircleCheck aria-hidden="true" />В работе C+Club</h3>
    <component :is="deal.can_open ? Link : 'span'" v-if="deal.club_id" :href="`/clubs/${deal.club_id}`" class="row"><Building2 aria-hidden="true" />Клуб добавлен в C+Club</component>
    <component :is="deal.can_open ? Link : 'span'" v-if="deal.ticket_id" :href="`/tickets/${deal.ticket_id}`" class="row"><Ticket aria-hidden="true" />Заявка «Внедрение» №{{ deal.ticket_id }} с чек-листом</component>
  </div>

  <div class="box">
    <h3><FileSignature aria-hidden="true" />Договор и счёт</h3>
    <p v-if="!deal.company_ready" class="warn"><TriangleAlert aria-hidden="true" />Нет реквизитов компании — владелец заполняет их в «Прайс и условия → Реквизиты».</p>
    <div class="req">
      <div><small>Клиент</small><b>{{ deal.client_req.legal_name || 'Реквизиты не заполнены' }}</b><span v-if="deal.client_req.inn">ИНН {{ deal.client_req.inn }}</span></div>
      <button type="button" class="link" :aria-expanded="reqOpen" @click="reqOpen = !reqOpen">{{ reqOpen ? 'Свернуть' : reqReady ? 'Изменить' : 'Заполнить' }}</button>
    </div>
    <form v-if="reqOpen" class="req-form" @submit.prevent="saveReq">
      <label v-for="[k, label, ph] in fields" :key="k" :class="{ wide: k === 'legal_name' || k === 'address' || k === 'bank' }">
        <span>{{ label }}</span><input v-model="form[k]" :placeholder="ph" :inputmode="['inn', 'mfo', 'account'].includes(k) ? 'numeric' : undefined" />
        <small v-if="form.errors[k]" class="err">{{ form.errors[k] }}</small>
      </label>
      <button type="submit" class="button secondary wide" :disabled="form.processing">Сохранить реквизиты</button>
    </form>
    <div class="docs">
      <a :href="`/sales/quotes/${quoteId}/contract`" class="button secondary"><FileSignature aria-hidden="true" />Договор</a>
      <a :href="`/sales/quotes/${quoteId}/invoice`" class="button secondary"><Receipt aria-hidden="true" />Счёт</a>
    </div>
    <p class="muted">{{ accepted && reqReady && deal.company_ready ? `Договор № ${deal.contract_no} — со спецификацией и графиком платежей.` : 'Пока не хватает данных, документы выходят с пометкой «Черновик».' }}</p>
  </div>
</template>

<style scoped>
.box { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius-card); padding:16px; display:flex; flex-direction:column; gap:10px }
.box h3 { margin:0; font-size:14px; display:flex; align-items:center; gap:8px } .box h3 svg { width:16px; height:16px; color:#9bc400 }
.com { display:flex; align-items:center; justify-content:space-between; gap:8px } .com b { font-size:26px; letter-spacing:-.02em; font-variant-numeric:tabular-nums }
.parts { list-style:none; margin:0; padding:0; display:flex; flex-direction:column; gap:4px; font-size:13px; color:var(--muted) }
.parts li { display:flex; justify-content:space-between; gap:8px } .parts li span:last-child { color:var(--text); font-variant-numeric:tabular-nums }
.row { display:flex; align-items:center; gap:8px; font-size:13.5px; color:var(--text); text-decoration:none; padding:8px 10px; border-radius:10px; background:var(--hover) }
a.row:hover { text-decoration:underline } .row svg { width:16px; height:16px; color:var(--muted); flex:none }
.warn { display:flex; gap:8px; font-size:12.5px; color:var(--warning); margin:0 } .warn svg { width:16px; height:16px; flex:none; margin-top:1px }
.req { display:flex; justify-content:space-between; align-items:flex-start; gap:8px } .req div { display:flex; flex-direction:column; min-width:0 }
.req small { color:var(--muted); font-size:11.5px; text-transform:uppercase; letter-spacing:.05em } .req b { font-size:14px } .req span { font-size:12.5px; color:var(--muted) }
.link { min-height:0; padding:0; border:0; background:none; color:var(--text); text-decoration:underline; font-size:13px; font-weight:500; white-space:nowrap }
.req-form { display:grid; grid-template-columns:1fr 1fr; gap:8px }
.req-form label { display:flex; flex-direction:column; gap:3px; min-width:0 } .req-form label span { font-size:12px; color:var(--muted) }
.req-form input { font:inherit; font-size:13px; padding:7px 9px; min-height:0 } .req-form .wide { grid-column:1/-1 }
.err { color:var(--error); font-size:11.5px }
.docs { display:flex; gap:8px } .docs > * { flex:1 }
.box .button { display:inline-flex; align-items:center; justify-content:center; gap:7px; text-decoration:none } .box .button svg { width:16px; height:16px }
.muted { color:var(--muted); font-size:12.5px; margin:0 }
</style>
