/**
 * Club music: one YouTube player for the whole session. The player lives outside the Vue tree, so it
 * keeps playing while pages change (each page mounts its own Shell). The top-bar button only
 * controls it and docks the video into its panel while the panel is open.
 */
import { reactive } from 'vue';

export const VIDEO_ID = '_Yw7pC1tChg';

type YTPlayer = {
  playVideo(): void; pauseVideo(): void; seekTo(s: number, allowSeekAhead: boolean): void; setVolume(v: number): void;
  getCurrentTime(): number; getDuration(): number; getPlayerState(): number; getVideoData(): { title?: string; author?: string };
};
declare global { interface Window { YT?: any; onYouTubeIframeAPIReady?: () => void } }

export const music = reactive({ started: false, ready: false, playing: false, buffering: false, current: 0, duration: 0,
  volume: Number(safeGet('music.volume') ?? 70), title: '', author: '', error: '' });

let player: YTPlayer | null = null;
let host: HTMLDivElement | null = null;
let dockEl: HTMLElement | null = null;
let timer: number | undefined;
let pendingPlay = false;

function safeGet(k: string) { try { return localStorage.getItem(k); } catch { return null; } }
function safeSet(k: string, v: string) { try { localStorage.setItem(k, v); } catch { /* storage may be blocked */ } }

function loadApi(): Promise<void> {
  if (window.YT?.Player) return Promise.resolve();
  return new Promise((resolve, reject) => {
    const prev = window.onYouTubeIframeAPIReady;
    window.onYouTubeIframeAPIReady = () => { prev?.(); resolve(); };
    const s = document.createElement('script');
    s.src = 'https://www.youtube.com/iframe_api';
    s.onerror = () => reject(new Error('api'));
    document.head.appendChild(s);
  });
}

function tick() {
  if (!player) return;
  music.current = player.getCurrentTime() || 0;
  music.duration = player.getDuration() || music.duration;
}

/** Creates the player on first use. */
export async function start(autoplay = true) {
  pendingPlay = pendingPlay || autoplay;
  if (music.started) { if (autoplay && music.ready) play(); return; }
  music.started = true; music.error = '';
  host = document.createElement('div');
  host.className = 'music-host';
  host.setAttribute('aria-hidden', 'true');
  const inner = document.createElement('div');
  host.appendChild(inner);
  document.body.appendChild(host);
  place();
  try { await loadApi(); }
  catch { music.error = 'Не удалось загрузить YouTube. Проверьте интернет.'; music.started = false; host.remove(); host = null; return; }
  player = new window.YT.Player(inner, {
    videoId: VIDEO_ID, width: '100%', height: '100%',
    playerVars: { controls: 0, disablekb: 1, playsinline: 1, rel: 0, modestbranding: 1, loop: 1, playlist: VIDEO_ID, iv_load_policy: 3 },
    events: {
      onReady: () => {
        music.ready = true;
        player!.setVolume(music.volume);
        const d = player!.getVideoData();
        music.title = d.title ?? ''; music.author = d.author ?? '';
        tick();
        if (pendingPlay) play();
      },
      onStateChange: (e: { data: number }) => {
        // 1 playing, 2 paused, 3 buffering, 0 ended
        music.playing = e.data === 1 || e.data === 3;
        music.buffering = e.data === 3;
        const d = player!.getVideoData();
        if (d.title) { music.title = d.title; music.author = d.author ?? ''; }
        tick();
        window.clearInterval(timer);
        if (music.playing) timer = window.setInterval(tick, 500);
      },
      onError: (e: { data: number }) => {
        music.playing = false;
        music.error = e.data === 101 || e.data === 150 ? 'Владелец видео запретил воспроизведение на других сайтах.' : 'YouTube не смог воспроизвести видео.';
      },
    },
  });
}

export function play() { pendingPlay = true; if (player && music.ready) player.playVideo(); else start(true); }
export function pause() { pendingPlay = false; player?.pauseVideo(); }
export function toggle() { music.playing ? pause() : play(); }
export function seek(s: number) {
  if (!player || !music.ready) return;
  const t = Math.max(0, Math.min(music.duration || s, s));
  player.seekTo(t, true); music.current = t;
}
export function skip(d: number) { seek(music.current + d); }
export function setVolume(v: number) {
  music.volume = Math.round(Math.max(0, Math.min(100, v)));
  player?.setVolume(music.volume);
  safeSet('music.volume', String(music.volume));
}

/** Shows the video inside the panel's frame, or keeps it out of the way while the panel is closed. */
export function dock(el: HTMLElement | null) { dockEl = el; place(); }
function place() {
  if (!host) return;
  const r = dockEl?.getBoundingClientRect();
  if (r && r.width) Object.assign(host.style, { left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px', opacity: '1', pointerEvents: 'none' });
  else Object.assign(host.style, { left: '-9999px', top: '0px', width: '320px', height: '200px', opacity: '0', pointerEvents: 'none' });
}
if (typeof window !== 'undefined') {
  window.addEventListener('resize', place);
  window.addEventListener('scroll', place, true);
}

export const fmt = (s: number) => {
  s = Math.max(0, Math.floor(s || 0));
  const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = String(s % 60).padStart(2, '0');
  return h ? `${h}:${String(m).padStart(2, '0')}:${x}` : `${m}:${x}`;
};
