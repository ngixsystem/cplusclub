<script setup lang="ts">
/** Top-bar music: a button with a live equalizer and a mini player panel (play, seek, ±10 s, volume). */
import { nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { Music, Pause, Play, RotateCcw, RotateCw, Volume1, Volume2, VolumeX } from 'lucide-vue-next';
import { dock, fmt, music, seek, setVolume, skip, start, toggle } from '../music';

const open = ref(false);
const root = ref<HTMLElement | null>(null);
const frame = ref<HTMLElement | null>(null);
const dragging = ref<number | null>(null);
let lastVol = 70;

function openPanel() {
  open.value = !open.value;
  if (open.value && !music.started) start(true);
}
watch(open, async v => {
  await nextTick(); dock(v ? frame.value : null);
  if (v) setTimeout(() => open.value && dock(frame.value), 260);       // again once the opening animation settles
});
watch(() => music.ready, async () => { await nextTick(); if (open.value) dock(frame.value); });
const outside = (e: MouseEvent) => { if (open.value && root.value && !root.value.contains(e.target as Node)) open.value = false; };
const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') open.value = false; };
onMounted(() => { document.addEventListener('click', outside); document.addEventListener('keydown', esc); });
onUnmounted(() => { document.removeEventListener('click', outside); document.removeEventListener('keydown', esc); dock(null); });

const pos = () => dragging.value ?? music.current;
const pct = () => music.duration ? (pos() / music.duration) * 100 : 0;
const onSeekInput = (e: Event) => { dragging.value = Number((e.target as HTMLInputElement).value); };
const onSeekDone = (e: Event) => { seek(Number((e.target as HTMLInputElement).value)); dragging.value = null; };
const mute = () => { if (music.volume > 0) { lastVol = music.volume; setVolume(0); } else setVolume(lastVol || 70); };
</script>

<template>
  <div ref="root" class="music">
    <button type="button" class="icon-button ghost music-btn" :class="{ on: music.playing }" :aria-expanded="open"
      :aria-label="music.playing ? 'Музыка играет — открыть плеер' : 'Музыка'" :title="music.title || 'Музыка'" @click.stop="openPanel">
      <span v-if="music.playing" class="eq" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
      <Music v-else aria-hidden="true" />
    </button>
    <Transition name="pop">
      <div v-show="open" class="music-panel" role="dialog" aria-label="Музыкальный плеер">
        <div ref="frame" class="frame" :class="{ loading: !music.ready && !music.error }">
          <span v-if="!music.ready && !music.error" class="spin" aria-hidden="true"></span>
        </div>
        <div class="meta">
          <b :title="music.title">{{ music.title || (music.error ? 'Музыка' : 'Загружаю…') }}</b>
          <small>{{ music.author || 'YouTube' }}</small>
        </div>
        <p v-if="music.error" class="err" role="alert">{{ music.error }} <button type="button" class="retry" @click="start(true)">Повторить</button></p>
        <template v-else>
          <div class="seek">
            <input type="range" min="0" :max="Math.max(1, music.duration)" step="1" :value="pos()" :disabled="!music.ready"
              :style="{ '--p': pct() + '%' }" aria-label="Перемотка" :aria-valuetext="fmt(pos()) + ' из ' + fmt(music.duration)"
              @input="onSeekInput" @change="onSeekDone" />
            <div class="times"><span>{{ fmt(pos()) }}</span><span>−{{ fmt(music.duration - pos()) }}</span></div>
          </div>
          <div class="controls">
            <button type="button" class="ctl" :disabled="!music.ready" aria-label="Назад на 10 секунд" @click="skip(-10)"><RotateCcw aria-hidden="true" /><em>10</em></button>
            <button type="button" class="play" :disabled="!music.ready" :aria-label="music.playing ? 'Пауза' : 'Играть'" @click="toggle">
              <Pause v-if="music.playing" aria-hidden="true" /><Play v-else aria-hidden="true" />
            </button>
            <button type="button" class="ctl" :disabled="!music.ready" aria-label="Вперёд на 10 секунд" @click="skip(10)"><RotateCw aria-hidden="true" /><em>10</em></button>
          </div>
          <div class="vol">
            <button type="button" class="ctl sm" :aria-label="music.volume ? 'Выключить звук' : 'Включить звук'" @click="mute">
              <VolumeX v-if="!music.volume" aria-hidden="true" /><Volume1 v-else-if="music.volume < 50" aria-hidden="true" /><Volume2 v-else aria-hidden="true" />
            </button>
            <input type="range" min="0" max="100" :value="music.volume" :style="{ '--p': music.volume + '%' }" aria-label="Громкость" @input="setVolume(Number(($event.target as HTMLInputElement).value))" />
          </div>
        </template>
      </div>
    </Transition>
  </div>
</template>

<style scoped>
.music { position:relative }
.music-btn { position:relative }
.music-btn.on { color:#9bc400 }
.eq { display:flex; align-items:flex-end; gap:2px; height:16px; width:18px; justify-content:center }
.eq i { width:3px; border-radius:2px; background:currentColor; animation:eq 1s ease-in-out infinite }
.eq i:nth-child(1) { animation-delay:-.2s } .eq i:nth-child(2) { animation-delay:-.6s } .eq i:nth-child(3) { animation-delay:-.4s } .eq i:nth-child(4) { animation-delay:-.8s }
@keyframes eq { 0%, 100% { height:4px } 50% { height:15px } }
@media (prefers-reduced-motion: reduce) { .eq i { animation:none; height:10px } }
.music-panel { transform-origin:top right; position:absolute; right:0; top:calc(100% + 10px); width:300px; padding:12px; background:var(--surface); border:1px solid var(--border);
  border-radius:16px; box-shadow:var(--shadow-pop); z-index:50; display:flex; flex-direction:column; gap:10px }
.frame { width:100%; aspect-ratio:16 / 10; border-radius:11px; background:#000; overflow:hidden; display:grid; place-items:center }
.spin { width:24px; height:24px; border-radius:50%; border:2.5px solid rgba(255,255,255,.2); border-top-color:#c6f432; animation:spin .8s linear infinite }
@keyframes spin { to { transform:rotate(360deg) } }
.meta { display:flex; flex-direction:column; min-width:0 } .meta b { font-size:14px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis } .meta small { color:var(--muted); font-size:12.5px }
.err { margin:0; color:var(--error); font-size:13px } .retry { min-height:0; padding:0; border:0; background:none; color:var(--text); text-decoration:underline; font-size:13px; font-weight:600 }
.seek input, .vol input { -webkit-appearance:none; appearance:none; width:100%; height:5px; min-height:0; padding:0; border:0; border-radius:5px; cursor:pointer; box-shadow:none;
  background:linear-gradient(to right, #c6f432 var(--p), var(--border) var(--p)) }
.seek input::-webkit-slider-thumb, .vol input::-webkit-slider-thumb { -webkit-appearance:none; width:14px; height:14px; border-radius:50%; background:#fff; border:0; box-shadow:0 1px 4px rgba(0,0,0,.4) }
.seek input::-moz-range-thumb, .vol input::-moz-range-thumb { width:14px; height:14px; border-radius:50%; background:#fff; border:0 }
.seek input:disabled { opacity:.5; cursor:default }
.times { display:flex; justify-content:space-between; margin-top:5px; font-size:11.5px; color:var(--muted); font-variant-numeric:tabular-nums }
.controls { display:flex; align-items:center; justify-content:center; gap:18px }
.ctl { min-height:0; width:38px; height:38px; padding:0; border-radius:50%; border:0; background:transparent; color:var(--text); display:grid; place-items:center; position:relative }
.ctl:hover { background:var(--hover) } .ctl svg { width:20px; height:20px } .ctl em { position:absolute; font-style:normal; font-size:8px; font-weight:800; top:50%; left:50%; transform:translate(-50%,-38%) }
.ctl:disabled, .play:disabled { opacity:.45 }
.ctl.sm { width:30px; height:30px } .ctl.sm svg { width:17px; height:17px }
.play { min-height:0; width:52px; height:52px; padding:0; border-radius:50%; border:0; background:#c6f432; color:#111; display:grid; place-items:center; box-shadow:0 6px 18px -6px rgba(198,244,50,.6); transition:transform .15s }
.play:hover { transform:scale(1.05) } .play svg { width:22px; height:22px; fill:currentColor }
.vol { display:flex; align-items:center; gap:8px }
</style>
