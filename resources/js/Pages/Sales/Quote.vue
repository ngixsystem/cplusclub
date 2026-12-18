<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { ArrowLeft, Copy, Download, ExternalLink, Pencil, Send } from 'lucide-vue-next';
import Shell from '../../Layouts/Shell.vue';
import QuoteSheet from '../../Components/QuoteSheet.vue';
import DealPanel, { type Deal } from '../../Components/DealPanel.vue';
import { type Quote, statusOf, usd } from './status';

const props = defineProps<{ quote: Quote & { link: string; seller: string | null }; deal: Deal }>();
const q = computed(() => props.quote);
const copied = ref(false);
async function copy() { try { await navigator.clipboard.writeText(q.value.link); copied.value = true; setTimeout(() => (copied.value = false), 1600); } catch { prompt('Скопируйте ссылку', q.value.link); } }
const text = computed(() => `Коммерческое предложение C+CLUB для ${q.value.client_name}: ${q.value.result.tariff ? usd(q.value.result.totals.monthly) + '/мес' : ''}${q.value.result.lines.length ? (q.value.result.tariff ? ' + ' : '') + usd(q.value.result.totals.once) + ' разово' : ''}`);
const tg = computed(() => `https://t.me/share/url?url=${encodeURIComponent(q.value.link)}&text=${encodeURIComponent(text.value)}`);
const wa = computed(() => `https://wa.me/?text=${encodeURIComponent(text.value + '\n' + q.value.link)}`);
const setStatus = (s: string) => router.post(`/sales/quotes/${q.value.id}/status`, { status: s }, { preserveScroll: true });
const when = (s: string | null) => s ? new Date(s).toLocaleString('ru-RU', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : null;
const expired = computed(() => ['sent', 'viewed'].includes(q.value.status) && new Date(q.value.valid_until + 'T23:59:59') < new Date());
</script>

<template>
  <Head :title="quote.number + ' · ' + quote.client_name" />
  <Shell>
    <Link href="/sales/quotes" class="back"><ArrowLeft aria-hidden="true" />Все КП</Link>
    <div class="layout">
      <QuoteSheet :quote="quote" />
      <aside class="side">
        <div class="box">
          <div class="st"><span class="badge" :data-tone="expired ? 'warning' : statusOf(quote.status).tone">{{ expired ? 'Срок истёк' : statusOf(quote.status).label }}</span></div>
          <ul class="timeline">
            <li class="done">Создано {{ when(quote.created_at) }}<small v-if="quote.seller">{{ quote.seller }}</small></li>
            <li :class="{ done: quote.viewed_at }">{{ quote.viewed_at ? 'Клиент открыл ' + when(quote.viewed_at) : 'Клиент ещё не открывал ссылку' }}</li>
            <li v-if="quote.answered_at" class="done">{{ quote.status === 'accepted' ? 'Согласовано' : 'Вопросы' }} {{ when(quote.answered_at) }}<small v-if="quote.client_answer">«{{ quote.client_answer }}»</small></li>
          </ul>
        </div>
        <div class="box">
          <h3>Отправить клиенту</h3>
          <div class="linkbox"><input :value="quote.link" readonly aria-label="Ссылка на КП" @focus="($event.target as HTMLInputElement).select()" /><button type="button" class="icon" :aria-label="copied ? 'Скопировано' : 'Копировать'" @click="copy"><Copy aria-hidden="true" /></button></div>
          <p v-if="copied" class="ok">Ссылка скопирована</p>
          <div class="share">
            <a :href="tg" target="_blank" rel="noopener" class="button secondary"><Send aria-hidden="true" />Telegram</a>
            <a :href="wa" target="_blank" rel="noopener" class="button secondary">WhatsApp</a>
          </div>
          <a :href="`/sales/quotes/${quote.id}/pdf`" class="button primary-lime"><Download aria-hidden="true" />Скачать PDF</a>
          <a :href="quote.link" target="_blank" rel="noopener" class="button ghost"><ExternalLink aria-hidden="true" />Как видит клиент</a>
        </div>
        <div class="box">
          <h3>Сделка</h3>
          <Link :href="`/sales?quote=${quote.id}`" class="button ghost"><Pencil aria-hidden="true" />Изменить расчёт</Link>
          <div class="share">
            <button type="button" class="button secondary" :disabled="quote.status === 'accepted'" @click="setStatus('accepted')">Согласовано</button>
            <button type="button" class="button secondary" :disabled="quote.status === 'lost'" @click="setStatus('lost')">Отказ</button>
          </div>
          <p class="muted">«Согласовано» оформляет сделку: начисляет комиссию, заводит клуб и заявку на внедрение. Если изменить расчёт, клиент по той же ссылке увидит новую версию.</p>
        </div>
        <DealPanel :quote-id="quote.id" :deal="deal" />
      </aside>
    </div>
  </Shell>
</template>

<style scoped>
.back { display:inline-flex; align-items:center; gap:6px; color:var(--muted); text-decoration:none; font-size:14px; margin-bottom:12px } .back svg { width:16px; height:16px }
.layout { display:grid; grid-template-columns:minmax(0,1fr) 320px; gap:20px; align-items:start }
.side { display:flex; flex-direction:column; gap:12px; position:sticky; top:16px }
.box { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius-card); padding:16px; display:flex; flex-direction:column; gap:10px }
.box h3 { margin:0; font-size:14px }
.timeline { list-style:none; margin:0; padding:0 0 0 14px; border-left:2px solid var(--border); display:flex; flex-direction:column; gap:8px; font-size:13.5px; color:var(--muted) }
.timeline li { position:relative } .timeline li:before { content:''; position:absolute; left:-20px; top:5px; width:10px; height:10px; border-radius:50%; background:var(--border-strong) }
.timeline li.done { color:var(--text) } .timeline li.done:before { background:#9bc400 } .timeline small { display:block; color:var(--muted) }
.linkbox { display:flex; border:1px solid var(--border); border-radius:10px; overflow:hidden; background:var(--field) }
.linkbox input { flex:1; border:0; background:none; padding:9px 10px; font:inherit; font-size:12.5px; color:var(--text); min-width:0; outline:none; box-shadow:none }
.icon { border:0; border-left:1px solid var(--border); background:none; width:40px; display:grid; place-items:center; cursor:pointer; color:var(--text) } .icon svg { width:16px; height:16px }
.share { display:flex; gap:8px } .share > * { flex:1 }
.box .button { display:inline-flex; align-items:center; justify-content:center; gap:7px; text-decoration:none } .box .button svg { width:16px; height:16px }
.primary-lime { background:#c2f603; color:#09090b; border:0; font-weight:700 } .primary-lime:hover { filter:brightness(.96) }
.ok { color:var(--success); font-size:12.5px; margin:0 } .muted { color:var(--muted); font-size:12.5px; margin:0 }
@media (max-width:1000px) { .layout { grid-template-columns:1fr } .side { position:static; order:-1 } }
</style>
