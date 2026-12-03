<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Copy, KeyRound, ShieldCheck } from 'lucide-vue-next';
import Shell from '../Layouts/Shell.vue';

type ApiClientRow = { id: number; name: string; club: string | null; hint: string; ips: string[]; scopes: string[]; last_used_at: string | null; last_ip: string | null; revoked_at: string | null; created_at: string; requests_24h: number; errors_24h: number; bonus_per_op: number | null; bonus_per_day: number | null; writes_paused_at: string | null; bonus_today: number };
type WriteRow = { id: number; name: string; kind: string; member_account: string | null; amount: number | null; comment: string | null; status: string; error: string | null; idempotency_key: string; created_at: string };
type LogRow = { id: number; name: string; method: string; path: string; status: number; ip: string | null; ms: number; created_at: string };
const props = defineProps<{ writes: WriteRow[]; writeScopes: string[]; clients: ApiClientRow[]; log: LogRow[]; clubs: { id: number; name: string }[]; scopes: string[]; baseUrl: string; newToken: { id: number; token: string } | null }>();

const SCOPE_LABEL: Record<string, string> = { pcs: 'Статус ПК', shifts: 'Смены и касса', billing: 'Логи биллинга', members: 'Участники: поиск и создание', bonus: 'Начисление бонусов' };
const STATUS_LABEL: Record<string, string> = { done: 'выполнено', failed: 'отклонено', pending: 'выполняется', unknown: 'проверить вручную' };
const KIND_LABEL: Record<string, string> = { bonus: 'Бонус', member: 'Новый участник' };
const isWrite = (s: string) => props.writeScopes.includes(s);
const hasWrites = (c: ApiClientRow) => c.scopes.some(isWrite);
const num = (n: number | null) => n === null ? '—' : n.toLocaleString('ru-RU');
const limEdit = ref<number | null>(null), lim = ref({ bonus_per_op: 0, bonus_per_day: 0 });
const startLimits = (c: ApiClientRow) => { limEdit.value = c.id; lim.value = { bonus_per_op: c.bonus_per_op ?? 20000, bonus_per_day: c.bonus_per_day ?? 500000 }; };
const saveLimits = (c: ApiClientRow) => router.post(`/api-access/${c.id}/limits`, lim.value, { preserveScroll: true, onSuccess: () => { limEdit.value = null; } });
const togglePause = (c: ApiClientRow) => { if (c.writes_paused_at || window.confirm(`Остановить запись для «${c.name}»? Бот не сможет создавать участников и начислять бонусы, чтение продолжит работать.`)) router.post(`/api-access/${c.id}/pause`, {}, { preserveScroll: true }); };
const form = useForm({ name: '', club_id: props.clubs[0]?.id ?? 0, allowed_ips: '', scopes: props.scopes.filter(s => !props.writeScopes.includes(s)) });
const create = () => form.post('/api-access', { preserveScroll: true, onSuccess: () => form.reset('name', 'allowed_ips') });
const editing = ref<number | null>(null), editScopes = ref<string[]>([]);
const startEdit = (c: ApiClientRow) => { editing.value = c.id; editScopes.value = [...c.scopes]; };
const saveScopes = (c: ApiClientRow) => router.post(`/api-access/${c.id}/scopes`, { scopes: editScopes.value }, { preserveScroll: true, onSuccess: () => { editing.value = null; } });
const revoke = (c: ApiClientRow) => { if (window.confirm(`Отозвать токен «${c.name}»? Внешняя система сразу потеряет доступ.`)) router.post(`/api-access/${c.id}/revoke`, {}, { preserveScroll: true }); };

