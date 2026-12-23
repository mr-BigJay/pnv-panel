// Telegram Web K, GPL-3.0. Original source included in liveWaveform.ts
const BAR_WIDTH = 3;
const BAR_GAP = 3;
const BAR_RADIUS = 1.5;
const MIN_BAR_HEIGHT = 3;
export default class LiveWaveform {
    element;
    ctx;
    peaks = [];
    maxPeak = 0.05;
    capacity = 0;
    cssWidth = 0;
    cssHeight = 0;
    dpr = 1;
    progress;
    activeColorVar;
    inactiveColorVar;
    rafScheduled = false;
    resizeObserver;
    onSeek;
    seekable = false;
    constructor(opts = {}){
        this.element = document.createElement('canvas');
        this.element.classList.add('voice-recording-waveform');
        this.ctx = this.element.getContext('2d');
        this.activeColorVar = opts.activeColorVar || '--primary-color';
        this.inactiveColorVar = opts.inactiveColorVar || '--secondary-color';
        this.cssHeight = opts.height ?? 36;
        if (opts.width) this.cssWidth = opts.width;
        this.resizeObserver = new ResizeObserver(()=>{
            this.measureAndResize();
            this.draw();
        });
        this.resizeObserver.observe(this.element);
        this.element.addEventListener('click', this.onClick);
    }
    onClick = (e)=>{
        if (!this.seekable || !this.onSeek) return;
        const rect = this.element.getBoundingClientRect();
        if (rect.width <= 0) return;
        const x = e.clientX - rect.left;
        const progress = Math.max(0, Math.min(1, x / rect.width));
        this.onSeek(progress);
    };
    setSeekable(seekable) {
        this.seekable = seekable;
        this.element.style.cursor = seekable ? 'pointer' : '';
    }
    measureAndResize() {
        const rect = this.element.getBoundingClientRect();
        if (rect.width <= 0) return;
        this.cssWidth = rect.width;
        this.cssHeight = rect.height;
        this.dpr = window.devicePixelRatio || 1;
        this.element.width = Math.round(this.cssWidth * this.dpr);
        this.element.height = Math.round(this.cssHeight * this.dpr);
        this.capacity = Math.max(1, Math.floor((this.cssWidth + BAR_GAP) / (BAR_WIDTH + BAR_GAP)));
        if (this.peaks.length > this.capacity) {
            this.peaks.splice(0, this.peaks.length - this.capacity);
        }
    }
    pushPeak(value) {
        if (value > this.maxPeak) this.maxPeak = value;
        const denom = Math.max(this.maxPeak, 0.02);
        const normalized = Math.min(1, value / denom);
        this.peaks.push(normalized);
        if (this.peaks.length > this.capacity) {
            this.peaks.splice(0, this.peaks.length - this.capacity);
        }
        this.scheduleDraw();
    }
    setPeaks(peaks) {
        const fitted = [];
        if (this.capacity <= 0) this.measureAndResize();
        const cap = this.capacity || 1;
        if (peaks.length <= cap) {
            for(let i = 0; i < peaks.length; ++i)fitted.push(peaks[i]);
        } else {
            const ratio = peaks.length / cap;
            for(let i = 0; i < cap; ++i){
                const start = Math.floor(i * ratio);
                const end = Math.floor((i + 1) * ratio);
                let peak = 0;
                for(let j = start; j < end && j < peaks.length; ++j){
                    if (peaks[j] > peak) peak = peaks[j];
                }
                fitted.push(peak);
            }
        }
        let max = 0.001;
        for(let i = 0; i < fitted.length; ++i)if (fitted[i] > max) max = fitted[i];
        for(let i = 0; i < fitted.length; ++i)fitted[i] = Math.min(1, fitted[i] / max);
        this.peaks = fitted;
        this.scheduleDraw();
    }
    setProgress(progress) {
        this.progress = progress;
        this.scheduleDraw();
    }
    clear() {
        this.peaks = [];
        this.maxPeak = 0.05;
        this.progress = undefined;
        this.scheduleDraw();
    }
    scheduleDraw() {
        if (this.rafScheduled) return;
        this.rafScheduled = true;
        requestAnimationFrame(()=>{
            this.rafScheduled = false;
            this.draw();
        });
    }
    draw() {
        if (!this.cssWidth) this.measureAndResize();
        const w = this.cssWidth;
        const h = this.cssHeight;
        if (!w || !h) return;
        const ctx = this.ctx;
        ctx.setTransform(this.dpr, 0, 0, this.dpr, 0, 0);
        ctx.clearRect(0, 0, w, h);
        if (!this.peaks.length) return;
        const stride = BAR_WIDTH + BAR_GAP;
        const totalWidth = this.peaks.length * stride - BAR_GAP;
        const startX = Math.max(0, w - totalWidth);
        const midY = h / 2;
        const computed = getComputedStyle(this.element);
        const activeColor = computed.getPropertyValue(this.activeColorVar).trim() || computed.color;
        ctx.fillStyle = activeColor;
        const hasProgress = this.progress != null;
        const progressPx = hasProgress ? startX + Math.max(0, Math.min(1, this.progress)) * totalWidth : Infinity;
        for(let i = 0; i < this.peaks.length; ++i){
            const x = startX + i * stride;
            if (x + BAR_WIDTH < 0) continue;
            const peak = this.peaks[i];
            const barH = Math.max(MIN_BAR_HEIGHT, Math.min(h, peak * h));
            const y = midY - barH / 2;
            ctx.globalAlpha = !hasProgress || x + BAR_WIDTH / 2 <= progressPx ? 1 : 0.3;
            if (ctx.roundRect) {
                ctx.beginPath();
                ctx.roundRect(x, y, BAR_WIDTH, barH, BAR_RADIUS);
                ctx.fill();
            } else {
                ctx.fillRect(x, y, BAR_WIDTH, barH);
            }
        }
        ctx.globalAlpha = 1;
    }
    destroy() {
        this.resizeObserver?.disconnect();
        this.resizeObserver = undefined;
        this.element.removeEventListener('click', this.onClick);
        this.peaks = [];
    }
}
