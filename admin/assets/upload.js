/* Upload page: drag & drop, then sends images one at a time so large batches never hit the server's request limit. */
(function () {
  var form = document.getElementById('upform');
  var input = document.getElementById('files');
  var drop = document.getElementById('drop');
  var queue = document.getElementById('queue');
  var go = document.getElementById('go');
  var chosen = [];

  function render() {
    queue.innerHTML = '';
    chosen.forEach(function (f) {
      var li = document.createElement('li');
      li.innerHTML = '<span class="fn"></span><input class="ti" type="text" placeholder="Title"><span class="st">ready</span>';
      li.firstChild.textContent = f.name + ' (' + (f.size / 1048576).toFixed(1) + ' MB)';
      f._ti = li.querySelector('.ti');
      f._ti.value = f.name.replace(/\.[^.]+$/, '').replace(/[\s_\-]+/g, ' ').trim();
      f._li = li;
      queue.appendChild(li);
    });
  }
  function add(list) {
    for (var i = 0; i < list.length; i++) {
      if (/^image\//.test(list[i].type) || /\.(jpe?g|png|gif|webp)$/i.test(list[i].name)) chosen.push(list[i]);
    }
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
    var okCount = 0, i = 0, list = chosen.slice();
    (function next() {
      if (i >= list.length) {
        go.disabled = false; go.textContent = 'Upload more';
        chosen = list.filter(function (f) { return f._li.className === 'err'; });   // keep only failures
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
