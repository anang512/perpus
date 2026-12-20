<script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.17.1/browser/overlayscrollbars.browser.es6.min.js" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.min.js" crossorigin="anonymous"></script>
<script src="/assets/js/adminlte.js"></script>
 <script>
  (function () {
    const root = document.documentElement;
    const btn = document.getElementById('themeToggleBtn');
    const thumbIcon = document.getElementById('themeThumbIcon');

    function syncThumbIcon() {
      if (!thumbIcon) return;
      const isDark = root.getAttribute('data-bs-theme') === 'dark';
      thumbIcon.className = isDark
        ? 'bi bi-moon-stars-fill thumb-icon'
        : 'bi bi-sun-fill thumb-icon';
    }

    syncThumbIcon();

    btn?.addEventListener('click', function () {
      const next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-bs-theme', next);
      root.style.colorScheme = next;
      try { localStorage.setItem('lte-theme', next); } catch {}
      syncThumbIcon();
    });
  })();
</script>
<script>
  // Escape HTML untuk semua data dinamis yang disisipkan lewat innerHTML (anti-XSS)
  window.esc = function (v) {
    return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  };
</script>
