// SPDX-License-Identifier: GPL-3.0-only
// Web K presentation for PNV. No chat data is persisted by this module.
const root = document.querySelector('.webk');
const thread = root?.querySelector('#userChat,#supportMessages');

// Live v2 already has server-backed search and jump controls.
if (thread && root.classList.contains('pnv-chat')) {
  installNavigation();
  thread.addEventListener('play', event => {
    const audio = event.target;
    if (audio.matches('.pnv-voice-audio') && !audio.dataset.wave) {
      audio.dataset.wave = 'loading';
      addWave(audio).catch(() => { audio.dataset.wave = 'fallback'; });
    }
  }, true);
}

function installNavigation() {
  const button = (name, label, action) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'wk-btn wk-' + name;
    b.title = label;
    b.setAttribute('aria-label', label);
    b.onclick = action;
    return b;
  };
  const bar = document.createElement('div');
  bar.className = 'wk-find';
  bar.hidden = true;
  const input = document.createElement('input');
  input.type = 'search';
  input.placeholder = 'جستجو در پیام‌های بارگذاری‌شده';
  input.setAttribute('aria-label',input.placeholder);
  const count = document.createElement('output');
  let hit;
  const normal = s => s.replace(/ي/g,'ی').replace(/ك/g,'ک').toLowerCase();
  function find(step = 0) {
    hit?.classList.remove('wk-hit');
    const q = normal(input.value.trim());
    const matches = q ? [...thread.querySelectorAll('.msgBubble')].filter(
      b => normal(b.querySelector('.msgText')?.textContent || '').includes(q)
    ) : [];
    const n = matches.length;
    const prev = matches.indexOf(hit);
    const i = prev < 0 ? n - 1 : (prev + step + n) % n;
    count.textContent = q ? (i + 1) + ' / ' + n : '';
    hit = matches[i];
    hit?.classList.add('wk-hit');
    hit?.scrollIntoView({block:'center'});
  }
  function toggle() {
    bar.hidden = !bar.hidden;
    if (bar.hidden) {
      input.value = '';
      find();
      search.focus();
    } else input.focus();
  }
  const search = button('search','جستجو در گفتگو',toggle);
  root.querySelector('.msgHeader').append(search);
  input.oninput = () => find();
  bar.onkeydown = e => {
    if (e.key === 'Escape') toggle();
    if (e.key === 'Enter' && !e.isComposing) find(e.shiftKey ? 1 : -1);
  };
  bar.append(input,count,button('up','قدیمی‌تر',()=>find(-1)),
    button('down','جدیدتر',()=>find(1)),button('close','بستن',toggle));
  thread.before(bar);
  const jump = button('jump','آخرین پیام',()=>{thread.scrollTop=thread.scrollHeight});
  root.querySelector('.msgComposer,.supportSendbox').prepend(jump);
  function refresh() {
    jump.hidden = thread.scrollHeight-thread.scrollTop-thread.clientHeight < 90;
  }
  thread.addEventListener('scroll',refresh,{passive:true});
  thread.addEventListener('load',refresh,true);
  new MutationObserver(refresh).observe(thread,{childList:true});
  refresh();
}

async function addWave(audio) {
  const src = new URL(audio.currentSrc || audio.src);
  if (src.origin !== location.origin || !window.OfflineAudioContext) return;
  const [{default:Wave},{default:peak}] = await Promise.all([
    import('./liveWaveform.js'),import('./samplesPeak.js')
  ]);
  const response = await fetch(src,{mode:'same-origin'});
  if (!response.ok || +response.headers.get('content-length') > 8388608) return;
  const bytes = await response.arrayBuffer();
  if (bytes.byteLength > 8388608 || !audio.isConnected) return;
  const decoded = await new OfflineAudioContext(1,1,16000).decodeAudioData(bytes);
  if (!audio.isConnected || !decoded.duration) return;
  const duration = decoded.duration;
  const data = decoded.getChannelData(0);
  const peaks = [];
  const stride = Math.max(1, Math.ceil(data.length / 160));
  for (let i=0; i<data.length; i+=stride) peaks.push(peak(data.subarray(i,i+stride)));
  const track = audio.closest('.pnv-voice-player').querySelector('.pnv-voice-track');
  const wave = new Wave();
  track.removeAttribute('aria-hidden');
  track.replaceChildren(wave.element);
  const canvas = wave.element;
  canvas.tabIndex = 0;
  canvas.setAttribute('role','slider');
  canvas.setAttribute('aria-label','موقعیت پخش');
  wave.setPeaks(peaks);
  wave.setSeekable(true);
  wave.onSeek = p => { audio.currentTime = Math.min(1,Math.max(0,p))*duration; };
  canvas.onkeydown = e => {
    if (!['ArrowLeft','ArrowRight'].includes(e.key)) return;
    e.preventDefault();
    wave.onSeek((audio.currentTime+(e.key==='ArrowRight'?5:-5))/duration);
  };
  function update() {
    const progress = Math.min(audio.currentTime/duration,1);
    wave.setProgress(progress);
    canvas.setAttribute('aria-valuenow',String(Math.round(progress*100)));
  }
  update();
  audio.dataset.wave = 'ready';
  audio.addEventListener('timeupdate',update);
  const cleanup = new MutationObserver(()=>{
    if (canvas.isConnected) return;
    cleanup.disconnect();
    audio.removeEventListener('timeupdate',update);
    wave.destroy();
  });
  cleanup.observe(thread,{childList:true,subtree:true});
}
