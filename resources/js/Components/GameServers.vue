<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { ChevronDown, Copy, Eye, EyeOff, Gamepad2, RefreshCw, Search, Server } from 'lucide-vue-next';

type Game = { id: number; app_id: number | null; source: string; name: string; installed: string | null; latest: string | null; state: string; error: string | null; updated_at: string | null; minutes: number | null; requested: boolean;
  progress: { pct: number; done: number | null; total: number | null; stage: string | null; at: string | null } | null };
type Launcher = { key: string; name: string; running: boolean; auto_update: boolean | null };
type GServer = { id: number; club_id: number; name: string; hostname: string | null; launchers: Launcher[]; last_seen_at: string | null; online: boolean; busy: boolean; games: Game[] };
const props = defineProps<{ servers: GServer[]; clubs: { id: number; name: string }[]; canManage: boolean; install: { club_id: number; command: string } | null }>();

const sources: Record<string, string> = { steam: 'Steam', riot: 'Riot Client', lesta: 'Lesta Game Center', wargaming: 'Wargaming Game Center' };
const clubName = (id: number) => props.clubs.find(c => c.id === id)?.name ?? '';
const states: Record<string, [string, string]> = {
  ok: ['Актуальна', 'success'], outdated: ['Есть обновление', 'warning'], updating: ['Обновляется', 'info'], queued: ['В очереди', ''],
  failed: ['Ошибка', 'danger'], unknown: ['Нет данных', ''], not_owned: ['Нет в аккаунте', ''],
};
const ago = (s: string | null) => {
  if (!s) return '—';
  const m = Math.round((Date.now() - new Date(s).getTime()) / 60000);
  return m < 1 ? 'только что' : m < 60 ? `${m} мин назад` : m < 1440 ? `${Math.round(m / 60)} ч назад` : new Date(s).toLocaleDateString('ru-RU', { day: 'numeric', month: 'short' });
};

/* Clubs: one tab per club that has a game server */
const clubTabs = computed(() => {
  const ids = [...new Set(props.servers.map(s => s.club_id))];
  return ids.map(id => {
    const games = props.servers.filter(s => s.club_id === id).flatMap(s => s.games);
    return { id, name: clubName(id), attention: games.filter(g => ['failed', 'outdated'].includes(g.state)).length };
  }).sort((a, b) => a.name.localeCompare(b.name, 'ru'));
});
const club = ref<number | null>(null);
watch(clubTabs, (t) => { if (!t.some(c => c.id === club.value)) club.value = t[0]?.id ?? null; }, { immediate: true });
const clubServers = computed(() => props.servers.filter(s => s.club_id === club.value));

/* Groups inside a server */
const query = ref('');
const showNotOwned = ref(false);
const showOk = ref<Record<number, boolean>>({});
const byName = (a: Game, b: Game) => a.name.localeCompare(b.name, 'ru', { numeric: true, sensitivity: 'base' });
const match = (g: Game) => !query.value.trim() || g.name.toLowerCase().includes(query.value.trim().toLowerCase()) || String(g.app_id ?? '').includes(query.value.trim());
function groups(s: GServer) {
  const list = s.games.filter(match);
  const searching = !!query.value.trim();
  const pick = (st: string[]) => list.filter(g => st.includes(g.state)).sort(byName);
  const running = list.filter(g => g.state === 'updating' || g.state === 'queued')
    .sort((a, b) => (a.state === 'updating' ? 0 : 1) - (b.state === 'updating' ? 0 : 1) || byName(a, b));
  return [
    { key: 'run', title: 'Сейчас обновляются', games: running, open: true, toggle: false },
    { key: 'attention', title: 'Требуют внимания', games: pick(['failed', 'outdated', 'unknown']), open: true, toggle: false },
    { key: 'ok', title: 'Актуальные', games: pick(['ok']), open: !!showOk.value[s.id] || searching, toggle: true },
    ...(showNotOwned.value || searching ? [{ key: 'not_owned', title: 'Нет в аккаунте Steam', games: pick(['not_owned']), open: true, toggle: false }] : []),
  ].filter(g => g.games.length);
}
const count = (s: GServer, st: string[]) => s.games.filter(g => st.includes(g.state)).length;

