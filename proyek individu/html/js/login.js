(() => {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    const splitCard = document.getElementById('login-split-card');
    const tabLogin = document.getElementById('tab-btn-login');
    const tabRegister = document.getElementById('tab-btn-register');
    const formLogin = document.getElementById('login-form-page');
    const formRegister = document.getElementById('register-form-page');
    const headingTitle = document.getElementById('auth-heading-title');
    const headingSub = document.getElementById('auth-heading-subtitle');
    const notifBanner = document.getElementById('auth-notification-banner');

    const btnGotoRegister = document.getElementById('btn-goto-register');
    const btnGotoLogin = document.getElementById('btn-goto-login');
    const linkForgot = document.getElementById('link-forgot-password');

    const btnLoginGoogle = document.getElementById('btn-login-google');
    const btnRegisterGoogle = document.getElementById('btn-register-google');
    const googleOverlay = document.getElementById('google-window-overlay');
    const btnCloseGoogle = document.getElementById('btn-close-google-window');
    const googleListContainer = document.getElementById('google-device-accounts-list');
    const btnUseAnother = document.getElementById('btn-use-another-account');
    const formAddGoogle = document.getElementById('google-add-device-form');
    const btnCancelAddGoogle = document.getElementById('btn-cancel-add-google');

    const submitOverlay = document.getElementById('auth-submit-overlay');
    const overlayStatusText = document.getElementById('overlay-status-text');

    // =========================================================================
    // 1. AUTO-CAROUSEL PANEL KIRI (3 SLIDE + PAGINATION DOTS INTERAKTIF)
    // =========================================================================
    const slides = Array.from(document.querySelectorAll('.showcase-slide'));
    const dots = Array.from(document.querySelectorAll('.carousel-dot[data-carousel-target]'));
    const showcasePanel = document.querySelector('.login-showcase-panel');
    let activeSlideIdx = 0;
    let carouselTimer = null;

    function goToSlide(targetIdx) {
      if (slides.length === 0) return;
      const nextIdx = (targetIdx + slides.length) % slides.length;
      if (nextIdx === activeSlideIdx) return;

      const prevSlide = slides[activeSlideIdx];
      const nextSlide = slides[nextIdx];

      if (prevSlide) {
        prevSlide.classList.remove('is-active');
        prevSlide.classList.add('is-exiting-left');
        prevSlide.setAttribute('aria-hidden', 'true');
        setTimeout(() => {
          prevSlide.classList.remove('is-exiting-left');
        }, 560);
      }

      if (nextSlide) {
        nextSlide.classList.remove('is-exiting-left');
        nextSlide.classList.add('is-active');
        nextSlide.setAttribute('aria-hidden', 'false');
      }

      dots.forEach((dot, idx) => {
        const isCurrent = idx === nextIdx;
        dot.classList.toggle('is-active', isCurrent);
        dot.setAttribute('aria-selected', isCurrent ? 'true' : 'false');
      });

      activeSlideIdx = nextIdx;
    }

    function startCarouselAutoPlay() {
      stopCarouselAutoPlay();
      carouselTimer = setInterval(() => {
        if (document.visibilityState === 'visible') {
          goToSlide(activeSlideIdx + 1);
        }
      }, 4200);
    }

    function stopCarouselAutoPlay() {
      if (carouselTimer) {
        clearInterval(carouselTimer);
        carouselTimer = null;
      }
    }

    dots.forEach((dot) => {
      dot.addEventListener('click', () => {
        const idx = parseInt(dot.getAttribute('data-carousel-target') || '0', 10);
        goToSlide(idx);
        startCarouselAutoPlay();
      });
    });

    if (showcasePanel) {
      showcasePanel.addEventListener('mouseenter', stopCarouselAutoPlay);
      showcasePanel.addEventListener('mouseleave', startCarouselAutoPlay);
    }

    startCarouselAutoPlay();

    // =========================================================================
    // 2. SINKRONISASI FLOATING LABEL (TERMASUK AUTOFILL BROWSER)
    // =========================================================================
    const floatingInputs = Array.from(document.querySelectorAll('.floating-field .form-input-control'));

    function syncFloatingFieldState(inputEl) {
      const fieldWrap = inputEl.closest('.floating-field');
      if (!fieldWrap) return;
      const hasVal = String(inputEl.value || '').trim().length > 0;
      fieldWrap.classList.toggle('has-value', hasVal);
    }

    function syncAllFloatingFields() {
      floatingInputs.forEach(syncFloatingFieldState);
    }

    floatingInputs.forEach((inputEl) => {
      inputEl.addEventListener('input', () => syncFloatingFieldState(inputEl));
      inputEl.addEventListener('change', () => syncFloatingFieldState(inputEl));
      inputEl.addEventListener('blur', () => syncFloatingFieldState(inputEl));
    });

    syncAllFloatingFields();
    setTimeout(syncAllFloatingFields, 250);

    // =========================================================================
    // 3. EXPANDING CIRCLE SUBMIT OVERLAY ANIMATION
    // =========================================================================
    function openSubmitOverlay(triggerBtn, statusMsg = 'Memverifikasi...') {
      if (!submitOverlay || !splitCard) return;

      if (triggerBtn) {
        const cardRect = splitCard.getBoundingClientRect();
        const btnRect = triggerBtn.getBoundingClientRect();
        const originX = Math.round(btnRect.left - cardRect.left + btnRect.width / 2);
        const originY = Math.round(btnRect.top - cardRect.top + btnRect.height / 2);
        submitOverlay.style.setProperty('--origin-x', `${originX}px`);
        submitOverlay.style.setProperty('--origin-y', `${originY}px`);
      } else {
        submitOverlay.style.setProperty('--origin-x', '75%');
        submitOverlay.style.setProperty('--origin-y', '72%');
      }

      if (overlayStatusText) {
        overlayStatusText.textContent = statusMsg;
      }

      submitOverlay.classList.remove('is-confirmed');
      submitOverlay.classList.add('is-active');
      submitOverlay.setAttribute('aria-hidden', 'false');
    }

    function confirmSubmitOverlay(confirmedMsg = 'Terverifikasi!') {
      if (!submitOverlay) return;
      if (overlayStatusText) {
        overlayStatusText.textContent = confirmedMsg;
      }
      submitOverlay.classList.add('is-confirmed');
    }

    function closeSubmitOverlay() {
      if (!submitOverlay) return;
      submitOverlay.classList.remove('is-active', 'is-confirmed');
      submitOverlay.setAttribute('aria-hidden', 'true');
    }

    // =========================================================================
    // 4. GOOGLE OAUTH & DEVICE ACCOUNT CHOOSER
    // =========================================================================
    const DEVICE_GOOGLE_STORAGE_KEY = 'device_google_accounts_v2';
    const DEFAULT_DEVICE_GOOGLE_ACCOUNTS = [
      {
        name: 'saii god321',
        email: 'user@example.com',
        avatarCls: 'google-avatar-orange',
        avatarImg: ''
      },
      {
        name: 'renn hytam wak',
        email: 'user2@example.com',
        avatarCls: 'google-avatar-slate',
        avatarImg: 'img/avatars/ajiryanhikmahakbar.png'
      },
      {
        name: 'sho Mekdi',
        email: 'user3@example.com',
        avatarCls: 'google-avatar-dark',
        avatarImg: ''
      },
      {
        name: 'Aji Ryan Hikmah Albar',
        email: 'user4@example.com',
        avatarCls: 'google-avatar-blue',
        avatarImg: 'img/avatars/ajryhial.png'
      },
      {
        name: 'toriko naomi',
        email: 'user5@example.com',
        avatarCls: 'google-avatar-pink',
        avatarImg: ''
      },
      {
        name: 'irzan amba',
        email: 'user6@example.com',
        avatarCls: 'google-avatar-blue',
        avatarImg: ''
      }
    ];

    let isServerOAuthEnabled = true;

    fetch('../api/google_oauth.php?action=config', {
      method: 'GET',
      headers: { 'Accept': 'application/json' },
      credentials: 'same-origin'
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((cfg) => {
        if (cfg && typeof cfg.oauth_active === 'boolean') {
          isServerOAuthEnabled = cfg.oauth_active;
        }
      })
      .catch(() => {
        isServerOAuthEnabled = false;
      });

    function handleGoogleOAuthPayload(data) {
      if (!data || data.type !== 'GOOGLE_OAUTH_RESULT') return;
      if (data.success && data.user) {
        const u = data.user;
        saveDeviceGoogleAccount(u.nama_lengkap || u.nama, u.email, u.foto_profil || '');
        openSubmitOverlay(btnLoginGoogle, 'Menghubungkan Akun Google...');
        setTimeout(() => {
          confirmSubmitOverlay('Terverifikasi!');
          setTimeout(() => {
            persistClientSessionAndRedirect(u);
          }, 550);
        }, 250);
      } else if (data.message) {
        closeSubmitOverlay();
        showAuthNotification(data.message, 'error');
      }
    }

    if ('BroadcastChannel' in window) {
      const oauthChannel = new BroadcastChannel('donasi_google_oauth_channel');
      oauthChannel.addEventListener('message', (event) => {
        handleGoogleOAuthPayload(event.data);
      });
    }

    window.addEventListener('message', (event) => {
      if (event.origin !== window.location.origin) return;
      handleGoogleOAuthPayload(event.data);
    });

    function isAllowedAvatarSource(src) {
      if (typeof src !== 'string' || !src.trim()) return false;
      const clean = src.trim();
      return clean.startsWith('img/avatars/') || clean.startsWith('https://');
    }

    function getGoogleAvatarAutoUrl(email) {
      return `https://unavatar.io/google/${encodeURIComponent(email.trim().toLowerCase())}?fallback=false`;
    }

    function getRecordedDeviceGoogleAccounts() {
      let accounts = [];
      try {
        localStorage.removeItem('device_google_accounts_v1');
        const raw = localStorage.getItem(DEVICE_GOOGLE_STORAGE_KEY);
        const parsed = raw ? JSON.parse(raw) : null;
        if (Array.isArray(parsed) && parsed.length > 0) {
          accounts = parsed;
        } else {
          accounts = DEFAULT_DEVICE_GOOGLE_ACCOUNTS.slice();
          localStorage.setItem(DEVICE_GOOGLE_STORAGE_KEY, JSON.stringify(accounts));
        }
      } catch (e) {
        accounts = DEFAULT_DEVICE_GOOGLE_ACCOUNTS.slice();
      }
      return accounts;
    }

    function saveDeviceGoogleAccount(name, email, avatarImg) {
      const cleanEmail = email.trim().toLowerCase();
      const cleanName = (name || '').trim() || cleanEmail.split('@')[0];
      const cleanAvatar = isAllowedAvatarSource(avatarImg) ? avatarImg.trim() : '';
      const list = getRecordedDeviceGoogleAccounts();
      const existingIdx = list.findIndex((item) => item.email.toLowerCase() === cleanEmail);

      if (existingIdx >= 0) {
        list[existingIdx].name = cleanName;
        if (cleanAvatar) {
          list[existingIdx].avatarImg = cleanAvatar;
        }
      } else {
        list.unshift({
          name: cleanName,
          email: cleanEmail,
          avatarCls: 'google-avatar-emerald',
          avatarImg: cleanAvatar
        });
      }

      try {
        localStorage.setItem(DEVICE_GOOGLE_STORAGE_KEY, JSON.stringify(list));
      } catch (e) {
        // Abaikan bila localStorage penuh
      }
    }

    function renderDeviceGoogleAccounts() {
      if (!googleListContainer) return;
      googleListContainer.replaceChildren();
      const accounts = getRecordedDeviceGoogleAccounts();

      accounts.forEach((acc) => {
        const itemBtn = document.createElement('button');
        itemBtn.type = 'button';
        itemBtn.className = 'google-acc-item-exact google-acc-item-btn';

        const avatarDiv = document.createElement('div');
        avatarDiv.className = `google-acc-avatar-exact ${acc.avatarCls || 'google-avatar-emerald'}`;
        const fallbackLetter = (acc.name || acc.email || 'g').trim().charAt(0).toLowerCase();

        const resolvedImgSrc = isAllowedAvatarSource(acc.avatarImg)
          ? acc.avatarImg.trim()
          : getGoogleAvatarAutoUrl(acc.email);

        const img = document.createElement('img');
        img.src = resolvedImgSrc;
        img.alt = '';
        img.referrerPolicy = 'no-referrer';
        img.addEventListener('error', () => {
          avatarDiv.textContent = fallbackLetter;
        });
        avatarDiv.appendChild(img);

        const textCol = document.createElement('div');
        textCol.className = 'google-acc-text-col';

        const nameDiv = document.createElement('div');
        nameDiv.className = 'google-acc-name-exact';
        nameDiv.textContent = acc.name;

        const emailDiv = document.createElement('div');
        emailDiv.className = 'google-acc-email-exact';
        emailDiv.textContent = acc.email;

        textCol.append(nameDiv, emailDiv);
        itemBtn.append(avatarDiv, textCol);

        itemBtn.addEventListener('click', () => {
          const finalAvatar = isAllowedAvatarSource(acc.avatarImg)
            ? acc.avatarImg.trim()
            : getGoogleAvatarAutoUrl(acc.email);
          authenticateWithGoogleAccount(acc.name, acc.email, finalAvatar);
        });

        googleListContainer.appendChild(itemBtn);
      });
    }

    function showAuthNotification(message, type = 'error') {
      if (!notifBanner) return;
      notifBanner.className = `auth-banner ${type === 'success' ? 'banner-success' : 'banner-error'}`;
      notifBanner.textContent = String(message || '');
    }

    function hideAuthNotification() {
      if (!notifBanner) return;
      notifBanner.className = 'auth-banner is-hidden';
      notifBanner.textContent = '';
    }

    function switchAuthTab(mode) {
      hideAuthNotification();
      if (mode === 'register') {
        tabRegister.classList.add('active');
        tabRegister.setAttribute('aria-selected', 'true');
        tabLogin.classList.remove('active');
        tabLogin.setAttribute('aria-selected', 'false');
        formRegister.classList.remove('is-hidden');
        formLogin.classList.add('is-hidden');
        headingTitle.textContent = 'Daftar Akun Donatur';
        headingSub.textContent = 'Buat akun donatur baru untuk mengajukan dan memantau riwayat bantuan Anda.';
      } else {
        tabLogin.classList.add('active');
        tabLogin.setAttribute('aria-selected', 'true');
        tabRegister.classList.remove('active');
        tabRegister.setAttribute('aria-selected', 'false');
        formLogin.classList.remove('is-hidden');
        formRegister.classList.add('is-hidden');
        headingTitle.textContent = 'Masuk ke Akun';
        headingSub.textContent = 'Gunakan akun terdaftar untuk mulai berdonasi atau mengelola posko.';
      }
      syncAllFloatingFields();
    }

    if (tabLogin) tabLogin.addEventListener('click', () => switchAuthTab('login'));
    if (tabRegister) tabRegister.addEventListener('click', () => switchAuthTab('register'));
    if (btnGotoRegister) btnGotoRegister.addEventListener('click', () => switchAuthTab('register'));
    if (btnGotoLogin) btnGotoLogin.addEventListener('click', () => switchAuthTab('login'));

    if (linkForgot) {
      linkForgot.addEventListener('click', (e) => {
        e.preventDefault();
        showAuthNotification('Hubungi petugas posko resmi untuk bantuan pengaturan ulang kata sandi akun Anda.', 'success');
      });
    }

    // Toggle Ikon Mata di Dalam Kotak Kata Sandi
    function bindPasswordToggle(btnId, inputId, labelShow, labelHide) {
      const btn = document.getElementById(btnId);
      const input = document.getElementById(inputId);
      if (!btn || !input) return;
      btn.addEventListener('click', () => {
        const isShowing = input.type === 'text';
        input.type = isShowing ? 'password' : 'text';
        btn.setAttribute('aria-pressed', isShowing ? 'false' : 'true');
        btn.setAttribute('aria-label', isShowing ? labelShow : labelHide);
        btn.setAttribute('title', isShowing ? labelShow : labelHide);
      });
    }

    bindPasswordToggle('toggle-login-password', 'login-password', 'Tampilkan kata sandi login', 'Sembunyikan kata sandi login');
    bindPasswordToggle('toggle-reg-password', 'reg-password', 'Tampilkan kata sandi pendaftaran', 'Sembunyikan kata sandi pendaftaran');

    function openGoogleSignIn() {
      hideAuthNotification();

      if (isServerOAuthEnabled) {
        const width = 500;
        const height = 640;
        const left = Math.max(0, Math.round(window.screenX + (window.outerWidth - width) / 2));
        const top = Math.max(0, Math.round(window.screenY + (window.outerHeight - height) / 2));
        const popup = window.open(
          '../api/google_oauth.php?action=start',
          'google_oauth_account_chooser',
          `width=${width},height=${height},left=${left},top=${top},resizable=yes,scrollbars=yes`
        );
        if (popup) {
          popup.focus();
          return;
        }
      }

      renderDeviceGoogleAccounts();
      if (formAddGoogle) formAddGoogle.classList.add('is-hidden');
      if (googleOverlay) {
        googleOverlay.classList.add('is-open');
        const firstAccBtn = googleListContainer ? googleListContainer.querySelector('button') : null;
        if (firstAccBtn) firstAccBtn.focus();
      }
    }

    function closeGoogleDeviceChooser() {
      if (googleOverlay) googleOverlay.classList.remove('is-open');
      if (formAddGoogle) formAddGoogle.classList.add('is-hidden');
    }

    if (btnLoginGoogle) btnLoginGoogle.addEventListener('click', openGoogleSignIn);
    if (btnRegisterGoogle) btnRegisterGoogle.addEventListener('click', openGoogleSignIn);
    if (btnCloseGoogle) btnCloseGoogle.addEventListener('click', closeGoogleDeviceChooser);

    window.addEventListener('click', (e) => {
      if (e.target === googleOverlay) closeGoogleDeviceChooser();
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && googleOverlay && googleOverlay.classList.contains('is-open')) {
        closeGoogleDeviceChooser();
      }
    });

    if (btnUseAnother && formAddGoogle) {
      btnUseAnother.addEventListener('click', () => {
        formAddGoogle.classList.toggle('is-hidden');
        const nameInput = document.getElementById('google-new-name');
        if (!formAddGoogle.classList.contains('is-hidden') && nameInput) {
          nameInput.focus();
        }
      });
    }

    if (btnCancelAddGoogle && formAddGoogle) {
      btnCancelAddGoogle.addEventListener('click', () => {
        formAddGoogle.reset();
        formAddGoogle.classList.add('is-hidden');
      });
    }

    if (formAddGoogle) {
      formAddGoogle.addEventListener('submit', (e) => {
        e.preventDefault();
        const newName = document.getElementById('google-new-name').value.trim();
        const newEmail = document.getElementById('google-new-email').value.trim().toLowerCase();
        if (!newName || !newEmail) return;

        const autoAvatar = getGoogleAvatarAutoUrl(newEmail);
        saveDeviceGoogleAccount(newName, newEmail, autoAvatar);
        formAddGoogle.reset();
        authenticateWithGoogleAccount(newName, newEmail, autoAvatar);
      });
    }

    // Baca parameter URL (?mode=register, ?error=..., ?logout=1, ?redirect=...)
    const urlParams = new URLSearchParams(window.location.search);
    const errorParam = urlParams.get('error') || '';
    const logoutParam = urlParams.get('logout') || '';
    const modeParam = urlParams.get('mode') || '';
    const rawRedirect = urlParams.get('redirect') || '';

    if (modeParam === 'register') {
      switchAuthTab('register');
    }

    if (errorParam === 'unauthenticated' || errorParam === 'unauthorized') {
      showAuthNotification('Autentikasi diperlukan: Silakan masuk terlebih dahulu untuk mengakses halaman tersebut.', 'error');
    } else if (errorParam === 'forbidden') {
      showAuthNotification('Akses Ditolak (403 Forbidden): Akun Anda tidak memiliki izin untuk mengakses halaman Administrator.', 'error');
    } else if (logoutParam === '1') {
      sessionStorage.clear();
      localStorage.removeItem('isLoggedIn');
      localStorage.removeItem('userRole');
      localStorage.removeItem('userName');
      localStorage.removeItem('userEmail');
      localStorage.removeItem('userAvatar');
      showAuthNotification('Anda telah berhasil keluar (logout) dan sesi telah diakhiri.', 'success');
    }

    function getSafeRedirectUrl(defaultUrl, role) {
      if (role === 'admin') {
        return 'admin.html';
      }
      const allowedTargets = ['donasi.html', 'dashboard.html'];
      if (rawRedirect && allowedTargets.includes(rawRedirect)) {
        return rawRedirect;
      }
      return defaultUrl;
    }

    function persistClientSessionAndRedirect(user) {
      const role = user.role || 'donatur';
      sessionStorage.setItem('userRole', role);
      localStorage.setItem('isLoggedIn', 'true');
      localStorage.setItem('userRole', role);
      localStorage.setItem('userName', user.nama_lengkap || user.nama || '');
      localStorage.setItem('userEmail', user.email || '');
      if (user.foto_profil) {
        localStorage.setItem('userAvatar', user.foto_profil);
      } else {
        localStorage.removeItem('userAvatar');
      }

      const target = getSafeRedirectUrl(user.redirect_url || (role === 'admin' ? 'admin.html' : 'donasi.html'), role);
      window.location.href = target;
    }

    async function authenticateWithGoogleAccount(namaLengkap, email, fotoProfil) {
      closeGoogleDeviceChooser();
      openSubmitOverlay(btnLoginGoogle, 'Memverifikasi Akun Google...');
      const startTime = Date.now();

      try {
        const response = await fetch('../api/auth.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          credentials: 'same-origin',
          body: JSON.stringify({
            action: 'google_auth',
            nama_lengkap: namaLengkap,
            email: email,
            foto_profil: fotoProfil || ''
          })
        });

        const resData = await response.json();
        const elapsed = Date.now() - startTime;
        const minSpinDelay = Math.max(0, 620 - elapsed);

        if (response.ok && resData.status === 'success' && resData.user) {
          saveDeviceGoogleAccount(
            resData.user.nama_lengkap || namaLengkap,
            resData.user.email,
            resData.user.foto_profil || fotoProfil
          );
          setTimeout(() => {
            confirmSubmitOverlay('Terverifikasi!');
            setTimeout(() => {
              persistClientSessionAndRedirect({
                ...resData.user,
                redirect_url: resData.redirect_url || 'donasi.html'
              });
            }, 620);
          }, minSpinDelay);
          return;
        }

        setTimeout(() => {
          closeSubmitOverlay();
          showAuthNotification(resData.message || 'Gagal masuk menggunakan akun Google.', 'error');
        }, minSpinDelay);
      } catch (err) {
        closeSubmitOverlay();
        showAuthNotification('Gagal terhubung ke server autentikasi. Pastikan layanan Apache & MySQL aktif.', 'error');
      }
    }

    // =========================================================================
    // 5. PROSES SUBMIT LOGIN & REGISTER DENGAN EXPANDING OVERLAY
    // =========================================================================
    if (formLogin) {
      formLogin.addEventListener('submit', async (e) => {
        e.preventDefault();
        hideAuthNotification();

        const email = document.getElementById('login-email').value.trim();
        const password = document.getElementById('login-password').value;
        const submitBtn = document.getElementById('btn-submit-login');
        const submitText = document.getElementById('btn-submit-login-text');

        if (!email || !password) {
          showAuthNotification('Email dan kata sandi wajib diisi.', 'error');
          return;
        }

        submitBtn.disabled = true;
        submitText.textContent = 'Memverifikasi...';
        openSubmitOverlay(submitBtn, 'Memverifikasi...');
        const startTime = Date.now();

        try {
          const response = await fetch('../api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ action: 'login', email, password })
          });

          const resData = await response.json();
          const elapsed = Date.now() - startTime;
          const minSpinDelay = Math.max(0, 680 - elapsed);

          if (response.ok && resData.status === 'success' && resData.user) {
            setTimeout(() => {
              confirmSubmitOverlay('Terverifikasi!');
              setTimeout(() => {
                persistClientSessionAndRedirect({
                  ...resData.user,
                  redirect_url: resData.redirect_url
                });
              }, 650);
            }, minSpinDelay);
            return;
          }

          setTimeout(() => {
            closeSubmitOverlay();
            submitBtn.disabled = false;
            submitText.textContent = 'Masuk ke Akun';
            showAuthNotification(resData.message || 'Email atau kata sandi tidak valid.', 'error');
          }, minSpinDelay);
        } catch (err) {
          closeSubmitOverlay();
          submitBtn.disabled = false;
          submitText.textContent = 'Masuk ke Akun';
          showAuthNotification('Gagal terhubung ke server autentikasi. Pastikan layanan Apache & MySQL aktif.', 'error');
        }
      });
    }

    if (formRegister) {
      formRegister.addEventListener('submit', async (e) => {
        e.preventDefault();
        hideAuthNotification();

        const nama_lengkap = document.getElementById('reg-nama').value.trim();
        const email = document.getElementById('reg-email').value.trim();
        const password = document.getElementById('reg-password').value;
        const alamat = document.getElementById('reg-alamat').value.trim();
        const submitBtn = document.getElementById('btn-submit-register');
        const submitText = document.getElementById('btn-submit-register-text');

        if (nama_lengkap.length < 2) {
          showAuthNotification('Nama lengkap minimal 2 karakter.', 'error');
          return;
        }
        if (password.length < 8) {
          showAuthNotification('Kata sandi minimal 8 karakter.', 'error');
          return;
        }

        submitBtn.disabled = true;
        submitText.textContent = 'Mendaftarkan Akun...';
        openSubmitOverlay(submitBtn, 'Mendaftarkan Akun...');
        const startTime = Date.now();

        try {
          const response = await fetch('../api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({
              action: 'register',
              nama_lengkap,
              email,
              password,
              alamat
            })
          });

          const resData = await response.json();
          const elapsed = Date.now() - startTime;
          const minSpinDelay = Math.max(0, 680 - elapsed);

          if (response.status === 201 && resData.status === 'success') {
            setTimeout(() => {
              confirmSubmitOverlay('Akun Terdaftar!');
              setTimeout(() => {
                closeSubmitOverlay();
                submitBtn.disabled = false;
                submitText.textContent = 'Buat Akun Donatur';
                formRegister.reset();
                switchAuthTab('login');
                const loginEmailEl = document.getElementById('login-email');
                const loginPwEl = document.getElementById('login-password');
                if (loginEmailEl) {
                  loginEmailEl.value = email;
                  syncFloatingFieldState(loginEmailEl);
                }
                if (loginPwEl) {
                  loginPwEl.focus();
                }
                showAuthNotification(resData.message || 'Pendaftaran berhasil! Silakan masuk dengan kata sandi Anda.', 'success');
              }, 700);
            }, minSpinDelay);
            return;
          }

          setTimeout(() => {
            closeSubmitOverlay();
            submitBtn.disabled = false;
            submitText.textContent = 'Buat Akun Donatur';
            showAuthNotification(resData.message || 'Pendaftaran gagal. Periksa kembali isian Anda.', 'error');
          }, minSpinDelay);
        } catch (err) {
          closeSubmitOverlay();
          submitBtn.disabled = false;
          submitText.textContent = 'Buat Akun Donatur';
          showAuthNotification('Gagal terhubung ke server. Pastikan layanan Apache & MySQL aktif.', 'error');
        }
      });
    }
  });
})();
