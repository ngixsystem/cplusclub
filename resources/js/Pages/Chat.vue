<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { ArrowUpRight, Check, CircleAlert, Clock, ImagePlus, MessageCircle, Reply, SendHorizontal, X } from 'lucide-vue-next';
import Shell from '../Layouts/Shell.vue';
import { compressPhoto } from '../Components/photos';

type Chat = { id: number; club_id: number; club: string; title: string; unread: number };
type Msg = { id: number; kind: 'in' | 'out' | 'bot' | 'system'; mine: boolean; author: string; text: string | null; photo: string | null;
  status: string; edited: boolean; at: string; reply: { id: number; author: string; text: string } | null };
const props = defineProps<{ chats: Chat[]; current: number | null; me: number }>();

const currentId = ref<number | null>(props.current);
const chat = computed(() => props.chats.find(c => c.id === currentId.value) ?? null);
const messages = ref<Msg[]>([]);
const more = ref(false), quiet = ref(false), loading = ref(false), loadError = ref('');
let since = '', timer: number | undefined, gen = 0;
const list = ref<HTMLElement | null>(null);

const xsrf = () => decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] ?? '');
const lastId = () => messages.value.reduce((m, x) => Math.max(m, x.id), 0);
const nearBottom = () => { const el = list.value; return !el || el.scrollHeight - el.scrollTop - el.clientHeight < 120; };
const toBottom = () => nextTick(() => { const go = () => { if (list.value) list.value.scrollTop = list.value.scrollHeight; }; go(); requestAnimationFrame(go); setTimeout(go, 250); });

async function get(params: Record<string, string | number>) {
  const r = await fetch(`/chat/${currentId.value}/messages?` + new URLSearchParams(params as Record<string, string>), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
  if (!r.ok) throw new Error(r.status === 429 ? 'Слишком часто — подождите минуту.' : 'Не удалось загрузить сообщения.');
  return r.json() as Promise<{ now: string; more: boolean | null; quiet: boolean; messages: Msg[] }>;
}
function merge(rows: Msg[]) {
  const byId = new Map(messages.value.map(m => [m.id, m]));
  for (const m of rows) byId.set(m.id, m);
  messages.value = [...byId.values()].sort((a, b) => a.id - b.id);
}
async function open() {
  const g = ++gen; messages.value = []; loadError.value = ''; loading.value = true;
  try {
    const d = await get({}); if (g !== gen) return;
    messages.value = d.messages; more.value = !!d.more; quiet.value = d.quiet; since = d.now; toBottom();
    router.reload({ only: ['chats'] });   // the header badge drops the chat just read
  } catch (e) { loadError.value = (e as Error).message; } finally { if (g === gen) loading.value = false; }
}
async function poll() {
  if (!currentId.value || loading.value) return;
  const g = gen;
  try {
    const d = await get({ after: lastId(), since }); if (g !== gen) return;
    const stick = nearBottom(); since = d.now; quiet.value = d.quiet; loadError.value = '';
    if (d.messages.length) { merge(d.messages); if (stick) toBottom(); }
  } catch { /* the next tick retries */ }
}
async function older() {
  const first = messages.value[0]; if (!first || !more.value) return;
  const el = list.value, h = el?.scrollHeight ?? 0, g = gen;
  try {
    const d = await get({ before: first.id }); if (g !== gen) return;
    merge(d.messages); more.value = !!d.more;
    nextTick(() => { if (el) el.scrollTop = el.scrollHeight - h; });
  } catch { /* keep what we have */ }
}
function schedule() { clearTimeout(timer); timer = window.setTimeout(async () => { await poll(); schedule(); }, document.hidden ? 15000 : 2500); }
function onScroll() { if (list.value && list.value.scrollTop < 80) older(); }

watch(currentId, (id) => { if (id) { history.replaceState(history.state, '', `/chat?c=${id}`); open(); } });
onMounted(() => { if (currentId.value) open(); schedule(); document.addEventListener('visibilitychange', onVisible); });
onUnmounted(() => { clearTimeout(timer); document.removeEventListener('visibilitychange', onVisible); });
function onVisible() { if (!document.hidden) { poll(); schedule(); } }

/* Composer */
const text = ref(''), photo = ref<File | null>(null), preview = ref(''), replyTo = ref<Msg | null>(null), sending = ref(false), sendError = ref('');
const box = ref<HTMLTextAreaElement | null>(null), fileInput = ref<HTMLInputElement | null>(null);
watch(photo, (f) => { if (preview.value) URL.revokeObjectURL(preview.value); preview.value = f ? URL.createObjectURL(f) : ''; });
async function pick(e: Event) {
  const f = (e.target as HTMLInputElement).files?.[0]; (e.target as HTMLInputElement).value = '';
  if (f) photo.value = await compressPhoto(f);
}
async function paste(e: ClipboardEvent) {
  const f = Array.from(e.clipboardData?.files ?? []).find(x => x.type.startsWith('image/'));
  if (f) { e.preventDefault(); photo.value = await compressPhoto(f); }
}
function grow() { const el = box.value; if (!el) return; el.style.height = 'auto'; el.style.height = Math.min(el.scrollHeight, 160) + 'px'; }
function key(e: KeyboardEvent) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(); } }
async function send() {
  if (sending.value || !currentId.value || (!text.value.trim() && !photo.value)) return;
  sending.value = true; sendError.value = '';
  const fd = new FormData();
  if (text.value.trim()) fd.append('text', text.value.trim());
  if (photo.value) fd.append('photo', photo.value);
  if (replyTo.value) fd.append('reply_to', String(replyTo.value.id));
  try {
    const r = await fetch(`/chat/${currentId.value}/messages`, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() }, body: fd });
    const d = await r.json().catch(() => ({}));
    if (r.status === 422) throw new Error(Object.values(d.errors ?? {}).flat()[0] as string || 'Проверьте сообщение.');
    if (!r.ok && !d.id) throw new Error(r.status === 429 ? 'Слишком много сообщений — подождите минуту.' : 'Не удалось отправить.');
    if (d.error) sendError.value = d.error;
    text.value = ''; photo.value = null; replyTo.value = null; nextTick(grow);
    await poll(); toBottom();
  } catch (e) { sendError.value = (e as Error).message; } finally { sending.value = false; box.value?.focus(); }
}
function reply(m: Msg) { replyTo.value = m; box.value?.focus(); }
function jump(id: number) {
  const el = document.getElementById('m' + id); if (!el) return;
  el.scrollIntoView({ block: 'center', behavior: 'smooth' }); el.classList.add('flash'); setTimeout(() => el.classList.remove('flash'), 1200);
}

