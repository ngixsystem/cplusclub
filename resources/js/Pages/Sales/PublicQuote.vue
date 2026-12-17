<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { CircleCheck, Download, MessageCircleQuestion } from 'lucide-vue-next';
import QuoteSheet from '../../Components/QuoteSheet.vue';
import BrandLogo from '../../Components/BrandLogo.vue';
import type { Quote } from './status';

/* The client's page: no login, no admin chrome. */
const props = defineProps<{ quote: Quote & { token: string; seller: string | null } }>();
const page = usePage<{ flash: { success?: string; error?: string } }>();
const mode = ref<'accepted' | 'questions' | null>(null);
const form = useForm({ answer: 'accepted', name: props.quote.contact_name ?? '', text: '' });
const answered = computed(() => ['accepted', 'lost'].includes(props.quote.status) || !!page.props.flash.success);
const expired = computed(() => new Date(props.quote.valid_until + 'T23:59:59') < new Date());
function send() { form.answer = mode.value ?? 'accepted'; form.post(`/q/${props.quote.token}/answer`, { preserveScroll: true }); }
</script>

<template>
  <Head :title="'Предложение C+CLUB · ' + quote.client_name" />
  <div class="pub">
    <header class="top"><BrandLogo :width="120" /><a :href="`/q/${quote.token}/pdf`" class="dl"><Download aria-hidden="true" />PDF</a></header>
    <main>
      <QuoteSheet :quote="quote" />
      <section class="answer">
        <div v-if="page.props.flash.success" class="done"><CircleCheck aria-hidden="true" /><p>{{ page.props.flash.success }}</p></div>
        <template v-else-if="quote.status === 'accepted'"><div class="done"><CircleCheck aria-hidden="true" /><p>Вы согласовали это предложение. Менеджер свяжется с вами.</p></div></template>
        <template v-else-if="!answered">
          <h2>Что скажете?</h2>
          <p v-if="expired" class="warn">Срок предложения истёк — цены могут измениться. Нажмите «Есть вопросы», и менеджер обновит расчёт.</p>
          <div class="btns">
            <button type="button" class="yes" :class="{ on: mode === 'accepted' }" :disabled="expired" @click="mode = 'accepted'"><CircleCheck aria-hidden="true" />Согласен, начинаем</button>
            <button type="button" class="ask" :class="{ on: mode === 'questions' }" @click="mode = 'questions'"><MessageCircleQuestion aria-hidden="true" />Есть вопросы</button>
          </div>
          <form v-if="mode" class="form" @submit.prevent="send">
            <label>Ваше имя<input v-model="form.name" maxlength="120" /></label>
            <label>{{ mode === 'accepted' ? 'Комментарий (необязательно)' : 'Ваш вопрос' }}<textarea v-model="form.text" rows="3" maxlength="1000" :required="mode === 'questions'" :placeholder="mode === 'accepted' ? 'Например, удобные даты начала работ' : 'Что уточнить?'"></textarea></label>
            <button type="submit" :disabled="form.processing">{{ form.processing ? 'Отправляем…' : 'Отправить' }}</button>
            <p v-for="e in form.errors" :key="e" class="err">{{ e }}</p>
          </form>
        </template>
        <p class="contact">Ваш менеджер<template v-if="quote.seller">: <b>{{ quote.seller }}</b></template> · C+CLUB, обслуживание компьютерных клубов</p>
      </section>
    </main>
  </div>
</template>

<style scoped>
.pub { min-height:100dvh; background:var(--bg); color:var(--text); font-family:var(--font-sans) }
.top { max-width:960px; margin:0 auto; padding:18px 20px; display:flex; align-items:center; justify-content:space-between }
.dl { display:inline-flex; align-items:center; gap:6px; color:var(--text); text-decoration:none; border:1px solid var(--border); border-radius:10px; padding:7px 12px; font-size:14px; background:var(--surface) } .dl svg { width:16px; height:16px }
main { max-width:960px; margin:0 auto; padding:0 20px 40px; display:flex; flex-direction:column; gap:16px }
.answer { background:var(--surface); border:1px solid var(--border); border-radius:20px; padding:22px }
.answer h2 { margin:0 0 12px; font-size:19px }
.btns { display:flex; gap:10px; flex-wrap:wrap }
.btns button { flex:1; min-width:200px; display:inline-flex; align-items:center; justify-content:center; gap:8px; padding:14px; border-radius:14px; font:inherit; font-size:16px; font-weight:700; cursor:pointer; border:1.5px solid var(--border); background:var(--surface); color:var(--text) }
.btns svg { width:20px; height:20px }
.yes { background:#c2f603 !important; color:#09090b !important; border-color:#9bc400 !important } .yes:disabled { opacity:.5; cursor:not-allowed }
.btns button.on { box-shadow:0 0 0 4px rgba(194,246,3,.3) }
.form { display:flex; flex-direction:column; gap:10px; margin-top:14px }
.form label { display:flex; flex-direction:column; gap:6px; font-size:13px; color:var(--muted) }
.form input, .form textarea { font:inherit; font-size:15px; padding:10px 12px; border:1px solid var(--border); border-radius:10px; background:var(--field); color:var(--text) }
.form button { align-self:flex-start; padding:11px 22px; border:0; border-radius:12px; background:#09090b; color:#fafafa; font:inherit; font-weight:700; cursor:pointer }
.done { display:flex; gap:12px; align-items:center; padding:14px 16px; border-radius:14px; background:var(--success-bg); color:var(--success) } .done svg { width:24px; height:24px; flex:none } .done p { margin:0; font-weight:600 }
.warn { color:var(--warning); background:var(--warning-bg); padding:10px 12px; border-radius:10px; font-size:14px }
.contact { margin:16px 0 0; color:var(--muted); font-size:13.5px } .err { color:var(--error); margin:0 }
</style>
