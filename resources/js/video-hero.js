/**
 * Video hero with mosaic crossfade.
 *
 * Layering during a transition:
 *   z3 canvas      live frames of the OUTGOING video, drawn as tiles that fade out
 *   z2 video next  already playing, revealed through the gaps
 *   z1 video old   still playing (the canvas reads from it), hidden behind "next"
 * Outside transitions the canvas is hidden and the active video renders natively.
 */

const CONFIG = {
  cols: 24,
  rows: 14,
  stagger: 2000,   // ms spread of tile start times
  tileFade: 450,   // ms each tile takes to fade
  jitter: 0.2,     // 0 = strict sweep, 1 = random dissolve
  pattern: 'diagBL',
  preroll: 400,    // ms the next clip plays before the mosaic starts
};

const PATTERNS = {
  diagBL: (c, r, C, R) => (c / (C - 1) + (1 - r / (R - 1))) / 2,
  diagTL: (c, r, C, R) => (c / (C - 1) + r / (R - 1)) / 2,
  leftRight: (c, r, C) => c / (C - 1),
  radialOut: (c, r, C, R) => Math.hypot(c / (C - 1) - 0.5, r / (R - 1) - 0.5) / Math.SQRT1_2,
  random: () => Math.random(),
};

const firstFrame = (v) =>
  new Promise((resolve) =>
    'requestVideoFrameCallback' in v
      ? v.requestVideoFrameCallback(() => resolve())
      : requestAnimationFrame(() => resolve()),
  );

export class VideoHero {
  constructor(root, options = {}) {
    this.root = root;
    this.cfg = { ...CONFIG, ...options };
    this.clips = safeJson(root.dataset.clips, []);
    this.endpoint = root.dataset.nextClipUrl || null;
    this.index = 0;

    [this.front, this.back] = root.querySelectorAll('[data-hero-video]');
    this.canvas = root.querySelector('[data-hero-mosaic]');
    this.ctx = this.canvas.getContext('2d');

    this.transitioning = false;
    this.inView = true;
    this.destroyed = false;

    this.onTick = this.onTick.bind(this);
    this.onVisibility = this.onVisibility.bind(this);
  }

  get total() {
    return this.cfg.stagger + this.cfg.tileFade;
  }

  async init() {
    // The visitor's "reduce motion" setting is deliberately not honoured here, by the owner's decision (the same as the brand
    // marquee, the section reveal and the industries row): the hero always plays. Save-Data (a data saving mode) still gets the poster only.
    const saveData = navigator.connection?.saveData === true;

    if (saveData) {
      this.root.classList.add('is-static');
      if (this.root.dataset.poster) {
        this.root.style.setProperty('--video-hero-poster', `url(${JSON.stringify(this.root.dataset.poster)})`);
      }
      return;
    }

    this.resizeObserver = new ResizeObserver(() => this.sizeCanvas());
    this.resizeObserver.observe(this.root);

    // Pause decoding when the hero is off-screen
    this.intersectionObserver = new IntersectionObserver(([entry]) => {
      this.inView = entry.isIntersecting;
      this.inView ? this.resume() : this.front.pause();
    });
    this.intersectionObserver.observe(this.root);

    document.addEventListener('visibilitychange', this.onVisibility);

    const first = await this.nextClip();
    if (!first || this.destroyed) return;
    this.front.src = first;

    const second = await this.nextClip();
    const canTransition = second && second !== first;

    if (canTransition) {
      this.back.src = second;
      this.front.addEventListener('timeupdate', this.onTick);
      this.back.addEventListener('timeupdate', this.onTick);
    }

    this.resume();
  }

  destroy() {
    this.destroyed = true;
    this.resizeObserver?.disconnect();
    this.intersectionObserver?.disconnect();
    document.removeEventListener('visibilitychange', this.onVisibility);
    for (const v of [this.front, this.back]) {
      v.removeEventListener('timeupdate', this.onTick);
      v.pause();
      v.removeAttribute('src');
      v.load();
    }
  }

  async nextClip() {
    if (this.endpoint) {
      try {
        const res = await fetch(this.endpoint, { headers: { Accept: 'application/json' } });
        if (res.ok) {
          const { url } = await res.json();
          if (typeof url === 'string' && url) return url;
        }
      } catch {
        /* fall through to the static list */
      }
    }
    if (!this.clips.length) return null;
    return this.clips[this.index++ % this.clips.length];
  }

