(function () {
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.jsdwrh-copy');
    if (!btn) return;
    var id = btn.getAttribute('data-copy');
    var el = document.getElementById(id);
    if (!el) return;
    var text = el.textContent;
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text);
    }
    btn.textContent = 'Copied';
  });

  var hash = window.location.hash;
  if (hash) {
    var target = document.querySelector(hash);
    if (target && target.tagName === 'DETAILS') {
      target.open = true;
    }
  }
})();
