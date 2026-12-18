/* Section page: tag filters + lightbox (plain JS). */
(function () {
  var grid = document.getElementById('grid');
  if (!grid) return;
  var tiles = [].slice.call(grid.querySelectorAll('.tile'));

  // fade images in when they have loaded
  tiles.forEach(function (t) {
    var im = t.querySelector('img');
    if (im.complete) im.classList.add('loaded');
    else im.addEventListener('load', function () { im.classList.add('loaded'); });
    im.addEventListener('error', function () { im.classList.add('loaded'); });
  });

  /* ---- justified rows ----
     Pieces are split into rows as evenly as possible, and every row, the last one
     included, is stretched edge to edge. The split is chosen over the whole gallery at
     once (not greedily row by row) so all rows end up close to one height: 8 similar
     pieces become 4 + 4, not 5 + 3, and there is no short leftover row at the end.
     (The CSS flex layout in site.css stays as the fallback if this script doesn't run.) */
  function layout() {
    var cs = getComputedStyle(grid);
    var W = grid.clientWidth;
    var target = parseFloat(cs.getPropertyValue('--h')) || 250;
    var hmax = parseFloat(cs.getPropertyValue('--hmax')) || 420;
    var gap = parseFloat(cs.columnGap) || 0;
    if (!W) return;
    var vis = tiles.filter(function (t) { return !t.classList.contains('hide'); });
    var n = vis.length;
    if (!n) return;
    var ar = vis.map(function (t) { return parseFloat(t.dataset.ar) || 1.5; });
    var ONE_PER_ROW = 700;                               // grid narrower than this (px): one piece per row
    var bestScore = Infinity, bestFrom = null;
    if (W >= ONE_PER_ROW) {
      var total = ar.reduce(function (x, y) { return x + y; }, 0);
      // Try every possible number of rows k. Each k has an "ideal" row height hk (what the rows
      // would get if the pieces split perfectly evenly). For each k, find the split into exactly
      // k rows whose row heights stay closest to hk (even rows), then pick the k that is both
      // even and close to the typical height --h.
      for (var k = 1; k <= n; k++) {
        var hk = (k * W - gap * (n - k)) / total;
        // more rows = fewer pieces per row = taller pieces
        if (hk < target * 0.5 && k < n) continue;        // too few rows: pieces would be tiny
        if (hk > hmax * 1.15 && k > 1) break;            // too many rows: pieces would be huge
        // cost[r][i] = best cost of putting the first i pieces into r rows
        var cost = [[0]], from = [[0]];
        for (var r = 1; r <= k; r++) {
          cost[r] = []; from[r] = [];
          for (var i = r; i <= n - (k - r); i++) {
            cost[r][i] = Infinity;
            var sum = 0;
            for (var j = i - 1; j >= r - 1 && i - j <= 12; j--) {      // at most 12 pieces in a row
              sum += ar[j];
              if (cost[r - 1][j] === undefined || cost[r - 1][j] === Infinity) continue;
              var h = (W - gap * (i - j - 1)) / sum;
              var d = (h - hk) / hk;
              var c = cost[r - 1][j] + d * d;
              if (c < cost[r][i]) { cost[r][i] = c; from[r][i] = j; }
            }
          }
        }
        var lg = Math.log(Math.min(hk, hmax) / target);
        if (lg > 0) lg *= 1.25;                          // between two even layouts, lean toward the smaller pieces
        var score = 6 * cost[k][n] / k + lg * lg + (hk > hmax ? 1 : 0);   // unevenness averaged per row
        if (score < bestScore) { bestScore = score; bestFrom = { k: k, from: from }; }
    }
    }
    var rows = [];
    if (W < ONE_PER_ROW) {                               // phones / narrow windows: one piece per row, full width
      for (var q = 0; q < n; q++) rows.push([q, q + 1]);
    } else {
      for (var e = n, rr = bestFrom.k; rr > 0; rr--) { var st = bestFrom.from[rr][e]; rows.unshift([st, e]); e = st; }
    }
    rows.forEach(function (r) {
      var sum = 0;
      for (var k = r[0]; k < r[1]; k++) sum += ar[k];
      var h = (W - gap * (r[1] - r[0] - 1)) / sum;
      // Too few pieces to fill a row at the usual sizes (e.g. 3 tall portraits): let the row
      // grow until it spans the page, but never taller than most of the screen.
      var hcap = Math.max(hmax, (window.innerHeight || 800) * 0.85);
      if (h > hcap) h = hcap;
      h -= 0.01;                                         // subpixel safety so a row never wraps
      for (var k2 = r[0]; k2 < r[1]; k2++) {
        var t = vis[k2];
        t.style.flex = 'none';
        t.style.maxWidth = 'none';
        t.style.width = (ar[k2] * h) + 'px';
        t.style.height = h + 'px';
      }
    });
    grid.classList.add('jsrows');
  }
  layout();
  var rz;
  window.addEventListener('resize', function () { cancelAnimationFrame(rz); rz = requestAnimationFrame(layout); });
  if (window.ResizeObserver) new ResizeObserver(function () { cancelAnimationFrame(rz); rz = requestAnimationFrame(layout); }).observe(grid);

  /* ---- filters ---- */
  var buttons = [].slice.call(document.querySelectorAll('.filters button'));
  function applyFilter(tag) {
    buttons.forEach(function (b) { b.classList.toggle('on', b.dataset.tag === tag); });
    tiles.forEach(function (t) {
      var has = tag === '*' || (t.dataset.tags || '').split('|').indexOf(tag) !== -1;
      t.classList.toggle('hide', !has);
    });
    layout();
  }
  buttons.forEach(function (b) {
    b.addEventListener('click', function () {
      applyFilter(b.dataset.tag);
      try { history.replaceState(null, '', b.dataset.tag === '*' ? location.pathname : '#' + encodeURIComponent(b.dataset.tag)); } catch (e) {}
    });
  });
  if (location.hash.length > 1) {
    var h = decodeURIComponent(location.hash.slice(1));
    if (buttons.some(function (b) { return b.dataset.tag === h; })) applyFilter(h);
  }

  /* ---- lightbox ---- */
  var lb = document.createElement('div');
  lb.className = 'lb';
  lb.setAttribute('role', 'dialog');
  lb.innerHTML =
    '<div class="lbstage"><img alt=""><img alt=""></div>' +
    '<button class="arrow lbprev" aria-label="Previous" style="left:10px"><svg viewBox="0 0 24 24"><path d="M15 4l-8 8 8 8"/></svg></button>' +
    '<button class="arrow lbnext" aria-label="Next" style="right:10px"><svg viewBox="0 0 24 24"><path d="M9 4l8 8-8 8"/></svg></button>' +
    '<div class="lbbar"><div class="lbprog"><i></i></div><div class="lbtitle"></div><div class="lbcount"></div>' +
    '<button class="lbplay" aria-label="Play slideshow" title="Play slideshow (space)"><svg class="ico-play" viewBox="0 0 24 24"><path d="M8 5l11 7-11 7z"/></svg><svg class="ico-pause" viewBox="0 0 24 24"><path d="M9 5v14M15 5v14"/></svg></button>' +
    '<label class="lbspeed" title="Seconds per picture"><select aria-label="Slideshow speed, seconds per picture"></select></label>' +
    '<button class="lbfs" aria-label="Full screen" title="Full screen (F)"><svg class="ico-fs" viewBox="0 0 24 24"><path d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5"/></svg><svg class="ico-fsx" viewBox="0 0 24 24"><path d="M9 4v5H4M20 9h-5V4M15 20v-5h5M4 15h5v5"/></svg></button>' +
    '<button class="lbclose" aria-label="Close"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>';
  document.body.appendChild(lb);
  var stage = lb.querySelector('.lbstage');
  var pics = lb.querySelectorAll('.lbstage img'), img = pics[0], title = lb.querySelector('.lbtitle'), count = lb.querySelector('.lbcount');
  var list = [], idx = 0;

  /* slideshow: play/pause + speed (seconds per picture). Default speed comes from
     Admin > Settings (data-interval on the grid); a visitor's own choice is remembered. */
  var grid = document.getElementById('grid');
  var playBtn = lb.querySelector('.lbplay'), speedSel = lb.querySelector('.lbspeed select'), prog = lb.querySelector('.lbprog i');
  var def = Math.min(60, Math.max(2, parseInt(grid && grid.dataset.interval, 10) || 5));
  var speed = def, playing = false, timer = null, token = 0;
  try { var saved = parseInt(localStorage.getItem('lbSpeed'), 10); if (saved >= 1 && saved <= 60) speed = saved; } catch (e) {}
  var steps = [2, 3, 5, 8, 12, 20, 30];
  if (steps.indexOf(def) < 0) steps.push(def);
  if (steps.indexOf(speed) < 0) steps.push(speed);
  steps.sort(function (a, b) { return a - b; }).forEach(function (n) {
    var o = document.createElement('option'); o.value = n; o.textContent = n + ' s'; speedSel.appendChild(o);
  });
  speedSel.value = speed;
  speedSel.addEventListener('change', function () {
    speed = parseInt(speedSel.value, 10) || def;
    try { localStorage.setItem('lbSpeed', speed); } catch (e) {}
    schedule();
    speedSel.blur();
  });

  function schedule() {
    clearTimeout(timer);
    var my = ++token;
    prog.style.transition = 'none'; prog.style.width = '0';
    lb.classList.toggle('playing', playing);
    playBtn.setAttribute('aria-label', playing ? 'Pause slideshow' : 'Play slideshow');
    playBtn.title = (playing ? 'Pause' : 'Play') + ' slideshow (space)';
    if (!playing || list.length < 2) return;
    var go = function () {                       // count from when the picture is actually on screen
      if (my !== token) return;
      void prog.offsetWidth;
      prog.style.transition = 'width ' + speed + 's linear'; prog.style.width = '100%';
      timer = setTimeout(function () { if (my === token) move(1, true); }, speed * 1000);
    };
    if (img.complete && img.naturalWidth) go(); else img.addEventListener('load', go, { once: true });
  }
  function setPlaying(p) { playing = p; schedule(); }

  /* full screen (where the browser allows it; on iPhone the lightbox already fills the screen) */
  var fsBtn = lb.querySelector('.lbfs');
  var canFs = !!(lb.requestFullscreen || lb.webkitRequestFullscreen);
  if (!canFs) fsBtn.style.display = 'none';
  function fsEl() { return document.fullscreenElement || document.webkitFullscreenElement; }
  function enterFs() {
    if (!canFs || fsEl()) return;
    try { var r = (lb.requestFullscreen || lb.webkitRequestFullscreen).call(lb); if (r && r.catch) r.catch(function () {}); } catch (e) {}
  }
  function exitFs() {
    if (!fsEl()) return;
    try { var r = (document.exitFullscreen || document.webkitExitFullscreen).call(document); if (r && r.catch) r.catch(function () {}); } catch (e) {}
  }
  function fsChanged() {
    var on = fsEl() === lb;
    lb.classList.toggle('fs', on);
    fsBtn.setAttribute('aria-label', on ? 'Exit full screen' : 'Full screen');
    fsBtn.title = (on ? 'Exit full screen' : 'Full screen') + ' (F)';
  }
  document.addEventListener('fullscreenchange', fsChanged);
  document.addEventListener('webkitfullscreenchange', fsChanged);
  fsBtn.addEventListener('click', function () { if (fsEl()) exitFs(); else enterFs(); });

  function visible() { return tiles.filter(function (t) { return !t.classList.contains('hide'); }); }
  /* crossfade: the next picture loads behind, then fades in on top while the old one
     fades out, so the two overlap and the screen never goes dark.
     Slideshow steps take about a second; arrows, keys and swipes are quick. */
  var rtok = 0;
  function render(slow) {
    var my = ++rtok, t = list[idx], ms = slow ? 1100 : 250;
    clearTimeout(timer); token++;                // stop the countdown while changing
    var old = img, nw = img === pics[0] ? pics[1] : pics[0];
    nw.style.transition = 'none'; nw.style.opacity = '0'; nw.style.zIndex = '2'; old.style.zIndex = '1';
    nw.style.setProperty('--ar', t.dataset.ar || 1.5);
    nw.style.setProperty('--w', t.dataset.w || 100000);
    nw.src = t.href;
    title.textContent = t.dataset.title || '';
    if (t.dataset.caption) { var s = document.createElement('small'); s.textContent = t.dataset.caption; title.appendChild(s); }
    count.textContent = (idx + 1) + ' / ' + list.length;
    var show = function () {
      if (my !== rtok) return;
      img = nw;
      void nw.offsetWidth;
      var tr = 'opacity ' + ms + 'ms ease-in-out';
      nw.style.transition = tr; nw.style.opacity = '1';
      // the old picture stays solid under the new one for the first half (a true 50/50 blend
      // midway, no dark dip), then fades away so a smaller new picture isn't framed by the old one
      if (old.getAttribute('src')) { old.style.transition = 'opacity ' + (ms / 2) + 'ms ease-in ' + (ms / 2) + 'ms'; old.style.opacity = '0'; }
      var n = new Image(); n.src = list[(idx + 1) % list.length].href;    // preload next
      schedule();
    };
    if (nw.complete && nw.naturalWidth) show(); else { nw.addEventListener('load', show, { once: true }); nw.addEventListener('error', show, { once: true }); }
  }
  function open(t, play) {
    list = visible(); if (!list.length) return;
    idx = Math.max(0, list.indexOf(t)); playing = !!play;
    lb.classList.add('open'); document.body.style.overflow = 'hidden';
    render();
  }
  function close() { playing = false; schedule(); exitFs(); lb.classList.remove('open'); document.body.style.overflow = ''; rtok++; for (var k = 0; k < 2; k++) { pics[k].removeAttribute('src'); pics[k].style.transition = 'none'; pics[k].style.opacity = '0'; } }
  function move(d, slow) { idx = (idx + d + list.length) % list.length; render(slow); }

  tiles.forEach(function (t) { t.addEventListener('click', function (e) { e.preventDefault(); open(t); }); });
  lb.querySelector('.lbclose').addEventListener('click', close);
  playBtn.addEventListener('click', function () { setPlaying(!playing); });
  var startBtn = document.getElementById('playall');
  if (startBtn) startBtn.addEventListener('click', function () { var v = visible(); if (v.length) { open(v[0], true); enterFs(); } });
  lb.querySelector('.lbprev').addEventListener('click', function () { move(-1); });
  lb.querySelector('.lbnext').addEventListener('click', function () { move(1); });
  for (var k = 0; k < 2; k++) pics[k].addEventListener('click', function () { move(1); });
  lb.addEventListener('click', function (e) { if (e.target === lb || e.target === stage) close(); });
  document.addEventListener('keydown', function (e) {
    if (!lb.classList.contains('open')) return;
    if (e.key === 'Escape') close();
    else if (e.key === 'ArrowRight') move(1);
    else if (e.key === 'ArrowLeft') move(-1);
    else if (e.key === 'f' || e.key === 'F') { if (fsEl()) exitFs(); else enterFs(); }
    else if (e.key === ' ' && e.target.tagName !== 'SELECT') { e.preventDefault(); setPlaying(!playing); }
  });
  var x0 = null;
  lb.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
  lb.addEventListener('touchend', function (e) {
    if (x0 === null) return;
    var dx = e.changedTouches[0].clientX - x0; x0 = null;
    if (Math.abs(dx) > 50) move(dx < 0 ? 1 : -1);
  });
})();