const issue = useForm({ club_id: props.clubs[0]?.id ?? 0, name: 'Игровой сервер' });
const copied = ref(false);
async function copy(text: string) { try { await navigator.clipboard.writeText(text); copied.value = true; setTimeout(() => (copied.value = false), 1500); } catch { /* select manually */ } }
const update = (g: Game) => router.post(`/server-games/${g.id}/update`, {}, { preserveScroll: true });
const revoke = (s: GServer) => { if (confirm(`Отключить «${s.name}»? Скрипт на сервере перестанет отправлять данные.`)) router.post(`/clubs/${s.club_id}/game-servers/${s.id}/revoke`, {}, { preserveScroll: true }); };
const hasAny = computed(() => props.servers.length > 0);
const notOwnedTotal = computed(() => clubServers.value.reduce((n, s) => n + count(s, ['not_owned']), 0));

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
      <h2><Gamepad2 aria-hidden="true" />Игры на сервере клуба</h2>
      <p>Steam-игры обновляются сами через SteamCMD, как только выходит новая сборка. Valorant и танки обновляют их лаунчеры — скрипт держит их запущенными и следит за версиями.</p>
    </div>

    <div v-if="install" class="install">
      <p><b>Команда установки для {{ clubName(install.club_id) }}</b> — выполните в PowerShell от имени администратора на игровом сервере. Токен показан один раз.</p>
      <div class="cmd"><code>{{ install.command }}</code><button type="button" class="button secondary" @click="copy(install.command)"><Copy aria-hidden="true" />{{ copied ? 'Скопировано' : 'Копировать' }}</button></div>
      <p class="muted">Потом впишите логин Steam в <code>C:\ProgramData\CClubSteamUpdate\config.json</code> и один раз войдите в SteamCMD вручную — команду скрипт покажет в конце установки.</p>
    </div>

    <p v-if="!hasAny && !install" class="muted">Ни один сервер ещё не подключён.</p>

    <template v-if="hasAny">
      <div class="toolbar">
        <div v-if="clubTabs.length > 1" class="tabs" role="tablist" aria-label="Клубы">
          <button v-for="c in clubTabs" :key="c.id" type="button" role="tab" :aria-selected="club === c.id" :class="{ on: club === c.id }" @click="club = c.id">
            {{ c.name }}<span v-if="c.attention" class="tab-count">{{ c.attention }}</span>
          </button>
        </div>
        <h3 v-else class="club-title">{{ clubTabs[0]?.name }}</h3>
        <div class="tools">
          <label class="search"><Search aria-hidden="true" /><input v-model="query" type="search" placeholder="Найти игру" aria-label="Найти игру" /></label>
          <button v-if="notOwnedTotal" type="button" class="button ghost small toggle" :aria-pressed="showNotOwned" @click="showNotOwned = !showNotOwned">
            <component :is="showNotOwned ? EyeOff : Eye" aria-hidden="true" />{{ showNotOwned ? 'Скрыть' : 'Показать' }} игры не из аккаунта · {{ notOwnedTotal }}
          </button>
        </div>
      </div>

      <div v-for="s in clubServers" :key="s.id" class="srv">
        <div class="srv-head">
          <span class="srv-icon" :class="{ on: s.online || s.busy }"><Server aria-hidden="true" /></span>
          <div class="srv-title"><b>{{ s.name }}</b><small><template v-if="s.hostname && s.hostname !== s.name">{{ s.hostname }} · </template>{{ s.online ? 'на связи' : s.busy ? 'обновляет игры' : 'нет связи' }}, {{ ago(s.last_seen_at) }}</small></div>
          <button v-if="canManage" type="button" class="button ghost small" @click="revoke(s)">Отключить</button>
        </div>

        <div class="summary">
          <span v-if="count(s, ['updating', 'queued'])" class="sum s-info"><b>{{ count(s, ['updating', 'queued']) }}</b> обновляются</span>
          <span v-if="count(s, ['failed'])" class="sum s-danger"><b>{{ count(s, ['failed']) }}</b> с ошибкой</span>
          <span v-if="count(s, ['outdated'])" class="sum s-warning"><b>{{ count(s, ['outdated']) }}</b> ждут обновления</span>
          <span class="sum s-success"><b>{{ count(s, ['ok']) }}</b> актуальны</span>
          <span v-if="count(s, ['not_owned'])" class="sum"><b>{{ count(s, ['not_owned']) }}</b> нет в аккаунте</span>
          <span v-for="l in s.launchers" :key="l.key" class="lchip" :class="{ off: !l.running || l.auto_update === false }" :title="!l.running ? 'Лаунчер не запущен — его игры не обновляются' : l.auto_update === false ? 'В лаунчере выключено автообновление' : 'Запущен, обновляет игры сам'">
            <i aria-hidden="true"></i>{{ l.name }}{{ !l.running ? ' · не запущен' : l.auto_update === false ? ' · автообновление выкл.' : '' }}
          </span>
        </div>

        <p v-if="!s.games.length" class="muted">Скрипт ещё не прислал список игр. Он отчитывается каждые 3 минуты.</p>

        <div v-for="grp in groups(s)" :key="grp.key" class="grp">
          <button v-if="grp.toggle" type="button" class="grp-head toggle-head" :aria-expanded="grp.open" @click="showOk[s.id] = !showOk[s.id]">
            <ChevronDown :class="{ flip: grp.open }" aria-hidden="true" />{{ grp.title }}<span>{{ grp.games.length }}</span>
          </button>
          <h4 v-else class="grp-head">{{ grp.title }}<span>{{ grp.games.length }}</span></h4>
          <ul v-if="grp.open" class="games">
            <li v-for="g in grp.games" :key="g.id" class="game" :class="'st-' + g.state">
              <div class="g-name"><b :title="g.name">{{ g.name }}</b><small>{{ sources[g.source] ?? g.source }}<template v-if="g.source === 'steam' && g.app_id"> · {{ g.app_id }}</template></small></div>
              <div class="g-status">
                <div v-if="g.state === 'updating'" class="prog" :aria-label="g.progress ? 'Обновление ' + pctText(g.progress.pct) : 'Обновляется'">
                  <div class="prog-top"><span>{{ g.progress ? stages[g.progress.stage ?? 'other'] ?? 'Обновление' : (g.source === 'steam' ? 'Обновляется…' : 'Лаунчер скачивает…') }}</span><b v-if="g.progress">{{ pctText(g.progress.pct) }}</b></div>
                  <div class="bar" :class="{ indeterminate: !g.progress }"><i :style="g.progress ? { width: Math.max(2, Math.min(100, g.progress.pct)) + '%' } : undefined"></i></div>
                  <small v-if="g.progress && g.progress.total">{{ gb(g.progress.done ?? 0) }} из {{ gb(g.progress.total) }}</small>
                </div>
                <span v-else class="badge" :data-tone="(states[g.state] ?? states.unknown)[1]">{{ (states[g.state] ?? states.unknown)[0] }}</span>
                <small v-if="g.error && g.state !== 'not_owned'" class="err" :title="g.error">{{ g.error }}</small>
              </div>
              <div class="g-ver" :title="'На сервере: ' + (g.installed ?? '—') + ' · Последняя: ' + (g.latest ?? '—')">
                <span>{{ g.installed ?? '—' }}</span>
                <template v-if="g.latest && g.latest !== g.installed"><span class="arrow">→</span><b>{{ g.latest }}</b></template>
              </div>
              <div class="g-when">{{ g.updated_at ? ago(g.updated_at) : '' }}</div>
              <div class="g-act">
                <span v-if="g.source !== 'steam'" class="muted" title="Эту игру обновляет её лаунчер">лаунчер</span>
                <span v-else-if="g.state === 'updating' || g.state === 'queued'" class="muted">{{ g.state === 'queued' ? 'ждёт' : 'идёт' }}</span>
                <span v-else-if="g.requested" class="muted">запрошено</span>
                <button v-else type="button" class="button ghost small" :title="g.state === 'ok' ? 'Проверить файлы игры и докачать недостающее' : 'Обновить сейчас'" @click="update(g)"><RefreshCw aria-hidden="true" />{{ g.state === 'ok' ? 'Проверить' : 'Обновить' }}</button>
              </div>
            </li>
          </ul>
        </div>
        <p v-if="s.games.length && !groups(s).length" class="muted">Ничего не найдено.</p>
      </div>
    </template>

    <form v-if="canManage" class="issue" @submit.prevent="issue.post(`/clubs/${issue.club_id}/game-servers`, { preserveScroll: true })">
      <label>Клуб<select v-model="issue.club_id"><option v-for="c in clubs" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
      <label>Название<input v-model="issue.name" maxlength="120" /></label>
      <button type="submit" class="button" :disabled="issue.processing">Подключить сервер</button>
    </form>
  </section>
