/* Full-screen slideshow (plain JS, no libraries). Reads window.SLIDES and window.SLIDE_CFG. */
(function () {
  var S = window.SLIDES || [];
  if (!S.length) return;
  var cfg = window.SLIDE_CFG || {};
  var $ = function (id) { return document.getElementById(id); };
  var stage = $('stage'), tray = $('tray'), prog = $('progress').firstElementChild;
  var cap = $('caption'), curEl = $('cur');
  var els = [], thumbs = [];
  var cur = -1, target = -1, timer = null, playing = !!cfg.autoplay;

  function load(i) {
    if (els[i]) return els[i];
    var im = new Image();
    im.className = 'slide';
    im.alt = S[i].title || '';
    im.style.setProperty('--ar', S[i].ar || 1.5);
    if (S[i].w) im.style.setProperty('--w', S[i].w);   // true proportions: sized in CSS, never cropped or stretched
    im.draggable = false;
    im.decoding = 'async';
    im.src = S[i].large;
    stage.appendChild(im);
    els[i] = im;
    return im;
  }

  function norm(i) { return (i + S.length) % S.length; }

  function show(i) {
    i = norm(i);
    if (i === cur || i === target) return;
    target = i;
    var im = load(i);
    var go = function () {
      if (target !== i) return;                 // user already moved on
      if (cur >= 0 && els[cur]) els[cur].classList.remove('on');
      im.classList.add('on');
      cur = i;
      update();
      schedule();
      if (S.length > 1) { load(norm(i + 1)); }
    };
    if (im.complete && im.naturalWidth) go(); else im.addEventListener('load', go, { once: true });
  }

  function update() {
    curEl.textContent = cur + 1;
    var s = S[cur];
    cap.textContent = '';
    cap.appendChild(document.createTextNode(s.title || ''));
    if (s.caption) { var sub = document.createElement('span'); sub.className = 'sub'; sub.textContent = s.caption; cap.appendChild(sub); }
    if (s.section) { var a = document.createElement('a'); a.className = 'sec'; a.href = s.href; a.textContent = s.section; cap.appendChild(a); }
    for (var k = 0; k < thumbs.length; k++) thumbs[k].classList.toggle('on', k === cur);
    var t = thumbs[cur];
    if (t && document.body.classList.contains('tray-open')) tray.scrollLeft = t.offsetLeft - tray.clientWidth / 2 + t.width / 2;
  }

  function schedule() {
    clearTimeout(timer);
    prog.style.transition = 'none';
    prog.style.width = '0';
    document.body.classList.toggle('paused', !playing);
    if (!playing || S.length < 2) return;
    void prog.offsetWidth;                       // restart the progress bar
    prog.style.transition = 'width ' + cfg.interval + 'ms linear';
    prog.style.width = '100%';
    timer = setTimeout(function () { show(cur + 1); }, cfg.interval);
  }

  function setPlaying(p) { playing = p; schedule(); }
  function step(d) { show((target < 0 ? cur : target) + d); }

  // thumbnail tray
  S.forEach(function (s, i) {
    var t = new Image();
    t.loading = 'lazy'; t.src = s.thumb; t.alt = s.title || ''; t.draggable = false;
    t.addEventListener('click', function () { show(i); });
    tray.appendChild(t);
    thumbs.push(t);
  });

  $('prev').addEventListener('click', function () { step(-1); });
  $('next').addEventListener('click', function () { step(1); });
  $('play').addEventListener('click', function () { setPlaying(!playing); });
  $('trayBtn').addEventListener('click', function () {
    document.body.classList.toggle('tray-open');
    update();
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowRight') step(1);
    else if (e.key === 'ArrowLeft') step(-1);
    else if (e.key === ' ') { e.preventDefault(); setPlaying(!playing); }
  });

  var x0 = null;                                  // swipe on touch screens
  stage.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
  stage.addEventListener('touchend', function (e) {
    if (x0 === null) return;
    var dx = e.changedTouches[0].clientX - x0; x0 = null;
    if (Math.abs(dx) > 50) step(dx < 0 ? 1 : -1);
  });

  if (S.length < 2) { $('prev').style.display = $('next').style.display = 'none'; }
  show(0);
})();