  resume() {
    if (this.destroyed || !this.inView || document.hidden) return;
    this.front.play().catch(() => {
      /* Autoplay refused (e.g. iOS Low Power Mode): poster stays visible */
    });
  }

  onVisibility() {
    document.hidden ? this.front.pause() : this.resume();
  }

  sizeCanvas() {
    // CSS-pixel resolution is enough: the source is ~1080p and DPR 2 only burns fill rate
    this.canvas.width = this.root.clientWidth;
    this.canvas.height = this.root.clientHeight;
  }

  coverCrop(v, cw, ch) {
    const scale = Math.max(cw / v.videoWidth, ch / v.videoHeight);
    return {
      scale,
      sx: (v.videoWidth - cw / scale) / 2,
      sy: (v.videoHeight - ch / scale) / 2,
    };
  }

  buildTiles() {
    const { cols: C, rows: R, jitter: j, stagger, pattern } = this.cfg;
    const f = PATTERNS[pattern] ?? PATTERNS.diagBL;
    const tiles = [];
    for (let r = 0; r < R; r++) {
      for (let c = 0; c < C; c++) {
        const d = Math.min(1, Math.max(0, f(c, r, C, R) * (1 - j) + Math.random() * j));
        tiles.push({ c, r, delay: d * stagger });
      }
    }
    return tiles;
  }

  drawMosaic(tiles, t) {
    const { cols: C, rows: R, tileFade } = this.cfg;
    const cw = this.canvas.width;
    const ch = this.canvas.height;
    const { scale, sx, sy } = this.coverCrop(this.front, cw, ch);
    const ctx = this.ctx;

    ctx.clearRect(0, 0, cw, ch);
    let alive = false;

    for (const { c, r, delay } of tiles) {
      const p = Math.min(Math.max((t - delay) / tileFade, 0), 1);
      if (p >= 1) continue;
      alive = true;

      // Integer tile edges prevent hairline seams
      const dx = Math.round((c * cw) / C);
      const dw = Math.round(((c + 1) * cw) / C) - dx;
      const dy = Math.round((r * ch) / R);
      const dh = Math.round(((r + 1) * ch) / R) - dy;

      ctx.globalAlpha = 1 - p * p * (3 - 2 * p); // smoothstep
      ctx.drawImage(this.front, sx + dx / scale, sy + dy / scale, dw / scale, dh / scale, dx, dy, dw, dh);
    }

    ctx.globalAlpha = 1;
    return alive;
  }

  async transition() {
    if (this.transitioning || this.destroyed) return;
    this.transitioning = true;

    try {
      this.back.currentTime = 0;
      await this.back.play();
      await firstFrame(this.back); // a decoded frame, not just "play() resolved"
    } catch {
      this.transitioning = false;
      return;
    }

    const tiles = this.buildTiles();
    this.drawMosaic(tiles, 0); // paint BEFORE swapping layers, so nothing flashes
    this.canvas.hidden = false;
    this.back.classList.add('is-front');
    this.front.classList.remove('is-front');

    const start = performance.now();
    const step = (now) => {
      // In a hidden tab rAF stops, so snap to the end instead of freezing mid-mosaic
      if (!this.destroyed && !document.hidden && this.drawMosaic(tiles, now - start)) {
        requestAnimationFrame(step);
      } else {
        this.finish();
      }
    };
    requestAnimationFrame(step);
  }

  async finish() {
    this.canvas.hidden = true;
    this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
    this.front.pause();
    [this.front, this.back] = [this.back, this.front];
    this.transitioning = false;

    // Preload the following clip straight away
    const next = await this.nextClip();
    if (next && !this.destroyed) {
      this.back.src = next;
      this.back.load();
    }
  }

  onTick(e) {
    const v = e.target;
    if (v !== this.front || this.transitioning || !v.duration) return;
    const remainingMs = (v.duration - v.currentTime) * 1000;
    // +250 covers timeupdate granularity (~250 ms)
    if (remainingMs <= this.total + this.cfg.preroll + 250) this.transition();
  }
}

function safeJson(str, fallback) {
  try {
    return JSON.parse(str ?? '');
  } catch {
    return fallback;
  }
}

let instances = [];

export function initVideoHeroes(scope = document) {
  destroyVideoHeroes();
  instances = [...scope.querySelectorAll('[data-video-hero]')].map((el) => {
    const hero = new VideoHero(el);
    hero.init();
    return hero;
  });
  return instances;
}

export function destroyVideoHeroes() {
  instances.forEach((h) => h.destroy());
  instances = [];
}
