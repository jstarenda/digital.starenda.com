/* Upload page: drag & drop, then sends images one at a time so large batches never hit the server's request limit. */
(function () {
  var form = document.getElementById('upform');
  var input = document.getElementById('files');
  var drop = document.getElementById('drop');
  var queue = document.getElementById('queue');
  var go = document.getElementById('go');
  var chosen = [];

  var cropBar = document.getElementById('cropall');
  var cropAll = document.getElementById('cropall-r');
  var CT = window.CropTool;

  // section's default ratio, used for every picture not cropped by hand
  function sectionRatio() { return (window.SECTION_ASPECT || {})[form.section_id.value] || ''; }
  function autoCrop(f) {
    if (f._manual) return;
    f._ratio = cropAll ? cropAll.value : '';
    f._crop = f._W ? CT.centered(f._W, f._H, f._ratio) : null;
  }
  // small preview of the cropped frame
  function thumb(f) {
    if (!f._th) return;
    var c = f._crop || [0, 0, 1, 1];
    f._th.style.backgroundImage = 'url("' + f._url + '")';
    f._th.style.backgroundSize = (100 / c[2]) + '% ' + (100 / c[3]) + '%';
    f._th.style.backgroundPosition = (c[2] < 1 ? c[0] / (1 - c[2]) * 100 : 0) + '% ' + (c[3] < 1 ? c[1] / (1 - c[3]) * 100 : 0) + '%';
    var ar = f._W ? (c[2] * f._W) / (c[3] * f._H) : 1;
    f._th.style.width = Math.round(44 * Math.min(2, Math.max(0.5, ar))) + 'px';
    f._cb.textContent = f._crop ? 'Crop: ' + (f._ratio === 'free' ? 'free' : f._ratio) + (f._angle ? ' ∠' : '') + (f._manual ? ' ✎' : '')
                                : (f._W && f._ratio ? 'Crop: ' + f._ratio + ' (already)' : 'Crop');
  }

  function render() {
    queue.innerHTML = '';
    if (cropBar) cropBar.hidden = !chosen.length || !CT;
    chosen.forEach(function (f) {
      var li = document.createElement('li');
      li.innerHTML = '<span class="th"></span><span class="fn"></span><input class="ti" type="text" placeholder="Title">' +
                     '<button type="button" class="link cb">Crop</button><span class="st">ready</span>';
      li.querySelector('.fn').textContent = f.name + ' (' + (f.size / 1048576).toFixed(1) + ' MB)';
      f._ti = li.querySelector('.ti');
      if (f._title === undefined) f._title = f.name.replace(/\.[^.]+$/, '').replace(/[\s_\-]+/g, ' ').trim();
      f._ti.value = f._title;
      f._ti.addEventListener('input', function () { f._title = f._ti.value; });
      f._th = li.querySelector('.th');
      f._cb = li.querySelector('.cb');
      f._li = li;
      if (!CT) { f._cb.remove(); f._th.remove(); }
      else {
        if (!f._url) {
          f._url = URL.createObjectURL(f);
          var im = new Image();
          im.onload = function () { f._W = im.naturalWidth; f._H = im.naturalHeight; autoCrop(f); thumb(f); };
          im.src = f._url;
        }
        thumb(f);
        f._cb.addEventListener('click', function () {
          CT.open({ src: f._url, ratio: f._ratio, crop: f._crop, angle: f._angle }).then(function (v) {
            if (!v) return;
            f._ratio = v.crop ? v.ratio : ''; f._crop = v.crop; f._angle = v.angle || 0; f._manual = true; thumb(f);
          });
        });
      }
      queue.appendChild(li);
    });
  }
  function applyAll() { chosen.forEach(function (f) { autoCrop(f); thumb(f); }); }
  if (cropAll) {
    cropAll.value = sectionRatio();
    cropAll.addEventListener('change', applyAll);
    form.section_id.addEventListener('change', function () { cropAll.value = sectionRatio(); applyAll(); });
  }
  // file name order, numbers compared as numbers (IMG_2 before IMG_10)
  var collator = window.Intl && Intl.Collator ? new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' }) : null;
  function byName(a, b) { return collator ? collator.compare(a.name, b.name) : (a.name < b.name ? -1 : a.name > b.name ? 1 : 0); }
  function add(list) {
    for (var i = 0; i < list.length; i++) {
      if (/^image\//.test(list[i].type) || /\.(jpe?g|png|gif|webp)$/i.test(list[i].name)) chosen.push(list[i]);
    }
    chosen.sort(byName);
    render();
  }

  input.addEventListener('change', function () { add(input.files); input.value = ''; });
  ['dragenter', 'dragover'].forEach(function (ev) {
    drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); });
  });
  ['dragleave', 'drop'].forEach(function (ev) {
    drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); });
  });
  drop.addEventListener('drop', function (e) { add(e.dataTransfer.files); });

  function send(f) {
    var fd = new FormData(form);
    fd.delete('files[]');
    fd.append('files[]', f);
    fd.set('title', f._ti ? f._ti.value : '');
    if (CT && f._W) { fd.set('crop', CT.cropString(f._crop)); fd.set('crop_ratio', f._crop ? f._ratio : ''); fd.set('angle', f._crop ? (f._angle || 0) : 0); }
    f._li.className = '';
    f._li.lastChild.textContent = 'uploading…';
    return fetch(window.UPLOAD_URL, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var r = (j.results || [])[0] || { ok: false, error: 'No response' };
        f._li.className = r.ok ? 'ok' : 'err';
        f._li.lastChild.textContent = r.ok ? 'done' : r.error;
        return r.ok;
      })
      .catch(function () { f._li.className = 'err'; f._li.lastChild.textContent = 'failed (network or server error)'; return false; });
  }

  form.addEventListener('submit', function (e) {
    if (!window.fetch || !window.FormData) return;           // old browser: normal form post
    if (!chosen.length) { e.preventDefault(); alert('Choose at least one image.'); return; }
    e.preventDefault();
    go.disabled = true; go.textContent = 'Uploading…';
    // sent last name first: the site shows the newest piece first, so the gallery ends up in file name order
    var okCount = 0, i = 0, list = chosen.slice().sort(byName).reverse();
    (function next() {
      if (i >= list.length) {
        go.disabled = false; go.textContent = 'Upload more';
        chosen = list.filter(function (f) { return f._li.className === 'err'; }).sort(byName);   // keep only failures
        if (okCount) {
          var a = document.createElement('p');
          a.innerHTML = okCount + ' uploaded. <a href="' + window.ITEMS_URL + '?section=' + form.section_id.value + '">View in Artwork →</a>';
          queue.parentNode.insertBefore(a, queue.nextSibling);
        }
        return;
      }
      send(list[i++]).then(function (ok) { if (ok) okCount++; next(); });
    })();
  });
})();
