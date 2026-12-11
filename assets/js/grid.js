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
     Every row is filled edge to edge at one shared height. The last, unfinished row
     uses the same height as the row above it, so photos of the same shape come out
     the same size everywhere instead of the last row shrinking or growing on its own.
     (The CSS flex layout in site.css stays as the fallback if this script doesn't run.) */
  function layout() {
    var cs = getComputedStyle(grid);
    var W = grid.clientWidth;
    var target = parseFloat(cs.getPropertyValue('--h')) || 250;
    var hmax = parseFloat(cs.getPropertyValue('--hmax')) || 420;
    var gap = parseFloat(cs.columnGap) || 0;
    if (!W) return;
    var vis = tiles.filter(function (t) { return !t.classList.contains('hide'); });
    var row = [], sum = 0, lastH = target;
    function place(items, h) {
      items.forEach(function (t) {
        var w = parseFloat(t.dataset.ar || 1.5) * h;
        t.style.flex = 'none';
        t.style.maxWidth = 'none';
        t.style.width = w + 'px';
        t.style.height = h + 'px';
      });
    }
    vis.forEach(function (t) {
      row.push(t); sum += parseFloat(t.dataset.ar || 1.5);
      var free = W - gap * (row.length - 1);
      if (sum * target >= free) {                       // row is full: stretch it to the exact width
        var h = free / sum;
        if (h > hmax && row.length === 1) h = hmax;     // a single very wide piece: don't blow it up
        // round widths down a hair so subpixel rounding never wraps the last tile
        place(row, Math.min(h, hmax) - 0.01);
        lastH = Math.min(h, hmax);
        row = []; sum = 0;
      }
    });
    if (row.length) {                                    // unfinished last row: same height as the rows above
      var free = W - gap * (row.length - 1);
      place(row, Math.min(lastH, free / sum) - 0.01);
    }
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
    '<div class="lbstage"><img alt=""></div>' +
    '<button class="arrow lbprev" aria-label="Previous" style="left:10px"><svg viewBox="0 0 24 24"><path d="M15 4l-8 8 8 8"/></svg></button>' +
    '<button class="arrow lbnext" aria-label="Next" style="right:10px"><svg viewBox="0 0 24 24"><path d="M9 4l8 8-8 8"/></svg></button>' +
    '<div class="lbbar"><div class="lbtitle"></div><div class="lbcount"></div>' +
    '<button class="lbclose" aria-label="Close"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>';
  document.body.appendChild(lb);
  var stage = lb.querySelector('.lbstage');
  var img = lb.querySelector('img'), title = lb.querySelector('.lbtitle'), count = lb.querySelector('.lbcount');
  var list = [], idx = 0;

  function visible() { return tiles.filter(function (t) { return !t.classList.contains('hide'); }); }
  function render() {
    var t = list[idx];
    img.style.setProperty('--ar', t.dataset.ar || 1.5);
    img.style.setProperty('--w', t.dataset.w || 100000);
    img.src = t.href;
    title.textContent = t.dataset.title || '';
    if (t.dataset.caption) { var s = document.createElement('small'); s.textContent = t.dataset.caption; title.appendChild(s); }
    count.textContent = (idx + 1) + ' / ' + list.length;
    var n = new Image(); n.src = list[(idx + 1) % list.length].href;      // preload next
  }
  function open(t) {
    list = visible(); idx = Math.max(0, list.indexOf(t));
    lb.classList.add('open'); document.body.style.overflow = 'hidden';
    render();
  }
  function close() { lb.classList.remove('open'); document.body.style.overflow = ''; img.removeAttribute('src'); }
  function move(d) { idx = (idx + d + list.length) % list.length; render(); }

  tiles.forEach(function (t) { t.addEventListener('click', function (e) { e.preventDefault(); open(t); }); });
  lb.querySelector('.lbclose').addEventListener('click', close);
  lb.querySelector('.lbprev').addEventListener('click', function () { move(-1); });
  lb.querySelector('.lbnext').addEventListener('click', function () { move(1); });
  img.addEventListener('click', function () { move(1); });
  lb.addEventListener('click', function (e) { if (e.target === lb || e.target === stage) close(); });
  document.addEventListener('keydown', function (e) {
    if (!lb.classList.contains('open')) return;
    if (e.key === 'Escape') close();
    else if (e.key === 'ArrowRight') move(1);
    else if (e.key === 'ArrowLeft') move(-1);
  });
  var x0 = null;
  lb.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
  lb.addEventListener('touchend', function (e) {
    if (x0 === null) return;
    var dx = e.changedTouches[0].clientX - x0; x0 = null;
    if (Math.abs(dx) > 50) move(dx < 0 ? 1 : -1);
  });
})();
