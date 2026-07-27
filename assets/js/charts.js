/* =====================================================================
   نمودارهای سبک SVG — سلف‌هاست، بدون هیچ کتابخانه خارجی.
   طراحی‌شده برای تم تیره و راست‌به‌چپ.
   ===================================================================== */
'use strict';

const Charts = (() => {

const NS = 'http://www.w3.org/2000/svg';

/**
 * رنگ‌ها از خودِ CSS خوانده می‌شوند تا نمودارها با تم روز/شب هماهنگ بمانند.
 * مقدارها هنگام هر رسم تازه خوانده می‌شوند، نه یک‌بار در ابتدا.
 */
function cssVar(name, fallback) {
  try {
    const v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    return v || fallback;
  } catch (e) {
    return fallback;
  }
}

function isLight() {
  return document.documentElement.dataset.theme === 'light';
}

/** رنگ‌های وابسته به تم — با هر بار رسم دوباره محاسبه می‌شوند */
function themeColors() {
  const light = isLight();
  return {
    grid: light ? 'rgba(27,34,51,0.09)' : 'rgba(255,255,255,0.08)',
    axis: light ? 'rgba(27,34,51,0.28)' : 'rgba(255,255,255,0.28)',
    text: cssVar('--text-muted', light ? '#52607A' : '#A8B2C6'),
    strong: cssVar('--text', light ? '#1B2233' : '#F2EDE4')
  };
}

const COLORS = {
  amber: '#F5A623',
  gold:  '#D4AF37',
  teal:  '#2DD4BF',
  green: '#22C55E',
  red:   '#EF4444',
  blue:  '#6EA8FE',
  get grid() { return themeColors().grid; },
  get axis() { return themeColors().axis; },
  get text() { return themeColors().text; }
};

const PALETTE = [COLORS.amber, COLORS.teal, COLORS.gold, COLORS.green,
                 COLORS.blue, COLORS.red, '#C084FC', '#F472B6'];

function el(name, attrs = {}, text) {
  const n = document.createElementNS(NS, name);
  for (const k in attrs) { n.setAttribute(k, attrs[k]); }
  if (text !== undefined) { n.textContent = text; }
  return n;
}

function fa(v) {
  return String(v).replace(/[0-9]/g, d => '۰۱۲۳۴۵۶۷۸۹'[+d]);
}

/** عدد بزرگ را کوتاه می‌کند: ۱۲۵۰۰۰۰ → ۱٫۲م */
function shortNum(v) {
  const n = Math.abs(+v || 0);
  if (n >= 1e9) { return fa((v / 1e9).toFixed(1).replace(/\.0$/, '')) + 'میلیارد'; }
  if (n >= 1e6) { return fa((v / 1e6).toFixed(1).replace(/\.0$/, '')) + 'م'; }
  if (n >= 1e3) { return fa(Math.round(v / 1e3)) + 'هـ'; }
  return fa(Math.round(v));
}

function fullNum(v) {
  return fa(String(Math.round(+v || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '٬'));
}

/** سقف محور Y را به عدد گِرد نزدیک می‌کند */
function niceMax(max) {
  if (max <= 0) { return 10; }
  const exp  = Math.floor(Math.log10(max));
  const base = Math.pow(10, exp);
  const f    = max / base;
  const step = f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10;
  return step * base;
}

/** راهنمای رنگ‌ها زیر نمودار */
function legend(host, series) {
  if (series.length < 2) { return; }
  const box = document.createElement('div');
  box.className = 'chart-legend';
  series.forEach(s => {
    const item = document.createElement('span');
    const dot  = document.createElement('i');
    dot.style.background = s.color;
    item.appendChild(dot);
    item.appendChild(document.createTextNode(s.name));
    box.appendChild(item);
  });
  host.appendChild(box);
}

/** حباب راهنما هنگام اشاره روی نمودار */
function attachTip(host, svg) {
  let tip = null;

  const show = (text, x, y) => {
    if (!tip) {
      tip = document.createElement('div');
      tip.style.cssText =
        'position:absolute;pointer-events:none;z-index:5;padding:6px 10px;' +
        'background:' + cssVar('--toast-bg', 'rgba(14,23,41,.97)') + ';' +
        'color:' + cssVar('--text', '#F2EDE4') + ';' +
        'border:1px solid ' + cssVar('--border-strong', 'rgba(255,255,255,.17)') + ';' +
        'border-radius:9px;font-size:.74rem;white-space:nowrap;' +
        'box-shadow:' + cssVar('--shadow', '0 6px 20px rgba(0,0,0,.5)') + ';' +
        'transform:translate(-50%,-130%)';
      host.appendChild(tip);
    }
    tip.textContent = text;
    tip.style.right = 'auto';
    tip.style.left  = x + 'px';
    tip.style.top   = y + 'px';
    tip.style.display = 'block';
  };

  const hide = () => { if (tip) { tip.style.display = 'none'; } };

  svg.addEventListener('mouseleave', hide);
  svg.addEventListener('touchend', hide);
  return { show, hide };
}

/** موقعیت پیکسلی یک نقطه از SVG داخل کادر میزبان */
function hostPos(svg, host, vx, vy, W, H) {
  const r = svg.getBoundingClientRect();
  const hr = host.getBoundingClientRect();
  return {
    x: (r.left - hr.left) + (vx / W) * r.width,
    y: (r.top - hr.top) + (vy / H) * r.height
  };
}

// =====================================================================
// نمودار میله‌ای
// =====================================================================
/**
 * @param opts {labels:[], series:[{name,data:[],color}], money:bool, height:number}
 */
function bar(host, opts) {
  if (typeof host === 'string') { host = document.getElementById(host); }
  if (!host) { return; }
  host.innerHTML = '';
  host.style.position = 'relative';

  const labels = opts.labels || [];
  const series = (opts.series || []).map((s, i) => ({
    name: s.name || '',
    data: s.data || [],
    color: s.color || PALETTE[i % PALETTE.length]
  }));

  if (!labels.length || !series.length) {
    host.innerHTML = '<div class="empty small">داده‌ای برای نمایش نیست.</div>';
    return;
  }

  const W = 720;
  const H = opts.height || 260;
  const padR = 56, padL = 12, padT = 14, padB = 34;
  const plotW = W - padR - padL;
  const plotH = H - padT - padB;

  let max = 0;
  series.forEach(s => s.data.forEach(v => { max = Math.max(max, +v || 0); }));
  max = niceMax(max);

  const svg = el('svg', {
    viewBox: `0 0 ${W} ${H}`,
    preserveAspectRatio: 'none',
    role: 'img',
    style: 'height:' + H + 'px'
  });

  // --- خطوط راهنما و محور Y (سمت راست، چون RTL) ---
  for (let i = 0; i <= 4; i++) {
    const y = padT + (plotH / 4) * i;
    const v = max - (max / 4) * i;
    svg.appendChild(el('line', {
      x1: padL, y1: y, x2: W - padR, y2: y,
      stroke: COLORS.grid, 'stroke-width': 1
    }));
    svg.appendChild(el('text', {
      x: W - padR + 8, y: y + 4,
      fill: COLORS.text, 'font-size': 11, 'text-anchor': 'start'
    }, opts.money ? shortNum(v) : fa(Math.round(v))));
  }

  // --- میله‌ها ---
  const groupW  = plotW / labels.length;
  const barW    = Math.max(3, Math.min(30, (groupW * 0.62) / series.length));
  const tip     = attachTip(host, svg);

  labels.forEach((label, i) => {
    // RTL: اولین ستون سمت راست
    const cx = (W - padR) - (groupW * i) - groupW / 2;
    const totalW = barW * series.length + 2 * (series.length - 1);
    let x = cx - totalW / 2;

    series.forEach(s => {
      const v = +s.data[i] || 0;
      const h = max > 0 ? (v / max) * plotH : 0;
      const y = padT + plotH - h;

      const rect = el('rect', {
        x: x, y: y, width: barW, height: Math.max(v > 0 ? 2 : 0, h),
        rx: Math.min(4, barW / 2), fill: s.color, opacity: 0.92
      });

      rect.addEventListener('mouseenter', () => {
        const p = hostPos(svg, host, x + barW / 2, y, W, H);
        tip.show((s.name ? s.name + ' — ' : '') + label + ': ' +
                 (opts.money ? fullNum(v) + ' تومان' : fa(v)), p.x, p.y);
      });

      svg.appendChild(rect);
      x += barW + 2;
    });

    // --- برچسب محور X ---
    if (labels.length <= 16 || i % Math.ceil(labels.length / 12) === 0) {
      svg.appendChild(el('text', {
        x: cx, y: H - 12,
        fill: COLORS.text, 'font-size': 11, 'text-anchor': 'middle'
      }, label));
    }
  });

  svg.appendChild(el('line', {
    x1: padL, y1: padT + plotH, x2: W - padR, y2: padT + plotH,
    stroke: COLORS.axis, 'stroke-width': 1
  }));

  const wrap = document.createElement('div');
  wrap.className = 'chart-wrap';
  wrap.appendChild(svg);
  host.appendChild(wrap);
  legend(host, series);
}

// =====================================================================
// نمودار خطی
// =====================================================================
function line(host, opts) {
  if (typeof host === 'string') { host = document.getElementById(host); }
  if (!host) { return; }
  host.innerHTML = '';
  host.style.position = 'relative';

  const labels = opts.labels || [];
  const series = (opts.series || []).map((s, i) => ({
    name: s.name || '',
    data: s.data || [],
    color: s.color || PALETTE[i % PALETTE.length]
  }));

  if (labels.length < 2 || !series.length) {
    // با یک نقطه، میله‌ای خواناتر است
    return bar(host, opts);
  }

  const W = 720;
  const H = opts.height || 260;
  const padR = 56, padL = 12, padT = 14, padB = 34;
  const plotW = W - padR - padL;
  const plotH = H - padT - padB;

  let max = 0;
  series.forEach(s => s.data.forEach(v => { max = Math.max(max, +v || 0); }));
  max = niceMax(max);

  const svg = el('svg', {
    viewBox: `0 0 ${W} ${H}`, preserveAspectRatio: 'none',
    role: 'img', style: 'height:' + H + 'px'
  });

  for (let i = 0; i <= 4; i++) {
    const y = padT + (plotH / 4) * i;
    const v = max - (max / 4) * i;
    svg.appendChild(el('line', {
      x1: padL, y1: y, x2: W - padR, y2: y, stroke: COLORS.grid, 'stroke-width': 1
    }));
    svg.appendChild(el('text', {
      x: W - padR + 8, y: y + 4, fill: COLORS.text, 'font-size': 11, 'text-anchor': 'start'
    }, opts.money ? shortNum(v) : fa(Math.round(v))));
  }

  const step = plotW / (labels.length - 1);
  const xAt  = i => (W - padR) - step * i;           // RTL
  const yAt  = v => padT + plotH - (max > 0 ? (v / max) * plotH : 0);
  const tip  = attachTip(host, svg);

  series.forEach(s => {
    const pts = labels.map((_, i) => [xAt(i), yAt(+s.data[i] || 0)]);

    // ناحیه زیر خط
    const areaD = 'M' + pts.map(p => p[0] + ',' + p[1]).join(' L') +
                  ` L${xAt(labels.length - 1)},${padT + plotH} L${xAt(0)},${padT + plotH} Z`;
    const gid = 'g' + Math.random().toString(36).slice(2, 8);
    const defs = el('defs');
    const grad = el('linearGradient', { id: gid, x1: '0', y1: '0', x2: '0', y2: '1' });
    grad.appendChild(el('stop', { offset: '0%',   'stop-color': s.color, 'stop-opacity': '0.26' }));
    grad.appendChild(el('stop', { offset: '100%', 'stop-color': s.color, 'stop-opacity': '0' }));
    defs.appendChild(grad);
    svg.appendChild(defs);
    svg.appendChild(el('path', { d: areaD, fill: 'url(#' + gid + ')' }));

    // خط
    svg.appendChild(el('path', {
      d: 'M' + pts.map(p => p[0] + ',' + p[1]).join(' L'),
      fill: 'none', stroke: s.color, 'stroke-width': 2.2,
      'stroke-linejoin': 'round', 'stroke-linecap': 'round'
    }));

    // نقاط
    pts.forEach((p, i) => {
      const c = el('circle', { cx: p[0], cy: p[1], r: 3.4, fill: s.color });
      const hit = el('circle', { cx: p[0], cy: p[1], r: 14, fill: 'transparent' });
      hit.addEventListener('mouseenter', () => {
        const hp = hostPos(svg, host, p[0], p[1], W, H);
        tip.show((s.name ? s.name + ' — ' : '') + labels[i] + ': ' +
                 (opts.money ? fullNum(s.data[i]) + ' تومان' : fa(s.data[i] || 0)), hp.x, hp.y);
      });
      svg.appendChild(c);
      svg.appendChild(hit);
    });
  });

  labels.forEach((label, i) => {
    if (labels.length <= 16 || i % Math.ceil(labels.length / 12) === 0) {
      svg.appendChild(el('text', {
        x: xAt(i), y: H - 12, fill: COLORS.text, 'font-size': 11, 'text-anchor': 'middle'
      }, label));
    }
  });

  const wrap = document.createElement('div');
  wrap.className = 'chart-wrap';
  wrap.appendChild(svg);
  host.appendChild(wrap);
  legend(host, series);
}

// =====================================================================
// نمودار دونات
// =====================================================================
function donut(host, opts) {
  if (typeof host === 'string') { host = document.getElementById(host); }
  if (!host) { return; }
  host.innerHTML = '';
  host.style.position = 'relative';

  const items = (opts.items || []).filter(i => (+i.value || 0) > 0)
    .map((i, k) => ({ label: i.label, value: +i.value, color: i.color || PALETTE[k % PALETTE.length] }));

  const total = items.reduce((s, i) => s + i.value, 0);
  if (!total) {
    host.innerHTML = '<div class="empty small">داده‌ای برای نمایش نیست.</div>';
    return;
  }

  const S = 220, R = 88, r = 56, cx = S / 2, cy = S / 2;
  const svg = el('svg', { viewBox: `0 0 ${S} ${S}`, role: 'img', style: 'max-width:220px;margin:0 auto' });
  const tip = attachTip(host, svg);

  let angle = -Math.PI / 2;

  items.forEach(it => {
    const frac  = it.value / total;
    const sweep = frac * Math.PI * 2;
    const a0 = angle, a1 = angle + sweep;
    angle = a1;

    const large = sweep > Math.PI ? 1 : 0;
    const p = (rad, a) => [cx + rad * Math.cos(a), cy + rad * Math.sin(a)];
    const [x0, y0] = p(R, a0), [x1, y1] = p(R, a1);
    const [x2, y2] = p(r, a1), [x3, y3] = p(r, a0);

    // دایره کامل با path رسم نمی‌شود؛ حلقه جدا می‌کشیم
    const path = frac >= 0.9999
      ? el('circle', { cx, cy, r: (R + r) / 2, fill: 'none',
                       stroke: it.color, 'stroke-width': R - r })
      : el('path', {
          d: `M${x0},${y0} A${R},${R} 0 ${large} 1 ${x1},${y1} ` +
             `L${x2},${y2} A${r},${r} 0 ${large} 0 ${x3},${y3} Z`,
          fill: it.color, opacity: 0.94
        });

    path.addEventListener('mouseenter', () => {
      const mid = (a0 + a1) / 2;
      const [mx, my] = p((R + r) / 2, mid);
      const hp = hostPos(svg, host, mx, my, S, S);
      tip.show(it.label + ': ' + (opts.money ? fullNum(it.value) + ' تومان' : fa(it.value)) +
               ' (' + fa((frac * 100).toFixed(1)) + '٪)', hp.x, hp.y);
    });

    svg.appendChild(path);
  });

  svg.appendChild(el('text', {
    x: cx, y: cy - 4, fill: themeColors().strong, 'font-size': 17,
    'font-weight': '800', 'text-anchor': 'middle'
  }, opts.money ? shortNum(total) : fa(total)));
  svg.appendChild(el('text', {
    x: cx, y: cy + 15, fill: COLORS.text, 'font-size': 10, 'text-anchor': 'middle'
  }, opts.centerLabel || 'مجموع'));

  const wrap = document.createElement('div');
  wrap.className = 'chart-wrap';
  wrap.appendChild(svg);
  host.appendChild(wrap);

  // راهنما با درصد
  const box = document.createElement('div');
  box.className = 'chart-legend';
  items.forEach(it => {
    const s = document.createElement('span');
    const d = document.createElement('i');
    d.style.background = it.color;
    s.appendChild(d);
    s.appendChild(document.createTextNode(
      it.label + ' — ' + fa((it.value / total * 100).toFixed(1)) + '٪'
    ));
    box.appendChild(s);
  });
  host.appendChild(box);
}

/* --- رسم دوباره هنگام تعویض تم --- */
const drawn = new Map();

function remember(host, kind, opts) {
  const el = typeof host === 'string' ? document.getElementById(host) : host;
  if (el) { drawn.set(el, { kind, opts }); }
}

document.addEventListener('themechange', () => {
  drawn.forEach((rec, el) => {
    if (!el.isConnected) { drawn.delete(el); return; }
    // بدون این، نمودارها با رنگ تم قبلی روی صفحه می‌ماندند
    if (rec.kind === 'bar')        { bar(el, rec.opts); }
    else if (rec.kind === 'line')  { line(el, rec.opts); }
    else if (rec.kind === 'donut') { donut(el, rec.opts); }
  });
});

/* پوشش عمومی — رسم را ثبت می‌کند و بعد نسخه اصلی را صدا می‌زند */
function wrap(kind, fn) {
  return function (host, opts) {
    remember(host, kind, opts);
    return fn(host, opts);
  };
}

return {
  bar:   wrap('bar', bar),
  line:  wrap('line', line),
  donut: wrap('donut', donut),
  COLORS, PALETTE, fa, shortNum, fullNum
};
})();
