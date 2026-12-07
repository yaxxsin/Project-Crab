/* CrabHub — helper grafik SVG untuk mobile & desktop (warna via kelas CSS yang memakai token). */
window.CH = window.CH || {};
CH.charts = (function () {
  const SVG_NS = 'http://www.w3.org/2000/svg';
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = (v) => String(Math.round(v * 10) / 10).replace('.', ',');
  const PAD = { l: 46, r: 16, t: 22, b: 26 };

  /** Ubah nilai harian (indeks = hari) menjadi titik [hari, nilai]. */
  const daily = (values, startDay = 0) => values.map((v, i) => [startDay + i, v]);

  /**
   * Grafik garis. series: [{name, points:[[x,y]], muted}] — seri tanpa muted adalah seri utama.
   * opts: {width,height,min,max,step,xMax,xTicks,band:[lo,hi],unit,label}. Mengembalikan string HTML.
   */
  function line(series, opts) {
    const W = opts.width || 520, H = opts.height || 210, unit = opts.unit || '';
    const allPoints = series.flatMap((s) => s.points);
    const xMin = opts.xMin != null ? opts.xMin : 0;
    const xMax = opts.xMax != null ? opts.xMax : Math.max(...allPoints.map((p) => p[0]), xMin + 1);
    const x = (v) => PAD.l + ((v - xMin) / (xMax - xMin)) * (W - PAD.l - PAD.r);
    const y = (v) => PAD.t + (1 - (v - opts.min) / (opts.max - opts.min)) * (H - PAD.t - PAD.b);
    const xy = (p) => x(p[0]).toFixed(1) + ' ' + y(p[1]).toFixed(1);

    let grid = '';
    for (let v = opts.min; v <= opts.max + 1e-9; v += opts.step) {
      const yy = y(v).toFixed(1);
      grid += `<line class="chart-grid" x1="${PAD.l}" x2="${W - PAD.r}" y1="${yy}" y2="${yy}"/><text class="chart-axis" x="${PAD.l - 8}" y="${(+yy + 4).toFixed(1)}" text-anchor="end">${num(v)}</text>`;
    }
    const ticks = (opts.xTicks || []).map((t) => `<text class="chart-axis" x="${x(t).toFixed(1)}" y="${H - 6}" text-anchor="middle">H${t}</text>`).join('');
    const band = opts.band ? `<rect class="chart-band" x="${PAD.l}" width="${W - PAD.l - PAD.r}" y="${y(opts.band[1]).toFixed(1)}" height="${(y(opts.band[0]) - y(opts.band[1])).toFixed(1)}"/>` : '';

    const paths = series.map((s) => {
      const d = s.points.map((p, i) => (i ? 'L' : 'M') + xy(p)).join(' ');
      const last = s.points[s.points.length - 1];
      if (s.muted) return `<path class="chart-line chart-line--muted" d="${d}"/>`;
      // Area hanya jujur bila sumbu mulai dari 0.
      const area = s.points.length > 1 && opts.min === 0 ? `<path class="chart-area" d="${d} L${x(last[0]).toFixed(1)} ${H - PAD.b} L${x(s.points[0][0]).toFixed(1)} ${H - PAD.b} Z"/>` : '';
      const anchor = x(last[0]) > W - 40 ? 'end' : 'middle';
      return `${area}<path class="chart-line" d="${d}"/><circle class="chart-dot" cx="${x(last[0]).toFixed(1)}" cy="${y(last[1]).toFixed(1)}" r="4"/><text class="chart-value" x="${x(last[0]).toFixed(1)}" y="${(y(last[1]) - 10).toFixed(1)}" data-y="${y(last[1]).toFixed(1)}" text-anchor="${anchor}">${num(last[1])}${esc(unit)}</text>`;
    }).join('');

    const legend = series.length > 1
      ? `<ul class="chart-legend">${series.map((s) => `<li><i class="chart-key${s.muted ? ' chart-key--muted' : ''}"></i>${esc(s.name)}</li>`).join('')}</ul>`
      : '';
    const xs = [...new Set(allPoints.map((p) => p[0]))].sort((a, b) => a - b);
    const cell = (s, d) => { const p = s.points.find((q) => q[0] === d); return p ? num(p[1]) + esc(unit) : '—'; };
    const table = `<details class="chart-table"><summary>Lihat data</summary><div class="chart-table__scroll"><table><thead><tr><th>Hari</th>${series.map((s) => `<th>${esc(s.name)}</th>`).join('')}</tr></thead><tbody>${xs.map((d) => `<tr><td>${esc(d)}</td>${series.map((s) => `<td>${cell(s, d)}</td>`).join('')}</tr>`).join('')}</tbody></table></div></details>`;
    const meta = esc(JSON.stringify({ series, unit, W, H, xMin, xMax, min: opts.min, max: opts.max, xs }));

    return `<div class="chart-wrap" data-chart="${meta}"><svg class="chart" viewBox="0 0 ${W} ${H}" role="img" tabindex="0" aria-label="${esc(opts.label || 'Grafik garis')}">${grid}${band}${paths}${ticks}<g class="chart-hover"></g></svg><div class="chart-tip" hidden></div>${legend}${table}</div>`;
  }

  /** Bobot satu box: sampel tiap 3 hari, naik tidak rata, titik terakhir sama dengan bobot terbaru. */
  function boxPoints(code, weight, day) {
    if (!day) return [[0, weight]];
    let seed = 0;
    for (const c of code) seed = (seed * 31 + c.charCodeAt(0)) >>> 0;
    const start = Math.min(42, weight * 0.6);
    const points = [];
    for (let d = 0; d < day; d += 3) {
      seed = (Math.imul(seed, 1103515245) + 12345) >>> 0;
      points.push([d, Math.round(start + (weight - start) * Math.pow(d / day, 1.1) + ((seed >>> 16) % 7) - 3)]);
    }
    points.push([day, weight]);
    return points;
  }

  /** Grafik ringkas riwayat bobot satu box. */
  function boxTrend(code, weight, day) {
    const step = weight * 1.25 > 150 ? 100 : 50; // tick selalu angka bulat
    const max = Math.ceil((weight * 1.25) / step) * step;
    const xMax = Math.max(day, 1);
    return line([{ name: 'Bobot', points: boxPoints(code, weight, day) }], {
      width: 360, height: 150, min: 0, max, step, xMax,
      xTicks: [...new Set([0, Math.round(xMax / 2), xMax])], unit: ' g',
      label: `Tren bobot apartemen ${code}, sekarang ${weight} gram pada hari ke-${day}`
    });
  }

  /** Donat. parts: [{label,value,cls}] (cls: 'c1'|'c2'|'c3'). Mengembalikan {svg, legend}. */
  function donut(parts, centerText) {
    const total = parts.reduce((s, p) => s + p.value, 0) || 1;
    const R = 62, C = 2 * Math.PI * R, GAP = 2;
    let off = 0;
    const arcs = parts.map((p) => {
      const len = (p.value / total) * C;
      const el = `<circle class="donut-arc donut-${p.cls}" cx="80" cy="80" r="${R}" stroke-dasharray="${(len - GAP).toFixed(2)} ${(C - len + GAP).toFixed(2)}" stroke-dashoffset="${(-off).toFixed(2)}"><title>${esc(p.label)}: ${Math.round((p.value / total) * 100)}%</title></circle>`;
      off += len;
      return el;
    }).join('');
    const svg = `<svg class="donut" viewBox="0 0 160 160" role="img" aria-label="Rincian biaya">${arcs}<text class="donut-center" x="80" y="86" text-anchor="middle">${esc(centerText || '')}</text></svg>`;
    const legend = parts.map((p) => `<li><i class="donut-dot donut-${p.cls}"></i><span>${esc(p.label)}</span><b>${Math.round((p.value / total) * 100)}%</b></li>`).join('');
    return { svg, legend: `<ul class="donut-legend">${legend}</ul>` };
  }

  /** Jaga ukuran teks dan titik tetap sama di layar berapa pun skala SVG. */
  function fit(root) {
    (root || document).querySelectorAll('svg.chart').forEach((svg) => {
      const s = svg.getBoundingClientRect().width / svg.viewBox.baseVal.width;
      if (!s) return; // layar sedang tersembunyi
      svg.querySelectorAll('.chart-axis').forEach((t) => { t.style.fontSize = (12 / s).toFixed(2) + 'px'; });
      svg.querySelectorAll('.chart-value').forEach((t) => {
        t.style.fontSize = (13 / s).toFixed(2) + 'px';
        t.setAttribute('y', (t.dataset.y - 10 / s).toFixed(1));
      });
      svg.querySelectorAll('.chart-dot').forEach((d) => { d.setAttribute('r', (4 / s).toFixed(2)); d.style.strokeWidth = (2 / s).toFixed(2) + 'px'; });
    });
  }
  let raf;
  window.addEventListener('resize', () => { cancelAnimationFrame(raf); raf = requestAnimationFrame(() => fit()); });

  /* ---------- crosshair & tooltip (satu tooltip untuk semua seri) ---------- */
  function svgEl(tag, attrs) {
    const el = document.createElementNS(SVG_NS, tag);
    Object.keys(attrs).forEach((k) => el.setAttribute(k, attrs[k]));
    return el;
  }

  function show(wrap, day) {
    const m = JSON.parse(wrap.dataset.chart);
    const svg = wrap.querySelector('svg');
    const s = svg.getBoundingClientRect().width / m.W;
    if (!s) return;
    wrap.dataset.day = day;
    const px = PAD.l + ((day - m.xMin) / (m.xMax - m.xMin)) * (m.W - PAD.l - PAD.r);
    const hover = svg.querySelector('.chart-hover');
    hover.textContent = '';
    hover.appendChild(svgEl('line', { class: 'chart-cross', x1: px, x2: px, y1: PAD.t, y2: m.H - PAD.b }));

    const tip = wrap.querySelector('.chart-tip');
    tip.textContent = '';
    const head = document.createElement('span');
    head.className = 'chart-tip__head';
    head.textContent = 'Hari ke-' + day;
    tip.appendChild(head);
    m.series.forEach((series) => {
      const p = series.points.find((q) => q[0] === day);
      if (!p) return;
      const py = PAD.t + (1 - (p[1] - m.min) / (m.max - m.min)) * (m.H - PAD.t - PAD.b);
      hover.appendChild(svgEl('circle', { class: 'chart-mark' + (series.muted ? ' chart-mark--muted' : ''), cx: px, cy: py, r: 4 / s, style: `stroke-width:${2 / s}px` }));
      const row = document.createElement('span');
      row.className = 'chart-tip__row';
      const key = document.createElement('i');
      key.className = 'chart-key' + (series.muted ? ' chart-key--muted' : '');
      const value = document.createElement('b');
      value.textContent = num(p[1]) + m.unit;
      row.append(key, value, ' ' + series.name);
      tip.appendChild(row);
    });
    tip.hidden = false;
    const left = px * s + 12;
    tip.style.left = (left + tip.offsetWidth > wrap.clientWidth ? Math.max(0, px * s - tip.offsetWidth - 12) : left) + 'px';
  }

  function hide(wrap) {
    wrap.querySelector('.chart-hover').textContent = '';
    wrap.querySelector('.chart-tip').hidden = true;
  }

  document.addEventListener('pointermove', (e) => {
    const svg = e.target.closest && e.target.closest('svg.chart');
    if (!svg) return;
    const wrap = svg.parentElement;
    const m = JSON.parse(wrap.dataset.chart);
    const r = svg.getBoundingClientRect();
    const target = m.xMin + ((((e.clientX - r.left) * m.W) / r.width - PAD.l) / (m.W - PAD.l - PAD.r)) * (m.xMax - m.xMin);
    show(wrap, m.xs.reduce((a, b) => (Math.abs(b - target) < Math.abs(a - target) ? b : a)));
  });
  document.addEventListener('pointerout', (e) => {
    const svg = e.target.closest && e.target.closest('svg.chart');
    if (svg && !svg.contains(e.relatedTarget) && document.activeElement !== svg) hide(svg.parentElement);
  });
  document.addEventListener('focusin', (e) => {
    if (!e.target.matches || !e.target.matches('svg.chart')) return;
    const xs = JSON.parse(e.target.parentElement.dataset.chart).xs;
    show(e.target.parentElement, xs[xs.length - 1]);
  });
  document.addEventListener('focusout', (e) => {
    if (e.target.matches && e.target.matches('svg.chart')) hide(e.target.parentElement);
  });
  document.addEventListener('keydown', (e) => {
    if (!e.target.matches || !e.target.matches('svg.chart') || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;
    e.preventDefault();
    const wrap = e.target.parentElement;
    const xs = JSON.parse(wrap.dataset.chart).xs;
    const i = xs.indexOf(Number(wrap.dataset.day)) + (e.key === 'ArrowRight' ? 1 : -1);
    show(wrap, xs[Math.max(0, Math.min(xs.length - 1, i))]);
  });

  return { line, daily, boxTrend, donut, fit };
})();