const copied = ref('');
async function copy(text: string, what: string) {
    try { await navigator.clipboard.writeText(text); copied.value = what; setTimeout(() => { if (copied.value === what) copied.value = ''; }, 1800); } catch { /* select manually */ }
}
const when = (s: string | null) => s ? new Date(s).toLocaleString('ru-RU', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—';
</script>

<template>
  <Head title="API для внешних систем" />
  <Shell>
    <div class="heading">
      <h1>API для внешних систем</h1>
      <p class="muted">Токены для внешних систем, например панели собственника или гостевого бота. Каждый токен видит один клуб, может быть ограничен IP-адресами, все запросы записываются в журнал. Запись (участники, бонусы) выдаётся отдельно, с лимитами и уведомлением владельцу в Telegram о каждом начислении.</p>
    </div>

    <section v-if="newToken" class="panel api-new" role="status">
      <h2><ShieldCheck aria-hidden="true" /> Новый токен — скопируйте сейчас</h2>
      <p class="muted">Повторно токен не показывается: в базе хранится только его хеш. Передавайте его лично, не в общих чатах.</p>
      <div class="api-copy"><code>{{ newToken.token }}</code><button type="button" class="secondary" @click="copy(newToken.token, 'token')"><Copy aria-hidden="true" />{{ copied === 'token' ? 'Скопировано' : 'Копировать' }}</button></div>
    </section>

    <section class="panel api-base">
      <div>
        <p class="eyebrow">Адрес API</p>
        <div class="api-copy"><code>{{ baseUrl }}</code><button type="button" class="secondary" @click="copy(baseUrl, 'url')"><Copy aria-hidden="true" />{{ copied === 'url' ? 'Скопировано' : 'Копировать' }}</button></div>
      </div>
      <p class="muted small">Заголовок <code>Authorization: Bearer &lt;токен&gt;</code>. Эндпоинты: <code>GET /me</code>, <code>GET /pcs</code>, <code>GET /shifts</code>, <code>GET /billing-logs</code>, <code>GET|POST /members</code>, <code>POST /members/{account}/bonus</code>. Лимит — 120 запросов в минуту.</p>
    </section>

    <form class="panel form-grid api-form" @submit.prevent="create">
      <h2><KeyRound aria-hidden="true" /> Выдать токен</h2>
      <label>Кому (система или человек)<input v-model="form.name" required maxlength="120" placeholder="Панель собственника SPOT" /></label>
      <label>Клуб<select v-model.number="form.club_id" required><option v-for="c in clubs" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
      <label>Разрешённые IP (через запятую, пусто — любые)<input v-model="form.allowed_ips" maxlength="500" placeholder="2.29.219.88" /></label>
      <fieldset class="api-scopes"><legend>Доступ</legend>
        <label v-for="s in scopes" :key="s" class="check"><input v-model="form.scopes" type="checkbox" :value="s" />{{ SCOPE_LABEL[s] ?? s }}<span v-if="isWrite(s)" class="api-w">запись</span></label>
      </fieldset>
      <p v-if="Object.keys(form.errors).length" class="error">{{ Object.values(form.errors)[0] }}</p>
      <button type="submit" :disabled="form.processing || !form.scopes.length">Создать токен</button>
    </form>

    <section class="panel">
      <h2>Токены</h2>
      <p v-if="!clients.length" class="empty">Токенов пока нет.</p>
      <div v-else class="table-scroll">
        <table>
          <thead><tr><th>Кому</th><th>Клуб</th><th>Доступ</th><th>Запись</th><th>IP</th><th>Последний запрос</th><th>За 24 ч</th><th /></tr></thead>
          <tbody>
            <tr v-for="c in clients" :key="c.id" :class="{ revoked: c.revoked_at }">
              <td><strong>{{ c.name }}</strong><br /><span class="muted small mono">{{ c.hint }}</span></td>
              <td>{{ c.club ?? '—' }}</td>
              <td>
                <template v-if="editing === c.id">
                  <label v-for="s in scopes" :key="s" class="check api-scope"><input v-model="editScopes" type="checkbox" :value="s" />{{ SCOPE_LABEL[s] ?? s }}<span v-if="isWrite(s)" class="api-w">запись</span></label>
                  <span class="api-edit-actions"><button type="button" class="small" :disabled="!editScopes.length" @click="saveScopes(c)">Сохранить</button><button type="button" class="ghost small" @click="editing = null">Отмена</button></span>
                </template>
                <template v-else>{{ c.scopes.map(s => SCOPE_LABEL[s] ?? s).join(', ') }}<button v-if="!c.revoked_at" type="button" class="ghost small api-edit" @click="startEdit(c)">Изменить</button></template>
              </td>
              <td class="api-wcell">
                <span v-if="!hasWrites(c)" class="muted small">только чтение</span>
                <template v-else-if="limEdit === c.id">
                  <label class="small">За раз<input v-model.number="lim.bonus_per_op" type="number" min="1" /></label>
                  <label class="small">В сутки<input v-model.number="lim.bonus_per_day" type="number" min="1" /></label>
                  <span class="api-edit-actions"><button type="button" class="small" @click="saveLimits(c)">Сохранить</button><button type="button" class="ghost small" @click="limEdit = null">Отмена</button></span>
                </template>
                <template v-else>
                  <strong v-if="c.writes_paused_at" class="api-paused">Остановлена</strong>
                  <span v-if="c.scopes.includes('bonus')" class="small">Бонус до {{ num(c.bonus_per_op) }} · {{ num(c.bonus_per_day) }}/сут<br />сегодня {{ num(c.bonus_today) }}</span>
                  <span v-if="!c.revoked_at" class="api-edit-actions">
                    <button v-if="c.scopes.includes('bonus')" type="button" class="ghost small" @click="startLimits(c)">Лимиты</button>
                    <button type="button" class="ghost small" :class="{ danger: !c.writes_paused_at }" @click="togglePause(c)">{{ c.writes_paused_at ? 'Возобновить' : 'Остановить запись' }}</button>
                  </span>
                </template>
              </td>
              <td class="mono small">{{ c.ips.length ? c.ips.join(', ') : 'любые' }}</td>
              <td>{{ when(c.last_used_at) }}<br v-if="c.last_ip" /><span v-if="c.last_ip" class="muted small mono">{{ c.last_ip }}</span></td>
              <td class="mono">{{ c.requests_24h }}<span v-if="c.errors_24h" class="api-err"> · {{ c.errors_24h }} ош.</span></td>
              <td><span v-if="c.revoked_at" class="muted small">отозван {{ when(c.revoked_at) }}</span><button v-else type="button" class="ghost small danger" @click="revoke(c)">Отозвать</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-if="writes.length" class="panel">
      <h2>Журнал записи</h2>
      <div class="table-scroll">
        <table class="api-log">
          <thead><tr><th>Время</th><th>Токен</th><th>Операция</th><th>Участник</th><th>Сумма</th><th>Комментарий</th><th>Результат</th></tr></thead>
          <tbody>
            <tr v-for="w in writes" :key="w.id">
              <td class="small">{{ when(w.created_at) }}</td><td>{{ w.name }}</td><td>{{ KIND_LABEL[w.kind] ?? w.kind }}</td>
              <td class="mono small">{{ w.member_account ?? '—' }}</td><td class="mono">{{ w.amount ? '+' + num(w.amount) : '—' }}</td>
              <td class="small">{{ w.comment ?? '' }}</td>
              <td><span class="api-status" :class="w.status === 'done' ? 'ok' : w.status === 'pending' ? '' : 'bad'">{{ STATUS_LABEL[w.status] ?? w.status }}</span><br v-if="w.error" /><span v-if="w.error" class="muted small">{{ w.error }}</span></td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="panel">
      <h2>Журнал запросов</h2>
      <p v-if="!log.length" class="empty">Запросов ещё не было.</p>
      <div v-else class="table-scroll">
        <table class="api-log">
          <thead><tr><th>Время</th><th>Токен</th><th>Запрос</th><th>Ответ</th><th>IP</th><th>мс</th></tr></thead>
          <tbody>
            <tr v-for="l in log" :key="l.id">
              <td class="small">{{ when(l.created_at) }}</td><td>{{ l.name }}</td>
              <td class="mono small">{{ l.method }} {{ l.path.replace('/api/ext/v1', '') || '/' }}</td>
              <td><span class="api-status" :class="l.status < 400 ? 'ok' : 'bad'">{{ l.status }}</span></td>
              <td class="mono small">{{ l.ip ?? '—' }}</td><td class="mono small">{{ l.ms }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </Shell>
</template>

<style scoped>
.api-new, .api-base { display: grid; gap: 10px }
.api-new { border-color: rgb(52 199 89 / .45) }
h2 { display: flex; gap: 8px; align-items: center; margin: 0; font-size: 16px }
h2 svg { width: 18px; height: 18px }
.api-copy { display: flex; gap: 8px; align-items: stretch; min-width: 0 }
.api-copy code { flex: 1; min-width: 0; overflow-x: auto; white-space: nowrap; padding: 10px 12px; border-radius: 10px; background: var(--surface-2); font-size: 13px }
.api-copy button { display: inline-flex; gap: 6px; align-items: center }
.api-copy svg { width: 16px; height: 16px }
.api-form { max-width: 640px }
.api-scopes { display: flex; gap: 18px; flex-wrap: wrap; border: 0; padding: 0; margin: 0 }
.api-scopes legend { font-size: 13px; color: var(--muted); margin-bottom: 6px }
.small { font-size: 12.5px }
.mono { font-variant-numeric: tabular-nums }
tr.revoked td { opacity: .55 }
.api-err { color: rgb(255 69 58) }
.api-status { font-variant-numeric: tabular-nums; font-weight: 600 }
.api-status.ok { color: rgb(52 199 89) }
.api-status.bad { color: rgb(255 69 58) }
.danger { color: rgb(255 69 58) }
.api-scope { display: flex; gap: 6px; align-items: center; white-space: nowrap; font-size: 13.5px }
.api-edit-actions { display: flex; gap: 6px; margin-top: 6px }
.api-edit { margin-left: 6px }
.api-w { margin-left: 6px; padding: 1px 6px; border-radius: 6px; font-size: 11px; font-weight: 600; background: rgb(255 159 10 / .15); color: rgb(201 106 0) }
.api-wcell { min-width: 170px } .api-wcell label { display: grid; gap: 2px; margin-bottom: 4px } .api-wcell input { width: 120px }
.api-paused { display: block; color: rgb(255 69 58); font-size: 13px; margin-bottom: 2px }
@media (max-width: 640px) { .api-copy { flex-direction: column } }
</style>
