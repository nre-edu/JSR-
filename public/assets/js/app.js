// JSR · theme toggle (dark by default, choice saved). Language is in the URL, so no JS is needed for it.
(function () {
  var btn = document.getElementById('themeBtn');
  if (!btn) return;
  var root = document.documentElement;
  function label() {
    var dark = root.dataset.theme !== 'light';
    btn.textContent = dark ? btn.dataset.light : btn.dataset.dark;
    btn.setAttribute('aria-pressed', dark ? 'false' : 'true');
  }
  btn.addEventListener('click', function () {
    root.dataset.theme = root.dataset.theme === 'light' ? 'dark' : 'light';
    try { localStorage.setItem('jsr_theme', root.dataset.theme); } catch (e) {}
    label();
  });
  label();
})();
