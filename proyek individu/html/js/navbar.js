(() => {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    const topbar = document.getElementById('site-topbar');
    const mobileToggleBtn = document.getElementById('nav-mobile-toggle');
    const navCollapse = document.getElementById('site-nav-collapse');
    const backdrop = document.getElementById('mega-menu-backdrop');
    const megaTriggers = Array.from(document.querySelectorAll('.nav-mega-trigger[data-mega-trigger]'));
    const megaPanels = Array.from(document.querySelectorAll('.mega-menu-panel'));

    let activeMegaKey = null;

    function isMobileViewport() {
      return window.matchMedia('(max-width: 959px)').matches;
    }

    function closeAllMegaMenus() {
      activeMegaKey = null;
      megaTriggers.forEach((btn) => {
        btn.classList.remove('is-open');
        btn.setAttribute('aria-expanded', 'false');
      });
      megaPanels.forEach((panel) => {
        panel.classList.remove('is-open');
      });
      if (backdrop && (!navCollapse || !navCollapse.classList.contains('is-mobile-open'))) {
        backdrop.classList.remove('is-active');
      }
    }

    function openMegaMenu(key) {
      activeMegaKey = key;
      megaTriggers.forEach((btn) => {
        const isTarget = btn.getAttribute('data-mega-trigger') === key;
        btn.classList.toggle('is-open', isTarget);
        btn.setAttribute('aria-expanded', isTarget ? 'true' : 'false');
      });

      megaPanels.forEach((panel) => {
        const isTarget = panel.id === `mega-panel-${key}`;
        panel.classList.toggle('is-open', isTarget);
      });

      if (backdrop) {
        backdrop.classList.add('is-active');
      }
    }

    function toggleMegaMenu(key) {
      if (activeMegaKey === key) {
        closeAllMegaMenus();
      } else {
        openMegaMenu(key);
      }
    }

    function closeMobileDrawer() {
      if (!mobileToggleBtn || !navCollapse) return;
      mobileToggleBtn.setAttribute('aria-expanded', 'false');
      navCollapse.classList.remove('is-mobile-open');
      if (backdrop && !activeMegaKey) {
        backdrop.classList.remove('is-active');
      }
    }

    function toggleMobileDrawer() {
      if (!mobileToggleBtn || !navCollapse) return;
      const isOpen = navCollapse.classList.contains('is-mobile-open');
      if (isOpen) {
        closeAllMegaMenus();
        closeMobileDrawer();
      } else {
        mobileToggleBtn.setAttribute('aria-expanded', 'true');
        navCollapse.classList.add('is-mobile-open');
        if (backdrop) {
          backdrop.classList.add('is-active');
        }
      }
    }

    // 1. Trigger Klik pada Tombol Mega-Menu Dropdown
    megaTriggers.forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        const key = btn.getAttribute('data-mega-trigger');
        if (key) {
          toggleMegaMenu(key);
        }
      });
    });

    // 2. Trigger Tombol Hamburger pada Layar Mobile/Tablet
    if (mobileToggleBtn) {
      mobileToggleBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        toggleMobileDrawer();
      });
    }

    // 3. Klik pada Item di Dalam Mega-Menu -> Tutup Dropdown & Aktifkan Filter Berita Bila Ada
    document.querySelectorAll('.mega-menu-item, .mega-spotlight-card').forEach((link) => {
      link.addEventListener('click', () => {
        const filterKey = link.getAttribute('data-mega-news-filter');
        if (filterKey) {
          const targetPill = document.querySelector(`.news-filter-pill[data-news-filter="${filterKey}"]`);
          if (targetPill) {
            targetPill.click();
          }
        }
        closeAllMegaMenus();
        closeMobileDrawer();
      });
    });

    // 4. Klik pada Link Navigasi Biasa di Mobile -> Tutup Drawer
    document.querySelectorAll('.site-nav-list > li > a.nav-item-link').forEach((link) => {
      link.addEventListener('click', () => {
        closeAllMegaMenus();
        closeMobileDrawer();
      });
    });

    // 5. Klik di Luar Navbar / Backdrop -> Tutup Mega-Menu & Drawer
    if (backdrop) {
      backdrop.addEventListener('click', () => {
        closeAllMegaMenus();
        closeMobileDrawer();
      });
    }

    document.addEventListener('click', (e) => {
      if (topbar && !topbar.contains(e.target)) {
        closeAllMegaMenus();
        closeMobileDrawer();
      }
    });

    // 6. Tekan Tombol Escape -> Tutup Mega-Menu & Kembalikan Fokus ke Trigger
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        if (activeMegaKey) {
          const currentTrigger = document.querySelector(`.nav-mega-trigger[data-mega-trigger="${activeMegaKey}"]`);
          closeAllMegaMenus();
          if (currentTrigger) {
            currentTrigger.focus();
          }
        }
        if (navCollapse && navCollapse.classList.contains('is-mobile-open')) {
          closeMobileDrawer();
          if (mobileToggleBtn) {
            mobileToggleBtn.focus();
          }
        }
      }
    });

    // 7. Reset State Drawer saat Ukuran Layar Berubah ke Desktop
    window.addEventListener('resize', () => {
      if (!isMobileViewport() && navCollapse && navCollapse.classList.contains('is-mobile-open')) {
        closeMobileDrawer();
      }
    });

    // 8. Aktifkan Filter Berita Otomatis jika Dibuka dari Mega-Menu Halaman Lain (?filter=banjir|logistik|medis)
    const params = new URLSearchParams(window.location.search);
    const urlFilter = (params.get('filter') || '').trim();
    if (urlFilter) {
      const targetPill = Array.from(document.querySelectorAll('.news-filter-pill'))
        .find((pill) => pill.getAttribute('data-news-filter') === urlFilter);
      if (targetPill) {
        setTimeout(() => {
          targetPill.click();
        }, 120);
      }
    }
  });
})();