/* Formatting */
const time = (s: string) => new Date(s).toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' });
function day(s: string) {
  const d = new Date(s), t = new Date(); const y = new Date(); y.setDate(t.getDate() - 1);
  if (d.toDateString() === t.toDateString()) return 'Сегодня';
  if (d.toDateString() === y.toDateString()) return 'Вчера';
  return d.toLocaleDateString('ru-RU', { day: 'numeric', month: 'long', ...(d.getFullYear() !== t.getFullYear() ? { year: 'numeric' } : {}) });
}
const rows = computed(() => messages.value.map((m, i) => {
  const p = messages.value[i - 1];
  const newDay = !p || new Date(p.at).toDateString() !== new Date(m.at).toDateString();
  const grouped = !!p && !newDay && p.kind === m.kind && p.author === m.author && p.kind !== 'system' && new Date(m.at).getTime() - new Date(p.at).getTime() < 5 * 60000;
  return { m, newDay, grouped };
}));
const hue = (s: string) => { let h = 0; for (const c of s) h = (h * 31 + c.charCodeAt(0)) % 360; return h; };
const initials = (s: string) => s.replace(/^@/, '').split(/\s+/).slice(0, 2).map(w => w[0] ?? '').join('').toUpperCase() || '?';
const linkify = (s: string) => s.replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]!))
  .replace(/https?:\/\/[^\s<]+/g, u => `<a href="${u}" target="_blank" rel="noopener noreferrer">${u}</a>`);
const viewer = ref<string | null>(null);
function selectChat(id: number) { if (id !== currentId.value) currentId.value = id; }
const picked = ref<number | null>(null);
</script>

