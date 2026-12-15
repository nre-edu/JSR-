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

// "Before you read" notice on paper pages, shown once per browser and track.
(function () {
  var dlg = document.getElementById('ack');
  if (!dlg || typeof dlg.showModal !== 'function') return;
  var key = 'jsr_ack_' + (dlg.dataset.track === 'idea' ? 'idea' : 'rejected');
  try { if (localStorage.getItem(key) === '1') return; } catch (e) {}
  var box = document.getElementById('ackCheck'), ok = document.getElementById('ackOk');
  box.addEventListener('change', function () { ok.disabled = !box.checked; });
  ok.addEventListener('click', function () {
    try { localStorage.setItem(key, '1'); } catch (e) {}
    dlg.close();
  });
  var acked = false;
  ok.addEventListener('click', function () { acked = true; });
  dlg.addEventListener('cancel', function (e) { e.preventDefault(); }); // Esc does not skip it
  dlg.addEventListener('close', function () { if (!acked) dlg.showModal(); }); // nor does a second Esc
  dlg.showModal();
})();

// Submission form: show the fields of the chosen track, and live word counts.
(function () {
  var form = document.getElementById('sf');
  if (!form) return;
  function apply() {
    var r = form.querySelector('input[name="track"]:checked');
    var track = r ? r.value : 'rejected';
    form.dataset.track = track;
    form.querySelectorAll('[data-show]').forEach(function (el) {
      var on = el.dataset.show === track;
      el.hidden = !on;
      // hidden fields are not sent, so the server never stores the other track's text
      el.querySelectorAll('input,select,textarea').forEach(function (i) { i.disabled = !on; });
    });
  }
  form.querySelectorAll('input[name="track"]').forEach(function (r) { r.addEventListener('change', apply); });
  apply();
  form.querySelectorAll('textarea[data-words]').forEach(function (ta) {
    var out = ta.parentNode.querySelector('output.wc');
    var lim = ta.dataset.words.split('-').map(Number);
    function count() {
      var n = ta.value.trim() ? ta.value.trim().split(/\s+/).length : 0;
      if (out) { out.textContent = '(' + n + ')'; out.classList.toggle('bad', n > 0 && (n < lim[0] || n > lim[1])); }
    }
    ta.addEventListener('input', count);
    count();
  });
  var errs = document.getElementById('formErrors');
  if (errs) errs.focus();
})();
