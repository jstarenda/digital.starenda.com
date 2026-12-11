// Page transitions helper (the animation itself is CSS, see "page transitions" in site.css).
(function () {
  var html = document.documentElement;
  html.classList.add('js');

  // Banner / home photos fade in once loaded instead of popping in.
  function shown(e) {
    var t = e.target;
    if (t.tagName === 'IMG' && (t.classList.contains('hero-img') || (t.parentNode && t.parentNode.classList && t.parentNode.classList.contains('banner')))) t.classList.add('ok');
  }
  document.addEventListener('load', shown, true);
  document.addEventListener('error', shown, true);
  addEventListener('load', function () {
    document.querySelectorAll('.banner img, .hero-img').forEach(function (i) { i.classList.add('ok'); });
  });
  addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.banner img, .hero-img').forEach(function (i) { if (i.complete) i.classList.add('ok'); });
  });

  // Far down a page the photo and header are off screen: use a plain cross-fade there.
  function flat() { html.classList.toggle('vt-flat', scrollY > innerHeight * 0.5); }
  addEventListener('pageswap', flat);
  addEventListener('pagereveal', flat);
})();
