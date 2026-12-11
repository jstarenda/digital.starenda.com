/* Crop tool for the admin: a dialog with ratio buttons and a box you drag and resize over the picture.
   CropTool.open({ src, ratio, crop, angle }) resolves to { ratio, crop, angle } (crop = [x, y, w, h] as fractions
   of the picture, or null for the whole picture; angle = straightening in degrees, clockwise), or to null when
   cancelled. ratio: '' = original, 'free', or 'w:h'. The picture turns around its center inside its own frame,
   and the crop frame is always kept inside the turned picture so no empty corners show. */
window.CropTool = (function () {
  var RATIOS = [['', 'Original'], ['free', 'Free'], ['3:2', '3:2'], ['2:3', '2:3'], ['4:3', '4:3'], ['3:4', '3:4'],
                ['5:4', '5:4'], ['4:5', '4:5'], ['16:9', '16:9'], ['1:1', '1:1']];

  function ratioValue(r) { var m = /^(\d+(?:\.\d+)?):(\d+(?:\.\d+)?)$/.exec(r || ''); return m ? m[1] / m[2] : 0; }

  // largest centered [x, y, w, h] fractions of ratio r for a W x H picture (null = whole picture)
  function centered(W, H, r) {
    var v = ratioValue(r);
    if (!v || !W || !H) return null;
    var w = W, h = W / v;
    if (h > H) { h = H; w = H * v; }
    if (w > W - 1 && h > H - 1) return null;
    return [(W - w) / 2 / W, (H - h) / 2 / H, w / W, h / H];
  }

  function cropString(c) { return c ? c.map(function (v) { return (+v).toFixed(5); }).join(',') : 'none'; }

  var dlg, img, box, bar, tilt, tiltOut, resolveFn, state;

  // is the point inside the picture once it is turned by state.angle around its center?
  function inside(x, y) {
    var a = -state.angle * Math.PI / 180, cx = state.W / 2, cy = state.H / 2, dx = x - cx, dy = y - cy;
    var u = cx + dx * Math.cos(a) - dy * Math.sin(a), v = cy + dx * Math.sin(a) + dy * Math.cos(a), t = 0.5;
    return u >= -t && v >= -t && u <= state.W + t && v <= state.H + t;
  }
  function valid(b) {
    return b.w > 0 && b.h > 0 && b.x >= -0.5 && b.y >= -0.5 && b.x + b.w <= state.W + 0.5 && b.y + b.h <= state.H + 0.5 &&
      inside(b.x, b.y) && inside(b.x + b.w, b.y) && inside(b.x, b.y + b.h) && inside(b.x + b.w, b.y + b.h);
  }
  function scaled(b, k, cx, cy) { return { x: cx - b.w * k / 2, y: cy - b.h * k / 2, w: b.w * k, h: b.h * k }; }
  // the same frame, shrunk around its center just enough to fit the turned picture
  function fit(b) {
    var k0 = Math.min(1, state.W / b.w, state.H / b.h), cx = b.x + b.w / 2, cy = b.y + b.h / 2;
    b = scaled(b, k0, cx, cy);
    b.x = Math.max(0, Math.min(state.W - b.w, b.x)); b.y = Math.max(0, Math.min(state.H - b.h, b.y));
    if (valid(b)) return b;
    cx = b.x + b.w / 2; cy = b.y + b.h / 2;
    if (!inside(cx, cy)) { cx = state.W / 2; cy = state.H / 2; }
    var lo = 0, hi = 1;
    for (var i = 0; i < 30; i++) { var m = (lo + hi) / 2; if (valid(scaled(b, m, cx, cy))) lo = m; else hi = m; }
    return scaled(b, lo, cx, cy);
  }
  // furthest step from a (valid) to b that stays valid
  function towards(a, b) {
    if (valid(b)) return b;
    var lo = 0, hi = 1, mix = function (t) { return { x: a.x + (b.x - a.x) * t, y: a.y + (b.y - a.y) * t, w: a.w + (b.w - a.w) * t, h: a.h + (b.h - a.h) * t }; };
    for (var i = 0; i < 20; i++) { var m = (lo + hi) / 2; if (valid(mix(m))) lo = m; else hi = m; }
    return mix(lo);
  }
  function setBox(b, keepBase) { state.b = b; if (!keepBase) state.base = { x: b.x, y: b.y, w: b.w, h: b.h }; }
  // ratio name that matches the picture's own shape, used when straightening a picture set to Original
  function ownRatio() {
    var v = state.W / state.H, best = 'free';
    RATIOS.forEach(function (r) { var q = ratioValue(r[0]); if (q && Math.abs(q - v) / v < 0.01) best = r[0]; });
    return best;
  }
  function zoom(k) {
    if (state.ratio === '') { if (!state.angle) { state.ratio = ownRatio(); } }
    var b = state.b, cx = b.x + b.w / 2, cy = b.y + b.h / 2, min = 40;
    if (k < 1 && Math.min(b.w, b.h) * k < min) return;
    setBox(fit(scaled(b, k, cx, cy)));
    draw();
  }
  function setAngle(a) {
    state.angle = Math.max(-45, Math.min(45, a));
    if (state.ratio === '' && state.angle) state.ratio = ownRatio();
    setBox(fit(state.base), true);
    draw();
  }

  function build() {
    dlg = document.createElement('div');
    dlg.className = 'cropdlg';
    dlg.innerHTML =
      '<div class="cropwin">' +
        '<div class="cropbar"></div>' +
        '<div class="cropstage"><div class="cropwrap"><img alt=""><div class="cropbox">' +
          '<i class="g1"></i><i class="g2"></i><i class="g3"></i><i class="g4"></i>' +
          '<b data-h="nw"></b><b data-h="ne"></b><b data-h="sw"></b><b data-h="se"></b></div></div></div>' +
        '<div class="cropfoot"><label class="tiltl">Straighten <input type="range" class="tilt" min="-15" max="15" step="0.1" value="0">' +
          '<output class="tiltv">0°</output></label>' +
          '<span class="zoomb"><button type="button" class="rbtn" data-zoom="out" title="Zoom out">−</button>' +
          '<button type="button" class="rbtn" data-zoom="in" title="Zoom in">+</button></span>' +
          '<span class="muted cropinfo"></span><span class="grow"></span>' +
          '<button type="button" class="btn ghost" data-act="cancel">Cancel</button>' +
          '<button type="button" class="btn" data-act="ok">Apply crop</button></div>' +
      '</div>';
    document.body.appendChild(dlg);
    img = dlg.querySelector('img');
    box = dlg.querySelector('.cropbox');
    bar = dlg.querySelector('.cropbar');
    tilt = dlg.querySelector('.tilt');
    tiltOut = dlg.querySelector('.tiltv');
    tilt.addEventListener('input', function () { setAngle(+tilt.value); });
    tilt.addEventListener('dblclick', function () { tilt.value = 0; setAngle(0); });
    dlg.querySelector('.cropstage').addEventListener('wheel', function (e) { e.preventDefault(); zoom(e.deltaY > 0 ? 1.06 : 1 / 1.06); }, { passive: false });
    RATIOS.forEach(function (r) {
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'rbtn'; b.textContent = r[1]; b.dataset.r = r[0];
      bar.appendChild(b);
    });
    bar.addEventListener('click', function (e) { if (e.target.dataset.r !== undefined) setRatio(e.target.dataset.r); });
    dlg.addEventListener('click', function (e) {
      var a = e.target.dataset && e.target.dataset.act;
      if (a === 'cancel' || e.target === dlg) close(null);
      if (a === 'ok') { var c = result(); close({ ratio: c ? state.ratio : '', crop: c, angle: c ? state.angle : 0 }); }
      var z = e.target.dataset && e.target.dataset.zoom;
      if (z) zoom(z === 'in' ? 1 / 1.12 : 1.12);
    });
    document.addEventListener('keydown', function (e) {
      if (dlg.classList.contains('open') && e.key === 'Escape') close(null);
    });
    box.addEventListener('pointerdown', startDrag);
  }

  function result() {
    var W = state.W, H = state.H, b = state.b;
    if (!state.angle && (state.ratio === '' || (b.w >= W - 1 && b.h >= H - 1))) return null;
    return [b.x / W, b.y / H, b.w / W, b.h / H];
  }

  function draw() {
    var W = state.W, H = state.H, b = state.b;
    box.style.left = (b.x / W * 100) + '%';
    box.style.top = (b.y / H * 100) + '%';
    box.style.width = (b.w / W * 100) + '%';
    box.style.height = (b.h / H * 100) + '%';
    box.classList.toggle('fixed', state.ratio === '');
    img.style.transform = state.angle ? 'rotate(' + state.angle + 'deg)' : '';
    tilt.value = state.angle; tiltOut.textContent = (Math.round(state.angle * 10) / 10) + '°';
    box.classList.toggle('tilting', !!state.angle);
    [].forEach.call(bar.children, function (c) { c.classList.toggle('on', c.dataset.r === state.ratio); });
    dlg.querySelector('.cropinfo').textContent = Math.round(b.w) + ' × ' + Math.round(b.h) + ' px of ' + W + ' × ' + H;
  }

  function setRatio(r) {
    state.ratio = r;
    if (r === '' && state.angle) { state.angle = 0; }
    if (r === '') setBox({ x: 0, y: 0, w: state.W, h: state.H });
    else if (r !== 'free') {
      var c = centered(state.W, state.H, r) || [0, 0, 1, 1];
      setBox(fit({ x: c[0] * state.W, y: c[1] * state.H, w: c[2] * state.W, h: c[3] * state.H }));
    }
    draw();
  }

  function startDrag(e) {
    if (state.ratio === '') return;
    e.preventDefault();
    var last = state.b;
    var handle = e.target.dataset.h || 'move';
    var rect = img.getBoundingClientRect(), k = state.W / rect.width;     // screen px -> picture px
    var b0 = { x: state.b.x, y: state.b.y, w: state.b.w, h: state.b.h }, sx = e.clientX, sy = e.clientY;
    var r = state.ratio === 'free' ? 0 : ratioValue(state.ratio), min = 24 * k;
    box.setPointerCapture(e.pointerId);
    function move(ev) {
      var W = state.W, H = state.H;
      if (handle === 'move') {
        state.b.x = Math.max(0, Math.min(W - b0.w, b0.x + (ev.clientX - sx) * k));
        state.b.y = Math.max(0, Math.min(H - b0.h, b0.y + (ev.clientY - sy) * k));
      } else {
        var dx = handle.indexOf('e') >= 0 ? 1 : -1, dy = handle.indexOf('s') >= 0 ? 1 : -1;
        var ax = dx > 0 ? b0.x : b0.x + b0.w, ay = dy > 0 ? b0.y : b0.y + b0.h;        // the corner that stays put
        var px = (ev.clientX - rect.left) * k, py = (ev.clientY - rect.top) * k;
        var w = Math.max(min, (px - ax) * dx), h = Math.max(min, (py - ay) * dy);
        var maxW = dx > 0 ? W - ax : ax, maxH = dy > 0 ? H - ay : ay;
        if (r) {
          if (w / h > r) h = w / r; else w = h * r;
          if (w > maxW) { w = maxW; h = w / r; }
          if (h > maxH) { h = maxH; w = h * r; }
        } else { w = Math.min(w, maxW); h = Math.min(h, maxH); }
        state.b = { x: dx > 0 ? ax : ax - w, y: dy > 0 ? ay : ay - h, w: w, h: h };
      }
      if (state.angle) state.b = towards(last, state.b);
      last = state.b;
      setBox(state.b);
      draw();
    }
    function up() { box.removeEventListener('pointermove', move); box.removeEventListener('pointerup', up); box.removeEventListener('pointercancel', up); }
    box.addEventListener('pointermove', move);
    box.addEventListener('pointerup', up);
    box.addEventListener('pointercancel', up);
  }

  function close(v) {
    dlg.classList.remove('open');
    document.documentElement.style.overflow = '';
    var f = resolveFn; resolveFn = null;
    if (f) f(v);
  }

  function open(o) {
    if (!dlg) build();
    return new Promise(function (resolve) {
      resolveFn = resolve;
      img.onload = function () {
        state = { W: img.naturalWidth, H: img.naturalHeight, ratio: o.ratio || '', angle: +o.angle || 0 };
        var c = o.crop;
        if (c) setBox({ x: c[0] * state.W, y: c[1] * state.H, w: c[2] * state.W, h: c[3] * state.H });
        else if (state.ratio && state.ratio !== 'free') { setRatio(state.ratio); return; }
        else { setBox({ x: 0, y: 0, w: state.W, h: state.H }); if (state.ratio === 'free') state.ratio = ''; }
        draw();
      };
      img.onerror = function () { alert('Could not load the picture.'); close(null); };
      dlg.classList.add('open');
      document.documentElement.style.overflow = 'hidden';
      img.removeAttribute('src');
      img.src = o.src;
    });
  }

  return { open: open, centered: centered, ratioValue: ratioValue, cropString: cropString, RATIOS: RATIOS };
})();