<template>
  <Head title="Чат клуба" />
  <Shell>
    <div v-if="!chats.length" class="panel empty-chat">
      <MessageCircle aria-hidden="true" />
      <h1>Чат клуба</h1>
      <p>У ваших клубов пока нет подключённой Telegram-группы. Владелец добавляет её в «Интеграциях»: токен бота и ID группы. Бот должен быть администратором группы.</p>
    </div>
    <div v-else class="chat" :class="{ single: chats.length === 1 }">
      <aside v-if="chats.length > 1" class="rooms" aria-label="Чаты клубов">
        <button v-for="c in chats" :key="c.id" type="button" class="room" :class="{ on: c.id === currentId }" @click="selectChat(c.id)">
          <span class="room-avatar">{{ initials(c.club) }}</span>
          <span class="room-text"><b>{{ c.club }}</b><small>{{ c.title }}</small></span>
          <span v-if="c.unread && c.id !== currentId" class="count">{{ c.unread > 99 ? '99+' : c.unread }}</span>
        </button>
      </aside>

      <section v-if="chat" class="room-pane" :aria-label="'Чат ' + chat.club">
        <header class="room-head">
          <span class="room-avatar">{{ initials(chat.club) }}</span>
          <div class="room-title"><h1>{{ chat.title }}</h1><p>{{ chat.club }} · Telegram-группа</p></div>
          <a :href="`/chats/${chat.id}/open`" target="_blank" rel="noopener" class="button ghost open-tg" title="Открыть эту группу в Telegram"><ArrowUpRight aria-hidden="true" /><span>В Telegram</span></a>
        </header>

        <div ref="list" class="feed" role="log" aria-live="polite" @scroll.passive="onScroll">
          <p v-if="loading" class="feed-note">Загружаем сообщения…</p>
          <p v-else-if="loadError" class="feed-note error">{{ loadError }}</p>
          <template v-else>
            <p v-if="more" class="feed-note">Прокрутите вверх, чтобы загрузить ранние сообщения</p>
            <div v-if="!messages.length" class="feed-empty">
              <MessageCircle aria-hidden="true" />
              <p>Здесь появятся сообщения группы — с этого момента. Напишите первым: бот отправит сообщение в Telegram от вашего имени.</p>
            </div>
            <template v-for="r in rows" :key="r.m.id">
              <div v-if="r.newDay" class="day"><span>{{ day(r.m.at) }}</span></div>
              <p v-if="r.m.kind === 'system'" class="system"><b>{{ r.m.author }}</b> {{ r.m.text }}</p>
              <div v-else :id="'m' + r.m.id" class="msg" :class="[r.m.mine ? 'mine' : r.m.kind, { grouped: r.grouped, picked: picked === r.m.id }]" @click="picked = picked === r.m.id ? null : r.m.id">
                <span v-if="!r.m.mine && !r.grouped" class="ava" :class="{ bot: r.m.kind === 'bot' }" :style="r.m.kind === 'bot' ? undefined : { '--h': hue(r.m.author) }" aria-hidden="true">{{ r.m.kind === 'bot' ? 'C+' : initials(r.m.author) }}</span>
                <span v-else-if="!r.m.mine" class="ava-gap" aria-hidden="true"></span>
                <div class="bubble">
                  <p v-if="!r.grouped && !r.m.mine" class="author" :style="r.m.kind === 'in' ? { '--h': hue(r.m.author) } : undefined">{{ r.m.author }}<span v-if="r.m.kind === 'out'" class="tag">C+club</span></p>
                  <button v-if="r.m.reply" type="button" class="quote" @click="jump(r.m.reply.id)"><b>{{ r.m.reply.author }}</b><span>{{ r.m.reply.text || 'Сообщение' }}</span></button>
                  <button v-if="r.m.photo" type="button" class="photo" @click="viewer = r.m.photo"><img :src="r.m.photo" alt="Фото из чата" loading="lazy" /></button>
                  <p v-if="r.m.text" class="text" v-html="linkify(r.m.text)"></p>
                  <span class="meta">
                    <span v-if="r.m.edited">изм.</span>{{ time(r.m.at) }}
                    <template v-if="r.m.kind === 'out'">
                      <Clock v-if="r.m.status === 'pending'" aria-label="Отправляется" />
                      <CircleAlert v-else-if="r.m.status === 'failed'" class="failed" aria-label="Не отправлено" />
                      <Check v-else aria-label="Отправлено в группу" />
                    </template>
                  </span>
                </div>
                <button type="button" class="reply-btn" aria-label="Ответить" title="Ответить" @click.stop="reply(r.m)"><Reply aria-hidden="true" /></button>
              </div>
            </template>
            <p v-if="quiet && messages.length" class="feed-note hint">Видны только сообщения бота и C+club? Сделайте бота администратором группы — тогда он увидит всю переписку.</p>
          </template>
        </div>

        <form class="composer" @submit.prevent="send">
          <div v-if="replyTo || preview" class="attach-row">
            <div v-if="replyTo" class="replying"><Reply aria-hidden="true" /><span><b>{{ replyTo.author }}</b>{{ replyTo.text ? ' · ' + replyTo.text.slice(0, 120) : ' · Фото' }}</span>
              <button type="button" class="icon-button ghost" aria-label="Не отвечать" @click="replyTo = null"><X aria-hidden="true" /></button></div>
            <div v-if="preview" class="thumb"><img :src="preview" alt="Фото к отправке" /><button type="button" aria-label="Убрать фото" @click="photo = null"><X aria-hidden="true" /></button></div>
          </div>
          <p v-if="sendError" class="send-error" role="alert">{{ sendError }}</p>
          <div class="input-row">
            <button type="button" class="icon-button ghost" aria-label="Приложить фото" title="Фото" @click="fileInput?.click()"><ImagePlus aria-hidden="true" /></button>
            <input ref="fileInput" type="file" accept="image/*" hidden @change="pick" />
            <textarea ref="box" v-model="text" rows="1" maxlength="3800" placeholder="Сообщение в группу клуба…" aria-label="Сообщение" @input="grow" @keydown="key" @paste="paste"></textarea>
            <button type="submit" class="send" :disabled="sending || (!text.trim() && !photo)" aria-label="Отправить"><SendHorizontal aria-hidden="true" /></button>
          </div>
          <p class="composer-hint">Бот отправит в группу от вашего имени · Enter — отправить, Shift+Enter — новая строка</p>
        </form>
      </section>
    </div>

    <Transition name="fade">
      <div v-if="viewer" class="viewer" role="dialog" aria-label="Фото" @click="viewer = null" @keydown.esc="viewer = null" tabindex="-1">
        <img :src="viewer" alt="Фото из чата" />
        <button type="button" class="viewer-close" aria-label="Закрыть"><X aria-hidden="true" /></button>
      </div>
    </Transition>
  </Shell>
