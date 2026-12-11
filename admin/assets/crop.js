/* Crop tool for the admin: a dialog with ratio buttons and a box you drag and resize over the picture.
   CropTool.open({ src, ratio, crop }) resolves to { ratio, crop } (crop = [x, y, w, h] as fractions, or null
   for the whole picture), or to null when cancelled. ratio: '' = original, 'free', or 'w:h'. */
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

  var dlg, img, box, bar, resolveFn, state;

  function build() {
    dlg = document.createElement('div');
    dlg.className = 'cropdlg';
    dlg.innerHTML =
      '<div class="cropwin">' +
        '<div class="cropbar"></div>' +
        '<div class="cropstage"><div class="cropwrap"><img alt=""><div class="cropbox">' +
          '<i class="g1"></i><i class="g2"></i><i class="g3"></i><i class="g4"></i>' +
          '<b data-h="nw"></b><b data-h="ne"></b><b data-h="sw"></b><b data-h="se"></b></div></div></div>' +
        '<div class="cropfoot"><span class="muted cropinfo"></span><span class="grow"></span>' +
          '<button type="button" class="btn ghost" data-act="cancel">Cancel</button>' +
          '<button type="button" class="btn" data-act="ok">Apply crop</button></div>' +
      '</div>';
    document.body.appendChild(dlg);
    img = dlg.querySelector('img');
    box = dlg.querySelector('.cropbox');
    bar = dlg.querySelector('.cropbar');
    RATIOS.forEach(function (r) {
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'rbtn'; b.textContent = r[1]; b.dataset.r = r[0];
      bar.appendChild(b);
    });
    bar.addEventListener('click', function (e) { if (e.target.dataset.r !== undefined) setRatio(e.target.dataset.r); });
    dlg.addEventListener('click', function (e) {
      var a = e.target.dataset && e.target.dataset.act;
      if (a === 'cancel' || e.target === dlg) close(null);
      if (a === 'ok') close({ ratio: state.ratio, crop: result() });
    });
    document.addEventListener('keydown', function (e) {
      if (dlg.classList.contains('open') && e.key === 'Escape') close(null);
    });
    box.addEventListener('pointerdown', startDrag);
  }

  function result() {
    var W = state.W, H = state.H, b = state.b;
    if (state.ratio === '' || (b.w >= W - 1 && b.h >= H - 1)) return null;
    return [b.x / W, b.y / H, b.w / W, b.h / H];
  }

  function draw() {
    var W = state.W, H = state.H, b = state.b;
    box.style.left = (b.x / W * 100) + '%';
    box.style.top = (b.y / H * 100) + '%';
    box.style.width = (b.w / W * 100) + '%';
    box.style.height = (b.h / H * 100) + '%';
    box.classList.toggle('fixed', state.ratio === '');
    [].forEach.call(bar.children, function (c) { c.classList.toggle('on', c.dataset.r === state.ratio); });
    dlg.querySelector('.cropinfo').textContent = Math.round(b.w) + ' × ' + Math.round(b.h) + ' px of ' + W + ' × ' + H;
  }

  function setRatio(r) {
    state.ratio = r;
    if (r === '') state.b = { x: 0, y: 0, w: state.W, h: state.H };
    else if (r !== 'free') {
      var c = centered(state.W, state.H, r) || [0, 0, 1, 1];
      state.b = { x: c[0] * state.W, y: c[1] * state.H, w: c[2] * state.W, h: c[3] * state.H };
    }
    draw();
  }

  function startDrag(e) {
    if (state.ratio === '') return;
    e.preventDefault();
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
        state = { W: img.naturalWidth, H: img.naturalHeight, ratio: o.ratio || '' };
        var c = o.crop;
        if (c) state.b = { x: c[0] * state.W, y: c[1] * state.H, w: c[2] * state.W, h: c[3] * state.H };
        else if (state.ratio && state.ratio !== 'free') { setRatio(state.ratio); return; }
        else { state.b = { x: 0, y: 0, w: state.W, h: state.H }; if (state.ratio === 'free' && !c) state.ratio = ''; }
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
