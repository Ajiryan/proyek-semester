(() => {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    // 1. Sinkronisasi Status Login / Logout & Role dari Sesi Server (RBAC UI)
    const btnOpenLogin = document.querySelector('#btn-open-login');
    const navAdminItem = document.querySelector('#nav-admin-item');

    if (navAdminItem) {
      navAdminItem.classList.add('is-hidden');
    }

    async function syncServerAuthHeader() {
      try {
        const res = await fetch('../api/auth.php?action=check_session', {
          method: 'GET',
          headers: { 'Accept': 'application/json' },
          credentials: 'same-origin'
        });

        if (res.ok) {
          const data = await res.json();
          if (data.authenticated && data.user) {
            if (navAdminItem) {
              navAdminItem.classList.toggle('is-hidden', data.user.role !== 'admin');
            }

            if (btnOpenLogin) {
              btnOpenLogin.replaceChildren();
              const rawAvatar = String(data.user.foto_profil || '');
              if (rawAvatar.startsWith('img/avatars/') || rawAvatar.startsWith('https://')) {
                const avImg = document.createElement('img');
                avImg.src = rawAvatar;
                avImg.alt = '';
                avImg.className = 'nav-avatar-img';
                avImg.referrerPolicy = 'no-referrer';
                avImg.addEventListener('error', () => avImg.remove());
                btnOpenLogin.appendChild(avImg);
              }
              btnOpenLogin.appendChild(document.createTextNode('Logout'));
              btnOpenLogin.href = '#logout';
              btnOpenLogin.onclick = async (e) => {
                e.preventDefault();
                try {
                  await fetch('../api/auth.php?action=logout', {
                    method: 'POST',
                    headers: { 'X-CSRF-Token': data.csrf_token || '' },
                    credentials: 'same-origin'
                  });
                } catch (err) {
                  // Abaikan kegagalan jaringan saat logout
                }
                sessionStorage.clear();
                localStorage.removeItem('isLoggedIn');
                localStorage.removeItem('userRole');
                localStorage.removeItem('userName');
                localStorage.removeItem('userEmail');
                localStorage.removeItem('userAvatar');
                localStorage.removeItem('donasi_form_draft_v2');
                localStorage.removeItem('user_donasi_history');
                localStorage.removeItem('device_google_accounts_v2');
                window.location.href = 'login.html?logout=1';
              };
            }
            return;
          }
        }
      } catch (e) {
        // Fallback ke status tamu
      }

    // Jika Guest / belum login: pastikan menu admin tersembunyi & bersihkan state lokal usang
      sessionStorage.clear();
      localStorage.removeItem('isLoggedIn');
      localStorage.removeItem('userRole');
      if (navAdminItem) {
        navAdminItem.classList.add('is-hidden');
      }
      if (btnOpenLogin) {
        btnOpenLogin.textContent = 'Login / Registrasi';
        btnOpenLogin.href = 'login.html?redirect=dashboard.html';
      }
    }

    syncServerAuthHeader();

  // 2. Interaktivitas Pemilihan Menu Navigasi & Animasi
    // Peta Statis Akurat Episentrum BMKG (Tile Web Mercator non-draggable) saat gambar ShakeMap 403/gagal
    const bmkgImgEl = document.getElementById('bmkg-img');
    const bmkgMapWrap = document.getElementById('bmkg-map-wrap');
    const bmkgTileLayer = document.getElementById('bmkg-tile-layer');
    const bmkgMapCoords = document.getElementById('bmkg-map-coords');
    const bmkgMapDepth = document.getElementById('bmkg-map-depth');
    const bmkgMapBadge = document.getElementById('bmkg-map-badge');
    const bmkgMapSubtitle = document.getElementById('bmkg-map-subtitle');
    let currentEqLocation = null;
    let lastRenderedTileKey = '';

    function parseBmkgCoordinates(gempa) {
      if (!gempa || typeof gempa !== 'object') return null;
      const rawCoord = String(gempa.Coordinates || '').trim();
      if (rawCoord.includes(',')) {
        const parts = rawCoord.split(',');
        const lat = parseFloat(parts[0]);
        const lon = parseFloat(parts[1]);
        if (Number.isFinite(lat) && Number.isFinite(lon) && Math.abs(lat) <= 90 && Math.abs(lon) <= 180) {
          return { lat, lon };
        }
      }
      const latMatch = String(gempa.Lintang || '').match(/([\d.]+)\s*(LU|LS)/i);
      const lonMatch = String(gempa.Bujur || '').match(/([\d.]+)\s*(BT|BB)/i);
      if (latMatch && lonMatch) {
        const lat = parseFloat(latMatch[1]) * (latMatch[2].toUpperCase() === 'LS' ? -1 : 1);
        const lon = parseFloat(lonMatch[1]) * (lonMatch[2].toUpperCase() === 'BB' ? -1 : 1);
        if (Number.isFinite(lat) && Number.isFinite(lon)) {
          return { lat, lon };
        }
      }
      return null;
    }

    function showAccurateEarthquakeMap(loc) {
      if (!bmkgMapWrap || !bmkgTileLayer || !loc) return false;
      const lat = Number(loc.lat);
      const lon = Number(loc.lon);
      if (!Number.isFinite(lat) || !Number.isFinite(lon)) return false;

      const zoom = 6;
      const n = Math.pow(2, zoom);
      const latRad = (lat * Math.PI) / 180;
      const exactX = ((lon + 180) / 360) * n;
      const exactY = ((1 - Math.log(Math.tan(latRad) + 1 / Math.cos(latRad)) / Math.PI) / 2) * n;
      const centerTileX = Math.floor(exactX);
      const centerTileY = Math.floor(exactY);

      // Posisi tepat titik (lat, lon) di tengah grid 3x3 (tile tengah mulai di 256px)
      const pixelInGridX = 256 + (exactX - centerTileX) * 256;
      const pixelInGridY = 256 + (exactY - centerTileY) * 256;

      bmkgTileLayer.style.left = `calc(50% - ${pixelInGridX.toFixed(1)}px)`;
      bmkgTileLayer.style.top = `calc(50% - ${pixelInGridY.toFixed(1)}px)`;

      const tileKey = `topo_${zoom}_${centerTileX}_${centerTileY}`;
      if (tileKey !== lastRenderedTileKey) {
        lastRenderedTileKey = tileKey;
        const frag = document.createDocumentFragment();
        for (let dy = -1; dy <= 1; dy++) {
          for (let dx = -1; dx <= 1; dx++) {
            const tx = ((centerTileX + dx) % n + n) % n;
            const ty = Math.max(0, Math.min(n - 1, centerTileY + dy));
            const tileImg = document.createElement('img');
            tileImg.src = `https://server.arcgisonline.com/ArcGIS/rest/services/World_Topo_Map/MapServer/tile/${zoom}/${ty}/${tx}`;
            tileImg.alt = '';
            tileImg.decoding = 'async';
            tileImg.draggable = false;
            frag.appendChild(tileImg);
          }
        }
        bmkgTileLayer.replaceChildren(frag);
      }

      if (bmkgMapCoords) {
        bmkgMapCoords.textContent = loc.coordText || `${lat.toFixed(2)}, ${lon.toFixed(2)}`;
      }
      if (bmkgMapDepth) {
        bmkgMapDepth.textContent = loc.depth ? `Kedalaman: ${loc.depth}` : 'BMKG Real-Time';
      }
      if (bmkgMapBadge) {
        bmkgMapBadge.textContent = loc.mag ? `M ${loc.mag}` : 'BMKG';
      }
      if (bmkgMapSubtitle) {
        bmkgMapSubtitle.textContent = loc.subtitle || 'Sumber: BMKG TEWS';
      }
      if (bmkgImgEl) bmkgImgEl.classList.add('is-hidden');
      bmkgMapWrap.classList.remove('is-hidden');
      return true;
    }

    if (bmkgImgEl) {
      bmkgImgEl.addEventListener('load', () => {
        if (bmkgImgEl.src.startsWith('https://data.bmkg.go.id/') && bmkgMapWrap) {
          bmkgMapWrap.classList.add('is-hidden');
          bmkgImgEl.classList.remove('is-hidden');
        }
      });
      bmkgImgEl.addEventListener('error', () => {
        if (currentEqLocation) {
          showAccurateEarthquakeMap(currentEqLocation);
        } else if (bmkgMapWrap) {
          bmkgImgEl.classList.add('is-hidden');
          bmkgMapWrap.classList.remove('is-hidden');
        }
      });
    }

    // 2. Interaktivitas Pemilihan Menu Navigasi & Smooth Scroll
    const navLinks = document.querySelectorAll('.nav-item-link');

    navLinks.forEach((link) => {
      link.addEventListener('click', (e) => {
        const href = link.getAttribute('href');
        if (href && href.startsWith('#') && href !== '#logout') {
          e.preventDefault();
          const targetSection = document.querySelector(href);
          if (targetSection) {
            navLinks.forEach((l) => l.classList.remove('active'));
            link.classList.add('active');

            if (window.lenis) {
              window.lenis.scrollTo(targetSection, { offset: -92 });
            } else {
              targetSection.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
              });
            }
          }
        }
      });
    });

    // ScrollSpy zero-layout dengan IntersectionObserver (tidak ada scroll event / reflow saat digulir)
    const trackedSections = Array.from(document.querySelectorAll('section[id]'));
    let lastActiveSectionId = '';

    if ('IntersectionObserver' in window && trackedSections.length > 0) {
      const sectionObserver = new IntersectionObserver((entries) => {
        for (let i = 0; i < entries.length; i++) {
          const entry = entries[i];
          if (!entry.isIntersecting) continue;
          let activeSectionId = entry.target.getAttribute('id') || '';
          if (activeSectionId === 'katalog-berita') {
            activeSectionId = 'berita';
          }
          if (activeSectionId && activeSectionId !== lastActiveSectionId) {
            lastActiveSectionId = activeSectionId;
            navLinks.forEach((link) => {
              const href = link.getAttribute('href');
              if (href === `#${activeSectionId}`) {
                link.classList.add('active');
              } else if (href && href.startsWith('#')) {
                link.classList.remove('active');
              }
            });
          }
        }
      }, { rootMargin: '-25% 0px -60% 0px', threshold: 0 });

      trackedSections.forEach((sec) => sectionObserver.observe(sec));
    }

    // 3. Grid Berita Asimetris (60/40 Baris Pertama, 50/50 Berikutnya) & Filter Tab Pill
    const newsGridContainer = document.getElementById('news-slider-container');
    const newsFilterPrevBtn = document.getElementById('news-prev-btn');
    const newsFilterNextBtn = document.getElementById('news-next-btn');
    const filterPills = Array.from(document.querySelectorAll('.news-filter-pill[data-news-filter]'));
    let activeNewsFilter = 'all';

    function applyAsymmetricNewsLayout() {
      if (!newsGridContainer) return;
      const allCards = Array.from(newsGridContainer.querySelectorAll('.news-card'));
      let visibleIdx = 0;

      allCards.forEach((card) => {
        card.classList.remove('is-asymmetric-lead', 'is-asymmetric-second');
        const cats = (card.getAttribute('data-news-cat') || 'all').toLowerCase();
        const isVisible = activeNewsFilter === 'all' || cats.includes(activeNewsFilter);

        if (isVisible) {
          card.classList.remove('card-filtered-out');
          if (visibleIdx === 0) {
            card.classList.add('is-asymmetric-lead');
          } else if (visibleIdx === 1) {
            card.classList.add('is-asymmetric-second');
          }
          visibleIdx += 1;
        } else {
          card.classList.add('card-filtered-out');
        }
      });
    }

    function setNewsFilter(filterKey) {
      activeNewsFilter = filterKey || 'all';
      filterPills.forEach((pill) => {
        const match = pill.getAttribute('data-news-filter') === activeNewsFilter;
        pill.classList.toggle('active', match);
        pill.setAttribute('aria-selected', match ? 'true' : 'false');
      });
      applyAsymmetricNewsLayout();
    }

    filterPills.forEach((pill) => {
      pill.addEventListener('click', () => {
        setNewsFilter(pill.getAttribute('data-news-filter') || 'all');
      });
    });

    // Tombol Prev / Next berpindah antar tab filter kategori berita secara halus
    if (newsFilterPrevBtn && newsFilterNextBtn && filterPills.length > 0) {
      newsFilterPrevBtn.addEventListener('click', () => {
        const currentIdx = filterPills.findIndex((p) => p.getAttribute('data-news-filter') === activeNewsFilter);
        const nextIdx = (currentIdx - 1 + filterPills.length) % filterPills.length;
        setNewsFilter(filterPills[nextIdx].getAttribute('data-news-filter') || 'all');
      });

      newsFilterNextBtn.addEventListener('click', () => {
        const currentIdx = filterPills.findIndex((p) => p.getAttribute('data-news-filter') === activeNewsFilter);
        const nextIdx = (currentIdx + 1) % filterPills.length;
        setNewsFilter(filterPills[nextIdx].getAttribute('data-news-filter') || 'all');
      });
    }

    applyAsymmetricNewsLayout();

    // 4. Sinkronisasi Real-Time Data Gempa Bumi BMKG (Kartu Hero + Kartu Berita Live)
    function formatWilayahBMKG(teks) {
      if (!teks) return '';
      return String(teks)
        .replace(/TimurLaut/gi, 'Timur Laut')
        .replace(/BaratDaya/gi, 'Barat Daya')
        .replace(/BaratLaut/gi, 'Barat Laut')
        .replace(/(\d+)\s*km\b/gi, '$1 km')
        .replace(/\s*-\s*/g, ' - ')
        .replace(/\bRAJAAMPAT\b/gi, 'RAJA AMPAT')
        .replace(/\bPAPUABRTDY\b/gi, 'PAPUA BARAT DAYA')
        .replace(/\bPAPUABRT\b/gi, 'PAPUA BARAT')
        .replace(/\s+/g, ' ')
        .trim();
    }

    const syncStatusEl = document.getElementById('bmkg-sync-status');
    const btnRefreshBmkg = document.getElementById('bmkg-live-refresh-btn');
    let lastShakemapFile = '';
    let lastLiveCardsSignature = '';
    let isSyncingBmkg = false;

    const indonesianEarthquakeImages = [
      'img/berita/gempa-1.jpg',
      'img/berita/gempa-2.jpg'
    ];

    function renderHeroAutogempa(gempa) {
      if (!gempa || typeof gempa !== 'object') return;

      const elMag = document.getElementById('bmkg-mag-badge');
      const elWilayah = document.getElementById('bmkg-wilayah');
      const elWaktu = document.getElementById('bmkg-waktu');
      const elKoor = document.getElementById('bmkg-koor');
      const elDlm = document.getElementById('bmkg-dlm');
      const elPotensi = document.getElementById('bmkg-potensi');
      const elInstruksi = document.getElementById('bmkg-instruksi');
      const elDirasakan = document.getElementById('bmkg-dirasakan');
      const elImg = document.getElementById('bmkg-img');

      if (elMag) {
        const magVal = String(gempa.Magnitude || '-').trim();
        const sLabel = document.createElement('span');
        sLabel.textContent = 'M';
        const sValue = document.createElement('span');
        sValue.textContent = magVal;
        elMag.replaceChildren(sLabel, sValue);
      }

      if (elWilayah) {
        const rawWilayah = formatWilayahBMKG(gempa.Wilayah).replace(/^Pusat gempa berada di\s+/i, '');
        elWilayah.textContent = `Pusat Gempa: ${rawWilayah}`;
      }

      if (elWaktu) {
        elWaktu.textContent = `${String(gempa.Tanggal || '-')} | ${String(gempa.Jam || '-')}`;
      }

      if (elKoor) {
        if (gempa.Lintang && gempa.Bujur) {
          elKoor.textContent = `${gempa.Lintang}, ${gempa.Bujur}`;
        } else {
          elKoor.textContent = String(gempa.Coordinates || '-').replace(/,\s*/g, ', ');
        }
      }

      if (elDlm) {
        elDlm.textContent = String(gempa.Kedalaman || '-').replace(/(\d+)\s*km\b/gi, '$1 km');
      }

      const potensiText = String(gempa.Potensi || 'Tidak berpotensi tsunami').trim();
      if (elPotensi) {
        elPotensi.textContent = potensiText;
      }

      if (elInstruksi) {
        const lowerPotensi = potensiText.toLowerCase();
        if (lowerPotensi.includes('tsunami') && !lowerPotensi.includes('tidak')) {
          elInstruksi.textContent = 'Peringatan dini aktif: Ikuti arahan evakuasi resmi dari BMKG dan BPBD setempat.';
        } else {
          elInstruksi.textContent = 'Data terhubung langsung ke server BMKG TEWS. Masyarakat diimbau tetap tenang dan memantau informasi resmi.';
        }
      }

      if (elDirasakan) {
        const rawDirasakan = String(gempa.Dirasakan || '').trim();
        const strongLbl = document.createElement('strong');
        strongLbl.textContent = 'Wilayah Dirasakan (Skala MMI): ';
        const msgText = (rawDirasakan && rawDirasakan !== '-')
          ? formatWilayahBMKG(rawDirasakan).replace(/,\s*/g, ', ')
          : 'Belum ada laporan guncangan dirasakan di pemukiman (pusat gempa berada jauh di laut).';
        elDirasakan.replaceChildren(strongLbl, document.createTextNode(msgText));
      }

      const parsedCoords = parseBmkgCoordinates(gempa);
      if (parsedCoords) {
        const magStr = String(gempa.Magnitude || '-').trim();
        const depthStr = String(gempa.Kedalaman || '').replace(/(\d+)\s*km\b/gi, '$1 km').trim();
        const coordText = (gempa.Lintang && gempa.Bujur)
          ? `${gempa.Lintang}, ${gempa.Bujur}`
          : `${parsedCoords.lat.toFixed(2)}, ${parsedCoords.lon.toFixed(2)}`;
        const waktuStr = `${String(gempa.Tanggal || '').trim()} ${String(gempa.Jam || '').trim()}`.trim();
        const wilStr = formatWilayahBMKG(gempa.Wilayah).replace(/^Pusat gempa berada di\s+/i, '');
        currentEqLocation = {
          lat: parsedCoords.lat,
          lon: parsedCoords.lon,
          mag: magStr,
          depth: depthStr,
          coordText,
          subtitle: `${waktuStr} • ${wilStr}`
        };
      }

      const shakemapName = String(gempa.Shakemap || '').trim();
      if (elImg && shakemapName && /^[a-zA-Z0-9._-]+$/.test(shakemapName) && shakemapName !== lastShakemapFile) {
        lastShakemapFile = shakemapName;
        elImg.src = `https://data.bmkg.go.id/DataMKG/TEWS/${shakemapName}`;
      } else if (currentEqLocation && (!shakemapName || (elImg && elImg.classList.contains('is-hidden')))) {
        showAccurateEarthquakeMap(currentEqLocation);
      }
    }

    function renderLiveEarthquakeCards(listDirasakan) {
      if (!newsGridContainer || !Array.isArray(listDirasakan) || listDirasakan.length === 0) return;

      const topDirasakan = listDirasakan.slice(0, 2);
      const liveBmkgSignature = topDirasakan.map((item) => `${item.DateTime || ''}_${item.Magnitude || ''}`).join('|');
      if (liveBmkgSignature === lastLiveCardsSignature) {
        return;
      }
      lastLiveCardsSignature = liveBmkgSignature;

      newsGridContainer.querySelectorAll('article[data-live-bmkg="1"]').forEach((el) => el.remove());

      topDirasakan.slice().reverse().forEach((g, idx) => {
        const safeIdSuffix = String(g.DateTime || idx).replace(/[^a-zA-Z0-9]/g, '');
        const article = document.createElement('article');
        article.id = `live-bmkg-${safeIdSuffix}`;
        article.setAttribute('data-live-bmkg', '1');
        article.setAttribute('data-news-cat', 'medis banjir');
        article.className = idx % 2 === 0 ? 'news-card theme-rose' : 'news-card theme-purple';

        const wilayahBersih = formatWilayahBMKG(g.Wilayah);
        const rawDirasakan = String(g.Dirasakan || '').trim();
        const dirasakanBersih = (rawDirasakan && rawDirasakan !== '-')
          ? formatWilayahBMKG(rawDirasakan)
          : 'Laporan intensitas sedang dihimpun petugas.';

        const imgWrap = document.createElement('div');
        imgWrap.className = 'news-card-img-wrap';

        const imgEl = document.createElement('img');
        imgEl.src = indonesianEarthquakeImages[idx % indonesianEarthquakeImages.length];
        imgEl.alt = `Dampak Gempa Dirasakan ${wilayahBersih}`;

        const badgeEl = document.createElement('span');
        badgeEl.className = 'news-badge';
        badgeEl.textContent = `Gempa Dirasakan M ${String(g.Magnitude || '')}`;
        imgWrap.append(imgEl, badgeEl);

        const contentWrap = document.createElement('div');
        contentWrap.className = 'news-card-content';

        const editorialBar = document.createElement('div');
        editorialBar.className = 'news-editorial-bar';

        const cardHeadingEl = document.createElement('h3');
        cardHeadingEl.className = 'news-card-title';
        const titleLink = document.createElement('a');
        titleLink.href = 'https://inatews.bmkg.go.id';
        titleLink.target = '_blank';
        titleLink.rel = 'noopener noreferrer';
        titleLink.className = 'news-title-link';
        const titleSpan = document.createElement('span');
        titleSpan.textContent = `${wilayahBersih} `;
        const arrowSpan = document.createElement('span');
        arrowSpan.className = 'pill-arrow';
        arrowSpan.setAttribute('aria-hidden', 'true');
        arrowSpan.textContent = '\u2192';
        titleLink.append(titleSpan, arrowSpan);
        cardHeadingEl.appendChild(titleLink);

        const metaWrap = document.createElement('div');
        metaWrap.className = 'news-meta';
        const sourceSpan = document.createElement('span');
        sourceSpan.className = 'news-source';
        sourceSpan.textContent = 'BMKG Indonesia (Live)';
        const dateSpan = document.createElement('span');
        dateSpan.className = 'news-date';
        dateSpan.textContent = `${String(g.Tanggal || '')} | ${String(g.Jam || '')}`;
        metaWrap.append(sourceSpan, dateSpan);

        editorialBar.append(cardHeadingEl, metaWrap);

        const descEl = document.createElement('p');
        descEl.className = 'news-card-desc';
        const coordText = (g.Lintang && g.Bujur)
          ? `${g.Lintang}, ${g.Bujur}`
          : String(g.Coordinates || '').replace(/,\s*/g, ', ');
        descEl.textContent = `Kedalaman ${String(g.Kedalaman || '')} (${coordText}). Wilayah dirasakan: ${dirasakanBersih}`;

        const linkEl = document.createElement('a');
        linkEl.href = 'https://inatews.bmkg.go.id';
        linkEl.target = '_blank';
        linkEl.rel = 'noopener noreferrer';
        linkEl.className = 'news-read-more';
        const readSpan = document.createElement('span');
        readSpan.textContent = 'Pantau InaTEWS BMKG';
        const readArrow = document.createElement('span');
        readArrow.className = 'pill-arrow';
        readArrow.setAttribute('aria-hidden', 'true');
        readArrow.textContent = '\u2192';
        linkEl.append(readSpan, readArrow);

        contentWrap.append(editorialBar, descEl, linkEl);
        article.append(imgWrap, contentWrap);
        newsGridContainer.prepend(article);
      });

      applyAsymmetricNewsLayout();
    }

    async function syncRealtimeBmkgAll(forceRefresh = false) {
      if (isSyncingBmkg) return;
      isSyncingBmkg = true;

      if (syncStatusEl && forceRefresh) {
        syncStatusEl.textContent = 'Menyegarkan Data BMKG...';
      }

      try {
        let autogempa = null;
        let dirasakan = null;

        try {
          const proxyController = new AbortController();
          const proxyTimer = setTimeout(() => proxyController.abort(), 7000);
          const proxyUrl = forceRefresh ? '../api/bmkg.php?force=1' : '../api/bmkg.php';
          const proxyRes = await fetch(proxyUrl, {
            method: 'GET',
            cache: 'no-store',
            headers: { 'Accept': 'application/json' },
            signal: proxyController.signal
          });
          clearTimeout(proxyTimer);

          if (proxyRes.ok) {
            const proxyJson = await proxyRes.json();
            if (proxyJson && proxyJson.status === 'success') {
              autogempa = proxyJson.autogempa || null;
              dirasakan = Array.isArray(proxyJson.dirasakan) ? proxyJson.dirasakan : null;
            }
          }
        } catch (proxyErr) {
          // Lanjut ke direct fallback BMKG
        }

        if (!autogempa || !dirasakan) {
          const directController = new AbortController();
          const directTimer = setTimeout(() => directController.abort(), 8000);
          const [resAuto, resDirasakan] = await Promise.allSettled([
            fetch('https://data.bmkg.go.id/DataMKG/TEWS/autogempa.json', { cache: 'no-store', signal: directController.signal }),
            fetch('https://data.bmkg.go.id/DataMKG/TEWS/gempadirasakan.json', { cache: 'no-store', signal: directController.signal })
          ]);
          clearTimeout(directTimer);

          if (!autogempa && resAuto.status === 'fulfilled' && resAuto.value.ok) {
            const jAuto = await resAuto.value.json();
            autogempa = jAuto?.Infogempa?.gempa || null;
          }
          if (!dirasakan && resDirasakan.status === 'fulfilled' && resDirasakan.value.ok) {
            const jDir = await resDirasakan.value.json();
            dirasakan = jDir?.Infogempa?.gempa || null;
          }
        }

        if (autogempa) {
          renderHeroAutogempa(autogempa);
        }
        if (Array.isArray(dirasakan)) {
          renderLiveEarthquakeCards(dirasakan);
        }

        if (syncStatusEl && (autogempa || dirasakan)) {
          const nowStr = new Date().toLocaleTimeString('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit'
          });
          syncStatusEl.textContent = `Live BMKG \u2022 ${nowStr}`;
        }
      } catch (err) {
        if (syncStatusEl) {
          syncStatusEl.textContent = 'Mode Siaga Offline';
        }
      } finally {
        isSyncingBmkg = false;
      }
    }

    if (btnRefreshBmkg) {
      btnRefreshBmkg.addEventListener('click', () => {
        syncRealtimeBmkgAll(true);
      });
    }

    // Tunda sinkronisasi live BMKG hingga browser selesai paint awal (mengurangi TBT & mempercepat LCP di HP)
    const scheduleInitialBmkgSync = () => {
      if (typeof window.requestIdleCallback === 'function') {
        window.requestIdleCallback(() => syncRealtimeBmkgAll(false), { timeout: 2000 });
      } else {
        setTimeout(() => syncRealtimeBmkgAll(false), 1200);
      }
    };
    if (document.readyState === 'complete') {
      scheduleInitialBmkgSync();
    } else {
      window.addEventListener('load', scheduleInitialBmkgSync, { once: true });
    }
    setInterval(() => {
      if (document.visibilityState === 'visible') {
        syncRealtimeBmkgAll(false);
      }
    }, 30000);

    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') {
        syncRealtimeBmkgAll(false);
      }
    });

    window.addEventListener('online', () => {
      syncRealtimeBmkgAll(true);
    });
  });
})();