</template>

<style scoped>
.chat { display:grid; grid-template-columns:280px 1fr; height:calc(100dvh - 120px); min-height:480px; border:1px solid var(--border); border-radius:var(--radius-card); background:var(--surface); overflow:hidden }
.chat.single { grid-template-columns:1fr }
.rooms { border-right:1px solid var(--border); padding:8px; overflow-y:auto; background:var(--sidebar) }
.room { width:100%; display:flex; align-items:center; gap:10px; padding:10px; border:0; border-radius:12px; background:none; text-align:left; color:var(--text); cursor:pointer }
.room:hover { background:var(--hover) } .room.on { background:var(--active) }
.room-text { display:flex; flex-direction:column; min-width:0; flex:1 } .room-text b { font-weight:600 }
.room-text small { color:var(--muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis }
.room-avatar { flex:none; width:40px; height:40px; border-radius:50%; display:grid; place-items:center; background:#09090b; color:#c2f603; font-weight:700; font-size:14px; letter-spacing:.02em }
.count { min-width:22px; height:22px; padding:0 7px; border-radius:11px; background:#c2f603; color:#09090b; font-size:12px; font-weight:700; display:grid; place-items:center }

.room-pane { display:flex; flex-direction:column; min-width:0; min-height:0 }
.room-head { display:flex; align-items:center; gap:12px; padding:12px 16px; border-bottom:1px solid var(--border) }
.room-title { flex:1; min-width:0 } .room-title h1 { font-size:16px; margin:0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis }
.room-title p { margin:0; color:var(--muted); font-size:13px }
.open-tg { display:inline-flex; align-items:center; gap:6px; height:34px; padding:0 12px } .open-tg svg { width:16px; height:16px }

.feed { flex:1; overflow-y:auto; padding:16px 18px 8px; display:flex; flex-direction:column; gap:2px; background:var(--surface-2); overscroll-behavior:contain }
.feed-note { align-self:center; color:var(--muted); font-size:13px; margin:8px 0 } .feed-note.error { color:var(--error) }
.feed-note.hint { max-width:520px; text-align:center; background:var(--warning-bg); color:var(--warning); padding:8px 12px; border-radius:10px }
.feed-empty { margin:auto; text-align:center; color:var(--muted); max-width:380px } .feed-empty svg { width:36px; height:36px; opacity:.5 }
.day { align-self:center; margin:14px 0 8px } .day span { font-size:12px; font-weight:600; color:var(--muted); background:var(--surface); border:1px solid var(--border); padding:3px 10px; border-radius:20px }
.system { align-self:center; font-size:12.5px; color:var(--muted); margin:6px 0 }

.msg { display:flex; align-items:flex-end; gap:8px; max-width:min(680px, 86%); margin-top:8px; position:relative }
.msg.grouped { margin-top:2px }
.msg.mine { align-self:flex-end; flex-direction:row-reverse }
.ava, .ava-gap { flex:none; width:32px; height:32px }
.ava { border-radius:50%; display:grid; place-items:center; font-size:12px; font-weight:700; color:#fff; background:hsl(var(--h) 55% 45%) }
.ava.bot { background:#09090b; color:#c2f603 }
.bubble { position:relative; padding:7px 11px 6px; border-radius:16px; background:var(--surface); border:1px solid var(--border); min-width:72px; box-shadow:0 1px 1px rgba(9,9,11,.03) }
.msg:not(.grouped):not(.mine) .bubble { border-bottom-left-radius:6px }
.msg.mine .bubble { background:#e9fbb0; border-color:#d6f27a; color:#09090b }
.msg.mine:not(.grouped) .bubble { border-bottom-right-radius:6px }
.msg.bot .bubble { background:var(--surface); border-style:dashed }
.author { margin:0 0 2px; font-size:13px; font-weight:600; color:hsl(var(--h, 220) 55% 38%) }
.msg.bot .author { color:var(--muted) }
.tag { margin-left:6px; font-size:10.5px; font-weight:700; padding:1px 6px; border-radius:6px; background:#09090b; color:#c2f603; vertical-align:1px }
.text { margin:0; white-space:pre-wrap; word-break:break-word; line-height:1.42; font-size:14.5px }
.text :deep(a) { color:var(--info); text-decoration:underline }
.meta { float:right; display:inline-flex; align-items:center; gap:4px; margin:4px 0 -2px 10px; font-size:11px; color:var(--muted); font-variant-numeric:tabular-nums }
.meta svg { width:13px; height:13px } .meta .failed { color:var(--error) }
.quote { display:flex; flex-direction:column; align-items:flex-start; justify-content:flex-start; height:auto; min-height:0; text-align:left; width:100%; border:0; border-left:3px solid #86ae00; background:rgba(134,174,0,.1); border-radius:6px; padding:4px 8px; margin:2px 0 5px; cursor:pointer; color:inherit; font-size:12.5px }
.quote b { font-weight:600 } .quote span { color:var(--muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:min(420px, 100%) }
.bubble { min-width:0; max-width:100% } .quote { max-width:100%; overflow:hidden }
.photo { display:block; padding:0; border:0; background:none; margin:3px 0 4px; cursor:zoom-in }
.photo img { display:block; max-width:min(360px, 100%); max-height:320px; border-radius:10px; object-fit:cover }
.reply-btn { align-self:center; opacity:0; border:0; background:var(--surface); border:1px solid var(--border); width:28px; height:28px; border-radius:50%; display:grid; place-items:center; color:var(--muted); cursor:pointer; transition:opacity .15s }
.reply-btn svg { width:14px; height:14px }
.msg:hover .reply-btn, .reply-btn:focus-visible { opacity:1 }
.msg.flash .bubble { animation:flash 1.2s ease }
@keyframes flash { 0%,40% { box-shadow:0 0 0 3px #c2f603 } 100% { box-shadow:none } }

.composer { border-top:1px solid var(--border); padding:10px 12px 8px; background:var(--surface) }
.attach-row { display:flex; gap:10px; align-items:center; margin-bottom:8px }
.replying { flex:1; display:flex; align-items:center; gap:8px; min-width:0; border-left:3px solid #86ae00; padding:2px 4px 2px 10px; font-size:13px }
.replying > svg { width:16px; height:16px; color:#86ae00; flex:none } .replying span { flex:1; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; color:var(--muted) } .replying b { color:var(--text) }
.thumb { position:relative } .thumb img { width:64px; height:64px; object-fit:cover; border-radius:10px; display:block }
.thumb button { position:absolute; top:-6px; right:-6px; width:22px; height:22px; border-radius:50%; border:0; background:#09090b; color:#fff; display:grid; place-items:center; cursor:pointer }
.thumb button svg { width:13px; height:13px }
.input-row { display:flex; align-items:flex-end; gap:6px }
textarea { flex:1; resize:none; min-height:40px; height:40px; border:1px solid var(--border); border-radius:20px; padding:9px 14px; font:inherit; font-size:14.5px; line-height:1.4; background:var(--field); color:var(--text); max-height:160px }
textarea:focus { outline:none; border-color:var(--border-strong); box-shadow:0 0 0 3px var(--ring) }
.send { flex:none; width:40px; height:40px; border-radius:50%; border:0; background:#c2f603; color:#09090b; display:grid; place-items:center; cursor:pointer; transition:transform .12s, opacity .15s }
.send svg { width:19px; height:19px } .send:not(:disabled):active { transform:scale(.92) } .send:disabled { opacity:.4; cursor:default }
.send-error { margin:0 0 6px; color:var(--error); font-size:13px }
.composer-hint { margin:5px 0 0 46px; font-size:11.5px; color:var(--subtle) }

.empty-chat { text-align:center; max-width:520px; margin:40px auto } .empty-chat svg { width:40px; height:40px; color:var(--muted) } .empty-chat p { color:var(--muted) }
.viewer { position:fixed; inset:0; z-index:80; background:rgba(9,9,11,.86); display:grid; place-items:center; padding:24px; cursor:zoom-out }
.viewer img { max-width:100%; max-height:100%; border-radius:8px }
.viewer-close { position:absolute; top:16px; right:16px; width:40px; height:40px; border-radius:50%; border:0; background:rgba(255,255,255,.12); color:#fff; display:grid; place-items:center }
.fade-enter-active, .fade-leave-active { transition:opacity .15s } .fade-enter-from, .fade-leave-to { opacity:0 }


@media (max-width:760px) {
  .chat { grid-template-columns:1fr; grid-template-rows:auto minmax(0,1fr); height:calc(100dvh - 96px); border-radius:12px }
  .chat.single { grid-template-rows:minmax(0,1fr) }
  .rooms { display:flex; gap:6px; border-right:0; border-bottom:1px solid var(--border); overflow-x:auto; padding:6px }
  .room { width:auto; flex:none; padding:6px 10px } .room-avatar { width:32px; height:32px; font-size:12px } .room-text small { display:none }
  .room-head .room-avatar { display:none } .open-tg span { display:none }
  .msg { max-width:94% } .composer-hint { display:none } .reply-btn { display:none } .msg.picked .reply-btn { display:grid; opacity:1 }
}
</style>

<style>
/* Own messages on the dark theme: a deep lime instead of the bright light-theme fill. */
:root[data-theme=dark] .chat .msg.mine .bubble { background:#26330a; border-color:#3a4d0e; color:#eef7d6 }
:root[data-theme=dark] .chat .msg.mine .meta { color:#a3b37a }
</style>
