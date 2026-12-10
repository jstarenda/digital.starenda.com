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

  /* ---- filters ---- */
  var buttons = [].slice.call(document.querySelectorAll('.filters button'));
  function applyFilter(tag) {
    buttons.forEach(function (b) { b.classList.toggle('on', b.dataset.tag === tag); });
    tiles.forEach(function (t) {
      var has = tag === '*' || (t.dataset.tags || '').split('|').indexOf(tag) !== -1;
      t.classList.toggle('hide', !has);
    });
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
