<script setup lang="ts">
/** Steam and CS2 status: what the bots watch, the last outage, and the optional Steam Web API key. */
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Item = { key: string; name: string; state: 'ok' | 'degraded' | 'down' | 'unknown'; detail: string | null; since: string | null; checked_at: string | null };
const props = defineProps<{ status: { items: Item[]; has_key: boolean; links: [string, string][]; incident: { started_at: string } | null; last: { started_at: string; ended_at: string } | null }; canManage: boolean }>();

const label = { ok: 'работает', degraded: 'с перебоями', down: 'не работает', unknown: 'нет данных' } as const;
const when = (s: string | null) => s ? new Date(s).toLocaleString('ru-RU', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—';
const checked = computed(() => props.status.items.map(i => i.checked_at).filter(Boolean).sort().at(-1) ?? null);
const bad = computed(() => props.status.items.filter(i => i.state === 'down' || i.state === 'degraded'));
const keyOpen = ref(false);
const form = useForm({ key: '' });
const saveKey = () => form.post('/updates/steam-key', { preserveScroll: true, onSuccess: () => { form.reset(); keyOpen.value = false; } });
const removeKey = () => { if (confirm('Удалить ключ? Статус входа и матчмейкинга CS2 перестанет проверяться.')) router.post('/updates/steam-key', { key: '' }, { preserveScroll: true }); };
const check = () => router.post('/updates/steam-check', {}, { preserveScroll: true });
</script>

<template>
  <section class="panel ss">
    <header class="ss-head">
      <div>
        <h2>Steam и CS2</h2>
        <p v-if="status.incident" class="bad">Сбой с {{ when(status.incident.started_at) }} — боты клубов уже предупреждены.</p>
        <p v-else-if="bad.length" class="warn">Есть отклонения, ждём вторую проверку перед уведомлением.</p>
        <p v-else>Всё работает. При сбое бот напишет в группы клубов со снимком статуса и ссылками на Downdetector.</p>
      </div>
      <div class="ss-actions">
        <a v-for="[t, u] in status.links" :key="u" :href="u" target="_blank" rel="noopener">{{ t }}</a>
        <button v-if="canManage" type="button" class="button secondary small" @click="check">Проверить сейчас</button>
      </div>
    </header>

    <ul class="ss-list">
      <li v-for="i in status.items" :key="i.key" :data-state="i.state">
        <i aria-hidden="true"></i><b>{{ i.name }}</b><span class="d">{{ i.detail ?? '' }}</span><span class="s">{{ label[i.state] }}</span>
      </li>
    </ul>
    <p class="foot">Проверка каждые 2 минуты, последняя — {{ when(checked) }}<template v-if="status.last"> · прошлый сбой {{ when(status.last.started_at) }} – {{ when(status.last.ended_at) }}</template>.</p>

    <div v-if="canManage" class="ss-key">
      <template v-if="status.has_key">
        <span>Ключ Steam Web API подключён — проверяем вход и матчмейкинг CS2 по данным Valve.</span>
        <button type="button" class="link" @click="removeKey">Удалить ключ</button>
      </template>
      <template v-else-if="!keyOpen">
        <span>Без ключа видно Steam и онлайн CS2. С ключом Steam Web API — ещё вход и матчмейкинг CS2 по данным Valve.</span>
        <button type="button" class="link" @click="keyOpen = true">Добавить ключ</button>
      </template>
      <form v-else class="key-form" @submit.prevent="saveKey">
        <label>Ключ Steam Web API <small>steamcommunity.com/dev/apikey — хранится зашифрованным, обратно не показывается</small>
          <input v-model.trim="form.key" type="password" autocomplete="off" spellcheck="false" maxlength="32" placeholder="32 символа" />
        </label>
        <small v-if="form.errors.key" class="err">{{ form.errors.key }}</small>
        <div class="row"><button type="submit" class="button small" :disabled="form.processing || form.key.length !== 32">Сохранить</button><button type="button" class="link" @click="keyOpen = false">Отмена</button></div>
      </form>
    </div>
  </section>
</template>

<style scoped>
.ss { display:flex; flex-direction:column; gap:14px; margin-bottom:16px }
.ss-head { display:flex; justify-content:space-between; gap:20px; align-items:flex-start; flex-wrap:wrap }
.ss-head h2 { margin:0 0 4px } .ss-head p { margin:0; color:var(--muted); font-size:14px; max-width:620px } .ss-head p.bad { color:var(--error); font-weight:500 } .ss-head p.warn { color:var(--warning) }
.ss-actions { display:flex; align-items:center; gap:16px; flex-wrap:wrap; font-size:13.5px }
.ss-actions a { color:var(--text); text-underline-offset:3px; text-decoration-color:var(--border-strong) }
.ss-list { list-style:none; margin:0; padding:0; border-top:1px solid var(--border) }
.ss-list li { display:grid; grid-template-columns:10px minmax(150px, 220px) 1fr auto; gap:14px; align-items:center; padding:11px 0; border-bottom:1px solid var(--border); font-size:14px }
.ss-list i { width:8px; height:8px; border-radius:50%; background:var(--muted) }
.ss-list li[data-state="ok"] i { background:var(--success) } .ss-list li[data-state="degraded"] i { background:var(--warning) } .ss-list li[data-state="down"] i { background:var(--error) }
.ss-list b { font-weight:500 } .ss-list .d { color:var(--muted); font-size:13px; font-variant-numeric:tabular-nums } .ss-list .s { font-size:13px; color:var(--muted) }
.ss-list li[data-state="degraded"] .s { color:var(--warning) } .ss-list li[data-state="down"] .s { color:var(--error); font-weight:600 }
.foot { margin:0; color:var(--muted); font-size:12.5px }
.ss-key { display:flex; justify-content:space-between; align-items:center; gap:16px; flex-wrap:wrap; padding-top:12px; border-top:1px solid var(--border); font-size:13.5px; color:var(--muted) }
.link { min-height:0; padding:0; border:0; background:none; color:var(--text); text-decoration:underline; text-underline-offset:3px; font-size:13.5px; font-weight:500 }
.key-form { display:flex; flex-direction:column; gap:8px; width:100%; max-width:460px } .key-form label { display:flex; flex-direction:column; gap:6px; color:var(--text); font-size:13.5px } .key-form small { color:var(--muted); font-weight:400 }
.key-form .row { display:flex; gap:14px; align-items:center } .err { color:var(--error) }
@media (max-width:700px) { .ss-list li { grid-template-columns:10px 1fr auto } .ss-list .d { grid-column:2 / -1; grid-row:2 } }
</style>
