<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Copy, Gamepad2, RefreshCw, Server } from 'lucide-vue-next';

type Game = { id: number; app_id: number | null; source: string; name: string; installed: string | null; latest: string | null; state: string; error: string | null; updated_at: string | null; minutes: number | null; requested: boolean;
  progress: { pct: number; done: number | null; total: number | null; stage: string | null; at: string | null } | null };
type Launcher = { key: string; name: string; running: boolean; auto_update: boolean | null };
type GServer = { id: number; club_id: number; name: string; hostname: string | null; launchers: Launcher[]; last_seen_at: string | null; online: boolean; busy: boolean; games: Game[] };
const props = defineProps<{ servers: GServer[]; clubs: { id: number; name: string }[]; canManage: boolean; install: { club_id: number; command: string } | null }>();

const sources: Record<string, string> = { steam: 'Steam', riot: 'Riot Client', lesta: 'Lesta Game Center', wargaming: 'Wargaming Game Center' };
const clubName = (id: number) => props.clubs.find(c => c.id === id)?.name ?? '';
const states: Record<string, [string, string]> = {
  ok: ['Актуальна', 'success'], outdated: ['Есть обновление', 'warning'], updating: ['Обновляется…', 'info'], queued: ['В очереди', ''], failed: ['Ошибка', 'danger'], unknown: ['Нет данных', ''],
};
const ago = (s: string | null) => {
  if (!s) return '—';
  const m = Math.round((Date.now() - new Date(s).getTime()) / 60000);
  return m < 1 ? 'только что' : m < 60 ? `${m} мин назад` : m < 1440 ? `${Math.round(m / 60)} ч назад` : new Date(s).toLocaleDateString('ru-RU', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
};
const filter = ref<'all' | 'attention'>('all');
const view = (s: GServer) => filter.value === 'all' ? s.games : s.games.filter(g => g.state !== 'ok');
const counts = (s: GServer) => ({ total: s.games.length, attention: s.games.filter(g => g.state !== 'ok').length });

const issue = useForm({ club_id: props.clubs[0]?.id ?? 0, name: 'Игровой сервер' });
const copied = ref(false);
async function copy(text: string) { try { await navigator.clipboard.writeText(text); copied.value = true; setTimeout(() => (copied.value = false), 1500); } catch { /* select manually */ } }
const update = (g: Game) => router.post(`/server-games/${g.id}/update`, {}, { preserveScroll: true });
const revoke = (s: GServer) => { if (confirm(`Отключить «${s.name}»? Скрипт на сервере перестанет отправлять данные.`)) router.post(`/clubs/${s.club_id}/game-servers/${s.id}/revoke`, {}, { preserveScroll: true }); };
const hasAny = computed(() => props.servers.length > 0);

/* Progress of a running update */
const stages: Record<string, string> = { download: 'Скачивание', verify: 'Проверка файлов', prepare: 'Подготовка места', install: 'Установка', other: 'Обновление' };
const gb = (b: number) => b >= 1024 ** 3 ? (b / 1024 ** 3).toLocaleString('ru-RU', { maximumFractionDigits: 1 }) + ' ГБ' : Math.round(b / 1024 ** 2).toLocaleString('ru-RU') + ' МБ';
const pctText = (p: number) => p.toLocaleString('ru-RU', { maximumFractionDigits: p < 10 ? 1 : 0 }) + '%';
/* While anything is updating, refresh the list every 10 s (only this block's data). */
const anyUpdating = computed(() => props.servers.some(s => s.games.some(g => g.state === 'updating' || g.state === 'queued')));
let timer: number | undefined;
onMounted(() => { timer = window.setInterval(() => { if (anyUpdating.value && !document.hidden) router.reload({ only: ['gameServers'] }); }, 10000); });
onUnmounted(() => clearInterval(timer));
</script>

<template>
  <section class="panel gs">
    <div class="gs-head">
      <div>
        <h2><Gamepad2 aria-hidden="true" />Игры на сервере клуба</h2>
        <p>Скрипт на игровом сервере сам обновляет Steam-игры через SteamCMD, как только выходит новая сборка. Valorant и танки обновляют их лаунчеры — скрипт держит лаунчеры запущенными и следит за версиями. О каждом обновлении приходит сообщение в Telegram-группу клуба.</p>
      </div>
      <div v-if="hasAny" class="seg" role="tablist">
        <button type="button" :class="{ on: filter === 'all' }" @click="filter = 'all'">Все</button>
        <button type="button" :class="{ on: filter === 'attention' }" @click="filter = 'attention'">Требуют внимания</button>
      </div>
    </div>

    <div v-if="install" class="install">
      <p><b>Команда установки для {{ clubName(install.club_id) }}</b> — выполните в PowerShell от имени администратора на игровом сервере. Токен показан один раз.</p>
      <div class="cmd"><code>{{ install.command }}</code><button type="button" class="button secondary" @click="copy(install.command)"><Copy aria-hidden="true" />{{ copied ? 'Скопировано' : 'Копировать' }}</button></div>
      <p class="muted">Потом впишите логин Steam в <code>C:\ProgramData\CClubSteamUpdate\config.json</code> и один раз войдите в SteamCMD вручную — команду скрипт покажет в конце установки.</p>
    </div>

    <p v-if="!hasAny && !install" class="muted">Ни один сервер ещё не подключён.</p>

    <div v-for="s in servers" :key="s.id" class="srv">
      <div class="srv-head">
        <span class="srv-icon" :class="{ on: s.online || s.busy }"><Server aria-hidden="true" /></span>
        <div class="srv-title"><b>{{ s.name }}</b><small>{{ clubName(s.club_id) }}<template v-if="s.hostname"> · {{ s.hostname }}</template> · {{ s.online ? 'на связи' : s.busy ? 'обновляет игры' : 'нет связи' }}, {{ ago(s.last_seen_at) }}</small></div>
        <span class="srv-count">{{ counts(s).total }} игр<template v-if="counts(s).attention"> · <b>{{ counts(s).attention }}</b> требуют внимания</template></span>
        <button v-if="canManage" type="button" class="button ghost small" @click="revoke(s)">Отключить</button>
      </div>
      <div v-if="s.launchers.length" class="launchers">
        <span v-for="l in s.launchers" :key="l.key" class="lchip" :class="{ off: !l.running || l.auto_update === false }" :title="!l.running ? 'Лаунчер не запущен — его игры не обновляются' : l.auto_update === false ? 'В лаунчере выключено автообновление' : 'Запущен, обновляет игры сам'">
          <i aria-hidden="true"></i>{{ l.name }} · {{ !l.running ? 'не запущен' : l.auto_update === false ? 'автообновление выключено' : 'работает' }}
        </span>
      </div>
      <p v-if="!s.games.length" class="muted">Скрипт ещё не прислал список игр. Он отчитывается каждые 3 минуты после того, как в config.json указаны библиотеки Steam.</p>
      <div v-else class="table-scroll">
        <table>
          <thead><tr><th>Игра</th><th>Статус</th><th class="num">Версия на сервере</th><th class="num">Последняя</th><th>Последнее обновление</th><th></th></tr></thead>
          <tbody>
            <tr v-for="g in view(s)" :key="g.id">
              <td><b>{{ g.name }}</b><small class="app">{{ sources[g.source] ?? g.source }}<template v-if="g.source === 'steam' && g.app_id"> · {{ g.app_id }}</template></small></td>
              <td>
                <div v-if="g.state === 'updating'" class="prog" :aria-label="g.progress ? 'Обновление ' + pctText(g.progress.pct) : 'Лаунчер скачивает обновление'">
                  <div class="prog-top">
                    <span>{{ g.progress ? stages[g.progress.stage ?? 'other'] ?? 'Обновление' : (g.source === 'steam' ? 'Обновляется…' : 'Лаунчер скачивает…') }}</span>
                    <b v-if="g.progress">{{ pctText(g.progress.pct) }}</b>
                  </div>
                  <div class="bar" :class="{ indeterminate: !g.progress }"><i :style="g.progress ? { width: Math.max(2, Math.min(100, g.progress.pct)) + '%' } : undefined"></i></div>
                  <small v-if="g.progress && g.progress.total">{{ gb(g.progress.done ?? 0) }} из {{ gb(g.progress.total) }}</small>
                </div>
                <span v-else class="badge" :data-tone="(states[g.state] ?? states.unknown)[1]">{{ (states[g.state] ?? states.unknown)[0] }}</span>
                <small v-if="g.error" class="err">{{ g.error }}</small>
              </td>
              <td class="num tabular">{{ g.installed ?? '—' }}</td>
              <td class="num tabular">{{ g.latest ?? '—' }}</td>
              <td>{{ ago(g.updated_at) }}<small v-if="g.updated_at && g.minutes !== null" class="muted"> · {{ g.minutes < 1 ? '<1' : Math.round(g.minutes) }} мин</small></td>
              <td class="act">
                <span v-if="g.source !== 'steam'" class="muted" title="Эту игру обновляет её лаунчер">Лаунчер</span>
                <span v-else-if="g.state === 'updating' || g.state === 'queued'" class="muted">{{ g.state === 'queued' ? 'Ждёт' : 'Идёт…' }}</span><span v-else-if="g.requested" class="muted">Запрошено</span>
                <button v-else type="button" class="button ghost small" :title="g.state === 'ok' ? 'Проверить файлы игры и докачать, если чего-то не хватает' : 'Обновить сейчас'" @click="update(g)"><RefreshCw aria-hidden="true" />{{ g.state === 'ok' ? 'Проверить' : 'Обновить' }}</button>
              </td>
            </tr>
            <tr v-if="!view(s).length"><td colspan="6" class="muted">Все игры в актуальной версии.</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <form v-if="canManage" class="issue" @submit.prevent="issue.post(`/clubs/${issue.club_id}/game-servers`, { preserveScroll: true })">
      <label>Клуб<select v-model="issue.club_id"><option v-for="c in clubs" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
      <label>Название<input v-model="issue.name" maxlength="120" /></label>
      <button type="submit" class="button" :disabled="issue.processing">Подключить сервер</button>
    </form>
  </section>
</template>

<style scoped>
.gs h2 { display:flex; align-items:center; gap:8px } .gs h2 svg { width:20px; height:20px }
.gs-head { display:flex; justify-content:space-between; gap:16px; align-items:flex-start; flex-wrap:wrap }
.gs-head p { max-width:720px; color:var(--muted) }
.seg { display:inline-flex; border:1px solid var(--border); border-radius:10px; padding:2px; background:var(--surface-2) }
.seg button { border:0; background:none; padding:6px 12px; border-radius:8px; font:inherit; font-size:13px; color:var(--muted); cursor:pointer }
.seg button.on { background:var(--surface); color:var(--text); box-shadow:0 1px 2px rgba(0,0,0,.08) }
.install { border:1px solid var(--border); background:var(--surface-2); border-radius:12px; padding:12px 14px; margin:12px 0 }
.install p { margin:0 0 8px }
.cmd { display:flex; gap:8px; align-items:center } .cmd code { flex:1; overflow-x:auto; white-space:nowrap; padding:8px 10px; background:var(--field); border:1px solid var(--border); border-radius:8px; font-size:12.5px }
.cmd button { display:inline-flex; gap:6px; align-items:center } .cmd svg { width:15px; height:15px }
.srv { border-top:1px solid var(--border); padding-top:14px; margin-top:14px }
.srv-head { display:flex; align-items:center; gap:12px; margin-bottom:8px; flex-wrap:wrap }
.srv-icon { width:36px; height:36px; border-radius:10px; display:grid; place-items:center; background:var(--surface-2); color:var(--muted) }
.srv-icon.on { background:var(--success-bg); color:var(--success) } .srv-icon svg { width:18px; height:18px }
.srv-title { flex:1; display:flex; flex-direction:column; min-width:200px } .srv-title small { color:var(--muted) }
.srv-count { color:var(--muted); font-size:13px }
.launchers { display:flex; gap:8px; flex-wrap:wrap; margin:0 0 10px 48px }
.lchip { display:inline-flex; align-items:center; gap:6px; font-size:12.5px; padding:4px 10px; border-radius:20px; background:var(--success-bg); color:var(--success) }
.lchip i { width:7px; height:7px; border-radius:50%; background:currentColor }
.lchip.off { background:var(--error-bg); color:var(--error) }
.srv td:first-child { min-width:190px; overflow-wrap:normal; word-break:normal }
.app { display:block; color:var(--subtle); font-size:11.5px }
.err { display:block; color:var(--error); font-size:12px; margin-top:3px; max-width:360px }
.prog { min-width:200px; max-width:280px }
.prog-top { display:flex; justify-content:space-between; font-size:12.5px; color:var(--info); margin-bottom:5px } .prog-top b { font-variant-numeric:tabular-nums; color:var(--text) }
.bar { height:6px; border-radius:3px; background:var(--surface-2); overflow:hidden; position:relative }
.bar i { display:block; height:100%; border-radius:3px; background:linear-gradient(90deg,#86ae00,#c2f603); transition:width .8s ease }
.bar.indeterminate i { position:absolute; width:35%; animation:slide 1.4s ease-in-out infinite }
@keyframes slide { 0% { left:-35% } 100% { left:100% } }
@media (prefers-reduced-motion: reduce) { .bar.indeterminate i { animation:none; width:100%; opacity:.5 } }
.prog small { display:block; margin-top:4px; font-size:11.5px; color:var(--muted); font-variant-numeric:tabular-nums }
.num { text-align:right; white-space:nowrap } .act { text-align:right; white-space:nowrap }
.act button { display:inline-flex; gap:5px; align-items:center } .act svg { width:14px; height:14px }
.badge[data-tone=danger] { color:var(--error); background:var(--error-bg); border-color:transparent }
.issue { display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap; margin-top:16px; padding-top:14px; border-top:1px solid var(--border) }
.issue label { display:flex; flex-direction:column; gap:4px; font-size:13px; color:var(--muted) }
.muted { color:var(--muted) }
</style>