</template>

<style scoped>
.gs h2 { display:flex; align-items:center; gap:8px } .gs h2 svg { width:20px; height:20px }
.gs-head p { max-width:760px; color:var(--muted); margin-bottom:4px }
.install { border:1px solid var(--border); background:var(--surface-2); border-radius:12px; padding:12px 14px; margin:12px 0 }
.install p { margin:0 0 8px }
.cmd { display:flex; gap:8px; align-items:center } .cmd code { flex:1; overflow-x:auto; white-space:nowrap; padding:8px 10px; background:var(--field); border:1px solid var(--border); border-radius:8px; font-size:12.5px }
.cmd button { display:inline-flex; gap:6px; align-items:center } .cmd svg { width:15px; height:15px }

.toolbar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin:14px 0 4px }
.tabs { display:inline-flex; border:1px solid var(--border); border-radius:12px; padding:3px; background:var(--surface-2) }
.tabs button { display:inline-flex; align-items:center; gap:6px; border:0; background:none; padding:7px 14px; border-radius:9px; font:inherit; font-weight:600; font-size:14px; color:var(--muted); cursor:pointer }
.tabs button.on { background:var(--surface); color:var(--text); box-shadow:0 1px 2px rgba(0,0,0,.12) }
.tab-count { min-width:20px; height:20px; padding:0 6px; border-radius:10px; background:var(--warning-bg); color:var(--warning); font-size:11.5px; display:inline-grid; place-items:center }
.club-title { margin:0; font-size:16px }
.tools { display:flex; gap:8px; align-items:center; flex-wrap:wrap }
.search { display:flex; align-items:center; gap:6px; border:1px solid var(--border); border-radius:10px; padding:0 10px; background:var(--field); height:36px }
.search svg { width:15px; height:15px; color:var(--muted) } .search input { border:0; background:none; outline:none; font:inherit; color:var(--text); width:170px; height:100%; min-height:0; padding:0; box-shadow:none }
.toggle { display:inline-flex; align-items:center; gap:6px } .toggle svg { width:15px; height:15px }

