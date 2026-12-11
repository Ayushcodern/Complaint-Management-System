// Complaint Management System — small UI helpers (no framework needed).
// 1. Copy a tracking code to the clipboard (buttons with data-copy).
// 2. Fade success/error messages away after a few seconds.
// 3. Highlight the active navigation link in the sticky header.
(function () {
  var currentPath = window.location.pathname.split('/').pop() || 'index.php';
  document.querySelectorAll('header.top a:not(.brand)').forEach(function (link) {
    var href = (link.getAttribute('href') || '').split('?')[0].split('/').pop();
    if (href && href === currentPath) {
      link.classList.add('nav-active');
    }
  });

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy]');
    if (!btn) return;
    var text = btn.getAttribute('data-copy');
    function done() {
      var old = btn.textContent;
      btn.textContent = 'Copied \u2713';
      btn.classList.add('copied');
      setTimeout(function () { btn.textContent = old; btn.classList.remove('copied'); }, 2000);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, function () { fallback(); });
    } else { fallback(); }
    function fallback() {
      var ta = document.createElement('textarea');
      ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); done(); } catch (err) {}
      document.body.removeChild(ta);
    }
  });

  document.querySelectorAll('.success, .error').forEach(function (msg) {
    setTimeout(function () {
      msg.style.transition = 'opacity .5s ease';
      msg.style.opacity = '0';
      setTimeout(function () { msg.remove(); }, 500);
    }, 6000);
  });
})();