.srv { border-top:1px solid var(--border); padding-top:14px; margin-top:12px }
.srv-head { display:flex; align-items:center; gap:12px }
.srv-icon { width:36px; height:36px; border-radius:10px; display:grid; place-items:center; background:var(--surface-2); color:var(--muted) }
.srv-icon.on { background:var(--success-bg); color:var(--success) } .srv-icon svg { width:18px; height:18px }
.srv-title { flex:1; display:flex; flex-direction:column; min-width:0 } .srv-title small { color:var(--muted) }
.summary { display:flex; flex-wrap:wrap; gap:6px; margin:10px 0 6px 48px }
.sum, .lchip { height:26px; line-height:1; box-sizing:border-box; display:inline-flex; align-items:center; gap:5px; font-size:12.5px; padding:4px 10px; border-radius:20px; background:var(--surface-2); color:var(--muted) }
.sum b { color:var(--text); font-variant-numeric:tabular-nums }
.sum.s-info { color:var(--info) } .sum.s-danger { background:var(--error-bg); color:var(--error) }
.sum.s-warning { background:var(--warning-bg); color:var(--warning) } .sum.s-success { background:var(--success-bg); color:var(--success) }
.sum.s-info b, .sum.s-danger b, .sum.s-warning b, .sum.s-success b { color:inherit }
.lchip { background:var(--success-bg); color:var(--success) } .lchip i { width:7px; height:7px; border-radius:50%; background:currentColor }
.lchip.off { background:var(--error-bg); color:var(--error) }

.grp { margin-top:14px }
.grp-head { display:flex; align-items:center; gap:8px; margin:0 0 6px; font-size:12.5px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:var(--muted) }
.grp-head span { font-weight:600; color:var(--subtle) }
.toggle-head { border:0; background:none; padding:4px 0; cursor:pointer; font-family:inherit; height:auto; min-height:0 }
.toggle-head svg { width:15px; height:15px; transition:transform .15s } .toggle-head svg.flip { transform:rotate(180deg) }
.games { list-style:none; margin:0; padding:0; border:1px solid var(--border); border-radius:12px; overflow:hidden }
.game { display:grid; grid-template-columns:minmax(180px,1.4fr) minmax(220px,1.6fr) minmax(150px,1fr) 90px 110px; gap:14px; align-items:center; padding:10px 14px; border-top:1px solid var(--border) }
.game:first-child { border-top:0 }
.game.st-failed { box-shadow:inset 3px 0 0 var(--error) } .game.st-updating { box-shadow:inset 3px 0 0 #86ae00 }
.g-name { display:flex; flex-direction:column; min-width:0 } .g-name b { overflow:hidden; text-overflow:ellipsis; white-space:nowrap } .g-name small { color:var(--subtle); font-size:12px }
.g-status { min-width:0 }
.err { display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; color:var(--error); font-size:12px; margin-top:4px; line-height:1.35 }
.g-ver { font-size:12.5px; font-variant-numeric:tabular-nums; color:var(--muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis }
.g-ver b { color:var(--text); font-weight:600 } .arrow { margin:0 5px; color:var(--subtle) }
.g-when { font-size:12.5px; color:var(--muted) }
.g-act { text-align:right; white-space:nowrap } .g-act .muted { font-size:12.5px }
.g-act button { display:inline-flex; gap:5px; align-items:center } .g-act svg { width:14px; height:14px }
.badge[data-tone=danger] { color:var(--error); background:var(--error-bg); border-color:transparent }

.prog { max-width:280px }
.prog-top { display:flex; justify-content:space-between; font-size:12.5px; color:var(--info); margin-bottom:5px } .prog-top b { font-variant-numeric:tabular-nums; color:var(--text) }
.bar { height:6px; border-radius:3px; background:var(--surface-2); overflow:hidden; position:relative }
.bar i { display:block; height:100%; border-radius:3px; background:linear-gradient(90deg,#86ae00,#c2f603); transition:width .8s ease }
.bar.indeterminate i { position:absolute; width:35%; animation:slide 1.4s ease-in-out infinite }
@keyframes slide { 0% { left:-35% } 100% { left:100% } }
@media (prefers-reduced-motion: reduce) { .bar.indeterminate i { animation:none; width:100%; opacity:.5 } }
.prog small { display:block; margin-top:4px; font-size:11.5px; color:var(--muted); font-variant-numeric:tabular-nums }

.issue { display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap; margin-top:18px; padding-top:14px; border-top:1px solid var(--border) }
.issue label { display:flex; flex-direction:column; gap:4px; font-size:13px; color:var(--muted) }
.muted { color:var(--muted) }

@media (max-width:900px) {
  .summary { margin-left:0 }
  .game { grid-template-columns:1fr auto; gap:6px 12px }
  .g-name { grid-column:1 } .g-act { grid-column:2; grid-row:1 }
  .g-status { grid-column:1 / -1 } .g-ver { grid-column:1 } .g-when { grid-column:2; text-align:right }
  .search input { width:120px }
}
</style>
