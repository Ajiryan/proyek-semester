// JAVASCRIPT ADMIN WORKSPACE — EDITORIAL-UTILITARIAN 3-COLUMN CONTROLLER
// Lokasi: html/js/admin.js
// Fitur:
//   - Interactive Left Sidebar Sections (Monitor, Orchestrate, Control)
//     dengan indikator path terminal `../NAMA-SECTION █`
//   - Sinkronisasi Keputusan Status (../DISETUJUI █ / ../DITOLAK █) antara
//     Menu Kiri, Tab Tengah, dan Panel Inspector Kanan
//   - 100% Terisolasi untuk Admin (Tanpa link navigasi ke halaman User)

document.addEventListener('DOMContentLoaded', () => {
    const pageType = document.body.getAttribute('data-page') || '';
    const isClientAdminPage = pageType === 'admin-html';
    const isLoginAdminPage = pageType === 'admin-login';

    if (isLoginAdminPage) {
        const params = new URLSearchParams(window.location.search);
        if (params.has('logout') || params.has('error')) {
            try {
                sessionStorage.clear();
                localStorage.removeItem('userRole');
                localStorage.removeItem('adminEmail');
                localStorage.removeItem('adminSession');
                if (params.has('logout')) {
                    localStorage.removeItem('isLoggedIn');
                    localStorage.removeItem('userName');
                    localStorage.removeItem('userEmail');
                }
            } catch (e) {}
        }
        return;
    }

    let currentCsrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    let currentAdminSection = 'verifikasi';

    const STATUS_META = {
        menunggu: {
            label: '• MENUNGGU',
            cls: 'badge-status-pending',
            alertCls: 'inspector-alert-box alert-neutral',
            alertTitle: '• MENUNGGU VERIFIKASI PETUGAS',
            defaultNote: 'Tinjau kelayakan barang dan jadwal pengiriman, lalu klik tombol Disetujui atau Ditolak di bawah ini.'
        },
        disetujui: {
            label: '✓ DISETUJUI',
            cls: 'badge-status-verified',
            alertCls: 'inspector-alert-box alert-approved',
            alertTitle: '✓ PENGAJUAN DISETUJUI POSKO',
            defaultNote: 'Pengajuan logistik telah disetujui dan siap disalurkan ke posko tujuan.'
        },
        ditolak: {
            label: '⚠ DITOLAK',
            cls: 'badge-status-rejected',
            alertCls: 'inspector-alert-box alert-rejected',
            alertTitle: '⚠ PENGAJUAN DITOLAK / PERLU PERHATIAN',
            defaultNote: 'Pengajuan tidak memenuhi kriteria kelayakan logistik posko.'
        }
    };

    const SECTION_CONFIG = {
        overview: {
            group: 'PEMANTAUAN',
            crumb: 'RINGKASAN DATA',
            title: 'Ringkasan Data Pengajuan Donasi',
            subtitle: 'Ikhtisar menyeluruh seluruh pengajuan barang bantuan, total unit barang, dan status verifikasi.',
            modeLabel: 'MODE: RINGKASAN DATA'
        },
        'activity-log': {
            group: 'PEMANTAUAN',
            crumb: 'RIWAYAT VERIFIKASI',
            title: 'Riwayat Keputusan Verifikasi Admin',
            subtitle: 'Menampilkan petugas admin pemantau, waktu pembaruan status, serta hasil verifikasi tiap pengajuan.',
            modeLabel: 'MODE: RIWAYAT VERIFIKASI'
        },
        'unit-value': {
            group: 'PEMANTAUAN',
            crumb: 'JUMLAH & UNIT',
            title: 'Rekapitulasi Jumlah & Unit Barang',
            subtitle: 'Menampilkan kartu pengajuan diurutkan dari jumlah unit barang terbesar beserta rincian kuantitasnya.',
            modeLabel: 'MODE: URUTAN JUMLAH UNIT TERBESAR'
        },
        posko: {
            group: 'DATA ISIAN FORM',
            crumb: 'DATA PENGIRIM',
            title: 'Data Identitas & Domisili Pengirim',
            subtitle: 'Menampilkan hasil ketikan Bagian 01 Form Donasi: Nama Lengkap Donatur, Email / Gmail, dan Alamat Pengirim.',
            modeLabel: 'BAGIAN 01 FORM: IDENTITAS PENGIRIM'
        },
        logistik: {
            group: 'DATA ISIAN FORM',
            crumb: 'RINCIAN BARANG',
            title: 'Rincian Jenis & Spesifikasi Barang',
            subtitle: 'Menampilkan hasil ketikan Bagian 02 Form Donasi: Jenis Barang, Jumlah Unit, Spesifikasi Kondisi, dan Foto.',
            modeLabel: 'BAGIAN 02 FORM: RINCIAN & KONDISI BARANG'
        },
        jadwal: {
            group: 'DATA ISIAN FORM',
            crumb: 'POSKO & JADWAL',
            title: 'Posko Tujuan & Jadwal Pengiriman',
            subtitle: 'Menampilkan hasil ketikan Bagian 03 Form Donasi: Nama Posko Penerima Tujuan dan Estimasi Tanggal Pengiriman.',
            modeLabel: 'BAGIAN 03 FORM: POSKO & JADWAL KIRIM'
        },
        menunggu: {
            group: 'KONTROL STATUS',
            crumb: 'MENUNGGU',
            title: 'Pengajuan Menunggu Verifikasi',
            subtitle: 'Daftar pengajuan berstatus Menunggu yang memerlukan keputusan Disetujui atau Ditolak di panel kanan.',
            modeLabel: 'FILTER STATUS: MENUNGGU'
        },
        disetujui: {
            group: 'KONTROL STATUS',
            crumb: 'DISETUJUI',
            title: 'Pengajuan Donasi Disetujui',
            subtitle: 'Daftar paket bantuan yang telah lolos pemeriksaan dan ditetapkan berstatus Disetujui.',
            modeLabel: 'FILTER STATUS: DISETUJUI'
        },
        ditolak: {
            group: 'KONTROL STATUS',
            crumb: 'DITOLAK',
            title: 'Pengajuan Donasi Ditolak',
            subtitle: 'Daftar pengajuan yang ditetapkan berstatus Ditolak karena belum memenuhi kriteria kelayakan.',
            modeLabel: 'FILTER STATUS: DITOLAK'
        },
        verifikasi: {
            group: 'KONTROL STATUS',
            crumb: 'VERIFIKASI DONASI',
            title: 'Verifikasi Donasi',
            subtitle: 'Paket logistik bantuan yang diajukan donatur ke posko darurat. Keputusan verifikasi diatur per pengajuan di panel detail kanan.',
            modeLabel: 'MODE: VERIFIKASI DONASI'
        }
    };

    // 1. Kontrol Slide-Over Drawer (Sidebar Kiri & Panel Inspector Kanan di Mobile/Tablet)
    const adminSidebar = document.getElementById('adminSidebar');
    const adminInspector = document.getElementById('adminInspector');
    const drawerBackdrop = document.getElementById('adminDrawerBackdrop');
    const btnToggleSidebar = document.getElementById('btnToggleSidebar');
    const btnCloseSidebarMobile = document.getElementById('btnCloseSidebarMobile');
    const btnToggleInspectorMobile = document.getElementById('btnToggleInspectorMobile');
    const btnCloseInspector = document.getElementById('btnCloseInspector');

    function syncBackdropState() {
        if (!drawerBackdrop) return;
        const sideOpen = adminSidebar && adminSidebar.classList.contains('open');
        const inspOpen = adminInspector && adminInspector.classList.contains('drawer-open');
        drawerBackdrop.classList.toggle('is-hidden', !(sideOpen || inspOpen));
    }

    function closeAllDrawers() {
        if (adminSidebar) adminSidebar.classList.remove('open');
        if (adminInspector) adminInspector.classList.remove('drawer-open');
        syncBackdropState();
    }

    if (btnToggleSidebar && adminSidebar) {
        btnToggleSidebar.addEventListener('click', () => {
            if (adminInspector) adminInspector.classList.remove('drawer-open');
            adminSidebar.classList.toggle('open');
            syncBackdropState();
        });
    }

    if (btnCloseSidebarMobile && adminSidebar) {
        btnCloseSidebarMobile.addEventListener('click', () => {
            adminSidebar.classList.remove('open');
            syncBackdropState();
        });
    }

    if (btnToggleInspectorMobile && adminInspector) {
        btnToggleInspectorMobile.addEventListener('click', () => {
            if (adminSidebar) adminSidebar.classList.remove('open');
            adminInspector.classList.remove('is-collapsed');
            adminInspector.classList.toggle('drawer-open');
            syncBackdropState();
        });
    }

    if (btnCloseInspector && adminInspector) {
        btnCloseInspector.addEventListener('click', () => {
            if (window.matchMedia('(max-width: 68em)').matches) {
                adminInspector.classList.remove('drawer-open');
                syncBackdropState();
            } else {
                adminInspector.classList.add('is-collapsed');
            }
        });
    }

    if (drawerBackdrop) {
        drawerBackdrop.addEventListener('click', closeAllDrawers);
    }

    // 2. Sinkronisasi 2 Tombol Keputusan Status di Panel Kanan (../DISETUJUI █ vs ../DITOLAK █)
    const btnDecisionApprove = document.getElementById('btnDecisionApprove');
    const btnDecisionReject = document.getElementById('btnDecisionReject');
    const inspectorStatusInput = document.getElementById('inspectorStatusInput');

    function setInspectorDecisionUI(decisionVal) {
        const cleanVal = decisionVal === 'ditolak' ? 'ditolak' : 'disetujui';
        if (inspectorStatusInput) {
            inspectorStatusInput.value = cleanVal;
        }

        if (btnDecisionApprove) {
            const isApprove = cleanVal === 'disetujui';
            btnDecisionApprove.classList.toggle('is-active', isApprove);
            const lbl = btnDecisionApprove.querySelector('.decision-label-text');
            if (lbl) lbl.textContent = isApprove ? '../DISETUJUI' : 'DISETUJUI';
        }

        if (btnDecisionReject) {
            const isReject = cleanVal === 'ditolak';
            btnDecisionReject.classList.toggle('is-active', isReject);
            const lbl = btnDecisionReject.querySelector('.decision-label-text');
            if (lbl) lbl.textContent = isReject ? '../DITOLAK' : 'DITOLAK';
        }
    }

    if (btnDecisionApprove) {
        btnDecisionApprove.addEventListener('click', () => {
            setInspectorDecisionUI('disetujui');
        });
    }

    if (btnDecisionReject) {
        btnDecisionReject.addEventListener('click', () => {
            setInspectorDecisionUI('ditolak');
        });
    }

    // 3. Modal Pratinjau Foto Barang
    const modalProof = document.getElementById('modalBuktiTransfer');
    const modalImgProof = document.getElementById('modalImgProof');
    const modalDonorName = document.getElementById('modalDonorName');
    const modalBarangInfo = document.getElementById('modalBarangInfo');
    const modalPoskoInfo = document.getElementById('modalPoskoInfo');
    const modalKodeDonasi = document.getElementById('modalKodeDonasi');
    const btnBukaGambarTab = document.getElementById('btnBukaGambarTab');
    const btnCloseModal = document.getElementById('btnCloseModalProof');
    const btnCloseModalBottom = document.getElementById('btnCloseModalProofBottom');

    function resolveSafeFotoUrl(rawFoto) {
        const foto = String(rawFoto || '').trim();
        if (!foto) return '';
        if (foto.startsWith('https://images.unsplash.com/')) return foto;
        if (/^uploads\/donasi\/[A-Za-z0-9._-]+$/.test(foto)) return `../${foto}`;
        if (/^\.\.\/uploads\/donasi\/[A-Za-z0-9._-]+$/.test(foto)) return foto;
        return '';
    }

    function openProofModal(btn) {
        if (!modalProof) return;
        const imgSrc = resolveSafeFotoUrl(btn.getAttribute('data-img') || '');
        if (!imgSrc) {
            showToast('Pengajuan ini tidak melampirkan foto barang.', 'error');
            return;
        }

        if (modalImgProof) modalImgProof.src = imgSrc;
        if (modalDonorName) modalDonorName.textContent = btn.getAttribute('data-donor') || '-';
        if (modalBarangInfo) modalBarangInfo.textContent = btn.getAttribute('data-barang') || '-';
        if (modalPoskoInfo) modalPoskoInfo.textContent = btn.getAttribute('data-posko') || '-';
        if (modalKodeDonasi) modalKodeDonasi.textContent = btn.getAttribute('data-kode') || '-';
        if (btnBukaGambarTab) btnBukaGambarTab.href = imgSrc;

        modalProof.classList.remove('is-hidden');
        if (btnCloseModal) btnCloseModal.focus();
    }

    function closeProofModal() {
        if (!modalProof) return;
        modalProof.classList.add('is-hidden');
        if (modalImgProof) modalImgProof.src = 'data:image/gif;base64,R0lGODlhAQABAAAAACwAAAAAAQABAAA=';
    }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.btn-proof-preview');
        if (btn) {
            e.stopPropagation();
            openProofModal(btn);
        }
    });

    if (btnCloseModal) btnCloseModal.addEventListener('click', closeProofModal);
    if (btnCloseModalBottom) btnCloseModalBottom.addEventListener('click', closeProofModal);

    window.addEventListener('click', (e) => {
        if (e.target === modalProof) {
            closeProofModal();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            if (modalProof && !modalProof.classList.contains('is-hidden')) {
                closeProofModal();
            } else {
                closeAllDrawers();
            }
        }
    });

    // 4. Toast Notification
    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;

        const indicator = document.createElement('span');
        indicator.className = 'toast-indicator';
        indicator.textContent = type === 'success' ? '✓' : '!';
        indicator.setAttribute('aria-hidden', 'true');

        const textSpan = document.createElement('span');
        textSpan.textContent = String(message || '');

        toast.append(indicator, textSpan);
        container.appendChild(toast);

        setTimeout(() => {
            toast.classList.add('toast-fadeout');
            setTimeout(() => toast.remove(), 260);
        }, 3400);
    }

    // 5. Sinkronisasi Panel Detail / Inspector Kanan dari Kartu Terpilih
    function selectCardIntoInspector(cardEl, openMobileDrawer = false, forcedDecision = '') {
        if (!cardEl || cardEl.classList.contains('donasi-card-empty')) return;

        document.querySelectorAll('.donasi-card.is-selected').forEach((el) => {
            el.classList.remove('is-selected');
        });
        cardEl.classList.add('is-selected');

        if (adminInspector) {
            adminInspector.classList.remove('is-collapsed');
            if (openMobileDrawer && window.matchMedia('(max-width: 68em)').matches) {
                adminInspector.classList.add('drawer-open');
                syncBackdropState();
            }
        }

        const id = cardEl.getAttribute('data-id') || '0';
        const kode = cardEl.getAttribute('data-kode') || `DNS-${String(id).padStart(4, '0')}`;
        const status = cardEl.getAttribute('data-status') || 'menunggu';
        const barang = cardEl.getAttribute('data-barang') || 'Logistik Bantuan';
        const jumlah = cardEl.getAttribute('data-jumlah') || '0';
        const satuan = cardEl.getAttribute('data-satuan') || 'pcs';
        const spesifikasi = cardEl.getAttribute('data-spesifikasi') || '';
        const pengirim = cardEl.getAttribute('data-pengirim') || '-';
        const email = cardEl.getAttribute('data-email') || '-';
        const alamat = cardEl.getAttribute('data-alamat') || '-';
        const posko = cardEl.getAttribute('data-posko') || '-';
        const kota = cardEl.getAttribute('data-kota') || 'Tarakan';
        const estimasi = cardEl.getAttribute('data-estimasi') || '-';
        const updated = cardEl.getAttribute('data-updated') || '-';
        const adminName = cardEl.getAttribute('data-admin') || 'BELUM DIPANTAU';
        const catatan = cardEl.getAttribute('data-catatan') || '';
        const foto = resolveSafeFotoUrl(cardEl.getAttribute('data-foto') || '');

        const meta = STATUS_META[status] || STATUS_META.menunggu;
        const qtyFull = `${jumlah} ${satuan}`;

        const elTitle = document.getElementById('inspectorItemTitle');
        const elSubtitle = document.getElementById('inspectorItemSubtitle');
        const elThumb = document.getElementById('inspectorThumbImg');
        const elFallback = document.getElementById('inspectorIconFallback');

        if (elTitle) elTitle.textContent = barang;
        if (elSubtitle) elSubtitle.textContent = `${kode} · ${qtyFull}`;

        if (elThumb && elFallback) {
            if (foto) {
                elThumb.src = foto;
                elThumb.classList.remove('is-hidden');
                elFallback.classList.add('is-hidden');
            } else {
                elThumb.src = 'data:image/gif;base64,R0lGODlhAQABAAAAACwAAAAAAQABAAA=';
                elThumb.classList.add('is-hidden');
                elFallback.textContent = barang.slice(0, 2).toUpperCase() || 'DN';
                elFallback.classList.remove('is-hidden');
            }
        }

        const elAlertBox = document.getElementById('inspectorAlertBox');
        const elAlertTitle = document.getElementById('inspectorAlertTitle');
        const elAlertDesc = document.getElementById('inspectorAlertDesc');

        if (elAlertBox) elAlertBox.className = meta.alertCls;
        if (elAlertTitle) elAlertTitle.textContent = meta.alertTitle;
        if (elAlertDesc) {
            elAlertDesc.textContent = spesifikasi.trim() !== ''
                ? `Spesifikasi: ${spesifikasi}`
                : meta.defaultNote;
        }

        const elForm = document.getElementById('inspectorUpdateForm');
        const elCsrf = document.getElementById('inspectorCsrfInput');
        const elIdInput = document.getElementById('inspectorDonasiIdInput');

        if (elForm) elForm.setAttribute('data-donasi-id', id);
        if (elCsrf && currentCsrfToken) elCsrf.value = currentCsrfToken;
        if (elIdInput) elIdInput.value = id;

        const targetDecision = (forcedDecision === 'disetujui' || forcedDecision === 'ditolak')
            ? forcedDecision
            : (status === 'ditolak' ? 'ditolak' : 'disetujui');
        setInspectorDecisionUI(targetDecision);

        const elPoskoName = document.getElementById('inspectorPoskoName');
        const elPoskoKota = document.getElementById('inspectorPoskoKota');
        const elStatusBadge = document.getElementById('inspectorStatusBadge');
        const elQtyInfo = document.getElementById('inspectorQtyInfo');
        const elEtaInfo = document.getElementById('inspectorEtaInfo');
        const elCodeBadge = document.getElementById('inspectorCodeBadge');

        if (elPoskoName) elPoskoName.textContent = posko;
        if (elPoskoKota) elPoskoKota.textContent = 'POSKO TUJUAN (KETIKAN DONATUR)';
        if (elStatusBadge) {
            elStatusBadge.className = `status-badge ${meta.cls}`;
            elStatusBadge.textContent = meta.label;
        }
        if (elQtyInfo) elQtyInfo.textContent = qtyFull;
        if (elEtaInfo) elEtaInfo.textContent = `EST. ${estimasi}`;
        if (elCodeBadge) elCodeBadge.textContent = kode;

        const elDonorName = document.getElementById('inspectorDonorName');
        const elDonorEmail = document.getElementById('inspectorDonorEmail');
        const elDonorAddress = document.getElementById('inspectorDonorAddress');
        const elSpecText = document.getElementById('inspectorSpecText');
        const elAdminName = document.getElementById('inspectorAdminName');
        const elUpdatedTime = document.getElementById('inspectorUpdatedTime');

        if (elDonorName) elDonorName.textContent = pengirim;
        if (elDonorEmail) elDonorEmail.textContent = email;
        if (elDonorAddress) elDonorAddress.textContent = alamat;
        if (elSpecText) elSpecText.textContent = spesifikasi.trim() !== '' ? spesifikasi : '-';
        if (elAdminName) elAdminName.textContent = adminName;
        if (elUpdatedTime) elUpdatedTime.textContent = updated;

        const btnPhoto = document.getElementById('btnInspectorOpenPhoto');
        if (btnPhoto) {
            btnPhoto.setAttribute('data-img', foto);
            btnPhoto.setAttribute('data-donor', pengirim);
            btnPhoto.setAttribute('data-barang', `${barang} (${qtyFull})`);
            btnPhoto.setAttribute('data-posko', posko);
            btnPhoto.setAttribute('data-kode', kode);
        }
    }

    function bindCardInteraction(cardEl) {
        if (!cardEl || cardEl.dataset.cardBound === '1') return;
        cardEl.dataset.cardBound = '1';

        cardEl.addEventListener('click', (e) => {
            if (e.target.closest('button, a, select, textarea, input')) return;
            selectCardIntoInspector(cardEl, true);
        });

        cardEl.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                if (e.target.closest('button, a, select, textarea, input')) return;
                e.preventDefault();
                selectCardIntoInspector(cardEl, true);
            }
        });
    }

    document.querySelectorAll('.donasi-card.donasi-row').forEach(bindCardInteraction);

    // 6. Update Angka Statistik & Tab Filter
    function renderStatistikCards(st) {
        if (!st) return;
        const total = Number(st.total_transaksi || 0);
        const unit = Number(st.total_unit_terkumpul || 0);
        const menunggu = Number(st.total_menunggu || 0);
        const disetujui = Number(st.total_disetujui || 0);
        const ditolak = Number(st.total_ditolak || 0);

        const setTxt = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = String(val);
        };

        setTxt('cardTotalTransaksi', total);
        setTxt('cardTotalUnit', unit);
        setTxt('cardTotalMenunggu', menunggu);
        setTxt('cardTotalDisetujui', disetujui);
        setTxt('cardTotalDitolak', ditolak);
        setTxt('sidebarPendingCount', menunggu);

        setTxt('ctxTotalPengajuan', total);
        setTxt('ctxTotalUnit', unit);
        setTxt('ctxTotalMenunggu', menunggu);

        setTxt('tabCountAll', total);
        setTxt('tabCountApproved', disetujui);
        setTxt('tabCountRejected', ditolak);
        setTxt('tabCountPending', menunggu);
    }

    // 7. Interactive Sidebar Sections (Menyesuaikan Isi Kartu Sesuai Menu yang Dipilih)
    const searchInput = document.getElementById('searchDonaturInput');
    const filterSelect = document.getElementById('filterStatusDonasi');
    const filterForm = document.getElementById('filterFormAdmin');
    const tabButtons = document.querySelectorAll('.filter-tab-item[data-status-tab]');
    const sidebarSectionBtns = document.querySelectorAll('.sidebar-item[data-admin-section]');

    function updateCardsPresentationForSection(sectionKey) {
        const grid = document.getElementById('donasiCardGrid');
        if (!grid) return;
        const cards = Array.from(grid.querySelectorAll('.donasi-card.donasi-row'));
        if (cards.length === 0) return;

        // Urutkan kartu sesuai konteks menu: jumlah unit terbesar untuk 'unit-value', default ID terbaru untuk lainnya
        cards.sort((a, b) => {
            if (sectionKey === 'unit-value') {
                return Number(b.getAttribute('data-jumlah') || 0) - Number(a.getAttribute('data-jumlah') || 0);
            }
            return Number(b.getAttribute('data-id') || 0) - Number(a.getAttribute('data-id') || 0);
        });
        cards.forEach((c) => grid.appendChild(c));

        // Sesuaikan isi teks pada tiap kartu agar persis mencerminkan menu kiri yang sedang dipilih
        cards.forEach((card) => {
            const kode = card.getAttribute('data-kode') || 'DNS-0000';
            const status = card.getAttribute('data-status') || 'menunggu';
            const barang = card.getAttribute('data-barang') || '-';
            const jumlah = card.getAttribute('data-jumlah') || '0';
            const satuan = card.getAttribute('data-satuan') || 'unit';
            const spesifikasi = card.getAttribute('data-spesifikasi') || '-';
            const pengirim = card.getAttribute('data-pengirim') || '-';
            const email = card.getAttribute('data-email') || '-';
            const alamat = card.getAttribute('data-alamat') || '-';
            const posko = card.getAttribute('data-posko') || '-';
            const estimasi = card.getAttribute('data-estimasi') || '-';
            const updated = card.getAttribute('data-updated') || '-';
            const adminName = card.getAttribute('data-admin') || 'BELUM DIPANTAU';
            const hasFoto = Boolean((card.getAttribute('data-foto') || '').trim());

            const stripCatEl = card.querySelector('.strip-category');
            const stripMetaEl = card.querySelector('.strip-meta');
            const titleEl = card.querySelector('.card-item-title');
            const subEl = card.querySelector('.card-item-subtitle');
            const descEl = card.querySelector('.card-item-desc');

            if (sectionKey === 'activity-log') {
                if (stripCatEl) stripCatEl.textContent = `AUDIT · ${kode}`;
                if (stripMetaEl) {
                    stripMetaEl.className = status === 'ditolak' ? 'strip-meta is-alert' : 'strip-meta';
                    stripMetaEl.textContent = `UPDATE: ${updated}`;
                }
                if (titleEl) titleEl.textContent = `Pemantau: ${adminName}`;
                if (subEl) subEl.textContent = `${barang} (${jumlah} ${satuan})`;
                if (descEl) descEl.textContent = `Pengirim: ${pengirim} — Posko: ${posko}`;
            } else if (sectionKey === 'unit-value') {
                if (stripCatEl) stripCatEl.textContent = `KUANTITAS · ${kode}`;
                if (stripMetaEl) {
                    stripMetaEl.className = 'strip-meta';
                    stripMetaEl.textContent = `VOLUME: ${jumlah} ${satuan.toUpperCase()}`;
                }
                if (titleEl) titleEl.textContent = `${jumlah} ${satuan} — ${barang}`;
                if (subEl) subEl.textContent = `Donatur: ${pengirim}`;
                if (descEl) descEl.textContent = `Tujuan: ${posko}${spesifikasi !== '' && spesifikasi !== '-' ? ' — ' + spesifikasi : ''}`;
            } else if (sectionKey === 'posko') {
                // DATA PENGIRIM (Bagian 01 Form Donasi)
                if (stripCatEl) stripCatEl.textContent = `PENGIRIM · ${kode}`;
                if (stripMetaEl) {
                    stripMetaEl.className = 'strip-meta';
                    stripMetaEl.textContent = email;
                }
                if (titleEl) titleEl.textContent = pengirim;
                if (subEl) subEl.textContent = `Email: ${email}`;
                if (descEl) descEl.textContent = `Alamat: ${alamat} · Barang: ${barang} (${jumlah} ${satuan})`;
            } else if (sectionKey === 'logistik') {
                // RINCIAN BARANG (Bagian 02 Form Donasi)
                if (stripCatEl) stripCatEl.textContent = `BARANG · ${kode}`;
                if (stripMetaEl) {
                    stripMetaEl.className = 'strip-meta';
                    stripMetaEl.textContent = hasFoto ? 'FOTO TERLAMPIR' : 'TANPA FOTO';
                }
                if (titleEl) titleEl.textContent = barang;
                if (subEl) subEl.textContent = `Jumlah: ${jumlah} ${satuan}`;
                if (descEl) descEl.textContent = `Spesifikasi & Kondisi: ${spesifikasi !== '' ? spesifikasi : '-'}`;
            } else if (sectionKey === 'jadwal') {
                // POSKO & JADWAL KIRIM (Bagian 03 Form Donasi)
                if (stripCatEl) stripCatEl.textContent = `POSKO · ${kode}`;
                if (stripMetaEl) {
                    stripMetaEl.className = 'strip-meta';
                    stripMetaEl.textContent = `KIRIM: ${estimasi}`;
                }
                if (titleEl) titleEl.textContent = posko;
                if (subEl) subEl.textContent = `Estimasi Tanggal Kirim: ${estimasi}`;
                if (descEl) descEl.textContent = `Paket: ${barang} (${jumlah} ${satuan}) · Pengirim: ${pengirim}`;
            } else {
                // Default (RINGKASAN DATA, VERIFIKASI, MENUNGGU, DISETUJUI, DITOLAK)
                if (stripCatEl) stripCatEl.textContent = kode;
                if (stripMetaEl) {
                    stripMetaEl.className = status === 'ditolak' ? 'strip-meta is-alert' : 'strip-meta';
                    stripMetaEl.textContent = status === 'ditolak'
                        ? `PERLU TINJAUAN · ${estimasi}`
                        : `EST. ${estimasi}`;
                }
                if (titleEl) titleEl.textContent = barang;
                if (subEl) subEl.textContent = `${jumlah} ${satuan} · ${pengirim}`;
                if (descEl) descEl.textContent = spesifikasi !== '' && spesifikasi !== '-'
                    ? `${posko} — ${spesifikasi}`
                    : posko;
            }
        });
    }

    function syncActiveSidebarUI(activeSectionKey) {
        currentAdminSection = activeSectionKey;
        sidebarSectionBtns.forEach((btn) => {
            const sec = btn.getAttribute('data-admin-section') || '';
            const rawLabel = btn.getAttribute('data-label') || sec.toUpperCase();
            const textEl = btn.querySelector('.sidebar-item-text');
            const isMatch = sec === activeSectionKey;

            btn.classList.toggle('active', isMatch);
            if (isMatch) {
                btn.setAttribute('aria-current', 'page');
                if (textEl) {
                    textEl.textContent = `../${rawLabel}`;
                    textEl.classList.add('terminal-active-path');
                }
            } else {
                btn.removeAttribute('aria-current');
                if (textEl) {
                    textEl.textContent = rawLabel.replace(/-/g, ' ');
                    textEl.classList.remove('terminal-active-path');
                }
            }
        });

        const cfg = SECTION_CONFIG[activeSectionKey] || SECTION_CONFIG.verifikasi;
        const elCrumb = document.getElementById('sectionBreadcrumb');
        const elTitle = document.getElementById('panelDonasiTitle');
        const elSub = document.getElementById('sectionSubtitle');
        const elModeBadge = document.getElementById('ctxModeBadge');

        if (elCrumb) {
            const sep = document.createElement('span');
            sep.textContent = '/';
            elCrumb.replaceChildren(
                document.createTextNode(`${cfg.group} `),
                sep,
                document.createTextNode(` ${cfg.crumb}`)
            );
        }
        if (elTitle) elTitle.textContent = cfg.title;
        if (elSub) elSub.textContent = cfg.subtitle;
        if (elModeBadge && cfg.modeLabel) elModeBadge.textContent = cfg.modeLabel;

        updateCardsPresentationForSection(activeSectionKey);
    }

    function syncActiveTabUI(selectedStatus) {
        tabButtons.forEach((btn) => {
            const isMatch = btn.getAttribute('data-status-tab') === selectedStatus;
            btn.classList.toggle('active', isMatch);
            btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
        });
    }

    function applyClientFilters(forcedDecision = '') {
        const q = searchInput ? searchInput.value.toLowerCase().trim() : '';
        const selectedStatus = filterSelect ? filterSelect.value : 'ALL';
        const cards = document.querySelectorAll('.donasi-card.donasi-row');

        syncActiveTabUI(selectedStatus);

        let firstVisibleCard = null;
        let selectedStillVisible = false;

        cards.forEach((card) => {
            const rowStatus = card.getAttribute('data-status') || '';
            const rowSearch = card.getAttribute('data-search') || '';

            const matchStatus = (selectedStatus === 'ALL' || rowStatus === selectedStatus);
            const matchQuery = (q === '' || rowSearch.includes(q));

            if (matchStatus && matchQuery) {
                card.classList.remove('row-hidden');
                if (!firstVisibleCard) firstVisibleCard = card;
                if (card.classList.contains('is-selected')) selectedStillVisible = true;
            } else {
                card.classList.add('row-hidden');
            }
        });

        if (firstVisibleCard && (!selectedStillVisible || forcedDecision)) {
            selectCardIntoInspector(firstVisibleCard, false, forcedDecision);
        } else if (selectedStillVisible && forcedDecision) {
            setInspectorDecisionUI(forcedDecision);
        }
    }

    sidebarSectionBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const sectionKey = btn.getAttribute('data-admin-section') || 'verifikasi';
            const statusFilter = btn.getAttribute('data-status-filter') || 'ALL';
            const syncDecision = btn.getAttribute('data-sync-decision') || '';

            if (filterSelect) {
                filterSelect.value = statusFilter;
            }

            syncActiveSidebarUI(sectionKey);
            applyClientFilters(syncDecision);
            closeAllDrawers();
        });
    });

    tabButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetStatus = btn.getAttribute('data-status-tab') || 'ALL';
            if (filterSelect) {
                filterSelect.value = targetStatus;
            }

            const tabToSection = {
                ALL: 'verifikasi',
                disetujui: 'disetujui',
                ditolak: 'ditolak',
                menunggu: 'menunggu'
            };
            syncActiveSidebarUI(tabToSection[targetStatus] || 'verifikasi');

            const syncDecision = (targetStatus === 'disetujui' || targetStatus === 'ditolak') ? targetStatus : '';
            applyClientFilters(syncDecision);
        });
    });

    if (searchInput) searchInput.addEventListener('input', () => applyClientFilters());
    if (filterSelect) filterSelect.addEventListener('change', () => applyClientFilters());
    if (filterForm) {
        filterForm.addEventListener('submit', (e) => {
            e.preventDefault();
            applyClientFilters();
        });
    }

    // 8. Handler Submit Form Verifikasi Status di Inspector
    function bindUpdateFormSubmit(form) {
        if (!form || form.dataset.bound === '1') return;
        form.dataset.bound = '1';

        form.addEventListener('submit', async (e) => {
            e.preventDefault();

            const submitterBtn = e.submitter || form.querySelector('.decision-option-btn.is-active');
            const clickedDecision = submitterBtn
                ? (submitterBtn.getAttribute('data-decision-val') || submitterBtn.value || '')
                : '';
            if (clickedDecision === 'disetujui' || clickedDecision === 'ditolak') {
                setInspectorDecisionUI(clickedDecision);
            }

            const formData = new FormData(form);
            if (currentCsrfToken && !formData.get('csrf_token')) {
                formData.set('csrf_token', currentCsrfToken);
            }
            if (clickedDecision === 'disetujui' || clickedDecision === 'ditolak') {
                formData.set('status', clickedDecision);
            }

            const donasiId = String(formData.get('donasi_id') || form.getAttribute('data-donasi-id') || '0');
            if (!donasiId || donasiId === '0') {
                showToast('Pilih salah satu kartu pengajuan terlebih dahulu.', 'error');
                return;
            }

            const selectedStatus = String(formData.get('status') || '');
            if (selectedStatus !== 'disetujui' && selectedStatus !== 'ditolak') {
                showToast('Status hanya boleh diubah menjadi Disetujui atau Ditolak.', 'error');
                return;
            }

            const allDecisionBtns = form.querySelectorAll('.decision-option-btn');
            allDecisionBtns.forEach((b) => { b.disabled = true; });

            try {
                const targetUrl = isClientAdminPage
                    ? '../admin/update_status.php'
                    : (form.getAttribute('action') || 'update_status.php');

                const response = await fetch(targetUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin',
                    body: formData
                });

                if (response.status === 403) {
                    const errJson = await response.json().catch(() => null);
                    showToast((errJson && errJson.message) || 'Sesi berakhir atau akses ditolak.', 'error');
                    setTimeout(() => {
                        window.location.href = isClientAdminPage ? 'login.html?error=unauthorized' : 'login.php?error=unauthorized';
                    }, 1200);
                    return;
                }

                const result = await response.json();

                if (response.ok && result.status === 'success' && result.data) {
                    const updated = result.data;
                    const newStatus = updated.status;
                    const meta = STATUS_META[newStatus] || STATUS_META.menunggu;

                    const safeId = CSS.escape(String(donasiId));
                    const card = document.querySelector(`.donasi-card.donasi-row[data-id="${safeId}"]`);
                    if (card) {
                        const estimasi = card.getAttribute('data-estimasi') || '-';
                        card.setAttribute('data-status', newStatus);
                        card.setAttribute('data-catatan', String(updated.catatan_admin || ''));
                        if (updated.dipantau_oleh) {
                            card.setAttribute('data-admin', String(updated.dipantau_oleh));
                        }
                        if (updated.updated_at) {
                            card.setAttribute('data-updated', String(updated.updated_at));
                        }

                        const stripMetaEl = document.getElementById(`strip-meta-${donasiId}`);
                        if (stripMetaEl) {
                            stripMetaEl.className = newStatus === 'ditolak' ? 'strip-meta is-alert' : 'strip-meta';
                            stripMetaEl.textContent = newStatus === 'ditolak'
                                ? `PERLU TINJAUAN · ${estimasi}`
                                : `EST. ${estimasi}`;
                        }

                        const badgeEl = document.getElementById(`badge-donasi-${donasiId}`);
                        if (badgeEl) {
                            badgeEl.className = `status-badge ${meta.cls}`;
                            badgeEl.textContent = meta.label;
                        }

                        updateCardsPresentationForSection(currentAdminSection);
                        selectCardIntoInspector(card, false, newStatus);
                    }

                    if (updated.statistik) {
                        renderStatistikCards(updated.statistik);
                    }

                    applyClientFilters();
                    showToast(result.message || 'Keputusan verifikasi berhasil disimpan.', 'success');
                } else {
                    showToast((result && result.message) || 'Gagal memperbarui status donasi.', 'error');
                }
            } catch (err) {
                console.error('Update status error:', err);
                showToast('Gagal menghubungi server. Silakan periksa koneksi Anda.', 'error');
            } finally {
                allDecisionBtns.forEach((b) => { b.disabled = false; });
            }
        });
    }

    document.querySelectorAll('.form-update-donasi').forEach(bindUpdateFormSubmit);

    // 9. Render Grid Kartu 3 Kolom untuk html/admin.html
    function formatDateShort(dateStr) {
        if (!dateStr) return '-';
        const d = new Date(String(dateStr).replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return String(dateStr);
        return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
    }

    function formatDateTimeShort(dateStr) {
        if (!dateStr) return '-';
        const d = new Date(String(dateStr).replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return String(dateStr);
        return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) +
            ' ' + d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
    }

    function renderDonasiCards(list) {
        const grid = document.getElementById('donasiCardGrid');
        if (!grid) return;
        grid.replaceChildren();

        if (!Array.isArray(list) || list.length === 0) {
            const emptyCard = document.createElement('article');
            emptyCard.className = 'donasi-card donasi-card-empty';

            const strip = document.createElement('div');
            strip.className = 'card-strip';
            const sCat = document.createElement('span');
            sCat.className = 'strip-category';
            sCat.textContent = 'KOSONG';
            const sMeta = document.createElement('span');
            sMeta.className = 'strip-meta';
            sMeta.textContent = '0 DATA';
            strip.append(sCat, sMeta);

            const body = document.createElement('div');
            body.className = 'card-main-body';
            const titleRow = document.createElement('div');
            titleRow.className = 'card-title-row';
            const iconBox = document.createElement('div');
            iconBox.className = 'card-icon-box';
            iconBox.textContent = '—';
            const headGrp = document.createElement('div');
            headGrp.className = 'card-heading-group';
            const h3 = document.createElement('h3');
            h3.className = 'card-item-title';
            h3.textContent = 'Belum Ada Pengajuan';
            const sub = document.createElement('p');
            sub.className = 'card-item-subtitle';
            sub.textContent = 'Basis data belum mencatat pengajuan';
            headGrp.append(h3, sub);
            titleRow.append(iconBox, headGrp);

            const desc = document.createElement('p');
            desc.className = 'card-item-desc';
            desc.textContent = 'Pengajuan barang bantuan baru dari donatur akan otomatis muncul di sini.';
            body.append(titleRow, desc);

            const footer = document.createElement('footer');
            footer.className = 'card-footer-row';
            const bdg = document.createElement('span');
            bdg.className = 'status-badge badge-status-pending';
            bdg.textContent = '• IDLE';
            footer.appendChild(bdg);

            emptyCard.append(strip, body, footer);
            grid.appendChild(emptyCard);
            return;
        }

        list.forEach((d, idx) => {
            const idDonasi = Number(d.id);
            const kodeResi = `DNS-${String(idDonasi).padStart(4, '0')}`;
            const statusVal = STATUS_META[d.status] ? d.status : 'menunggu';
            const meta = STATUS_META[statusVal];
            const namaBarang = String(d.nama_barang || 'Logistik Bantuan');
            const jumlahBarang = Number(d.jumlah || 0);
            const satuanBarang = String(d.satuan || 'pcs');
            const spesifikasi = String(d.spesifikasi || '');
            const namaPosko = String(d.nama_posko || 'Posko Bencana');
            const kotaPosko = String(d.kota_posko || 'Tarakan');
            const namaDonor = String(d.nama_pengirim || 'Donatur');
            const emailDonor = String(d.email_pengirim || '-');
            const alamatDonor = String(d.alamat_pengirim || '-');
            const dipantauOleh = d.dipantau_oleh ? String(d.dipantau_oleh) : 'BELUM DIPANTAU';
            const catatanAdmin = String(d.catatan_admin || '');
            const estimasiFmt = formatDateShort(d.estimasi_pengiriman);
            const createdFmt = formatDateTimeShort(d.created_at);
            const updatedFmt = formatDateTimeShort(d.updated_at);
            const fotoUrl = resolveSafeFotoUrl(d.foto_barang);
            const donorInitial = namaDonor.trim().charAt(0).toUpperCase() || 'D';

            const card = document.createElement('article');
            card.className = `donasi-card donasi-row${idx === 0 ? ' is-selected' : ''}`;
            card.tabIndex = 0;
            card.setAttribute('data-id', String(idDonasi));
            card.setAttribute('data-kode', kodeResi);
            card.setAttribute('data-status', statusVal);
            card.setAttribute('data-barang', namaBarang);
            card.setAttribute('data-jumlah', String(jumlahBarang));
            card.setAttribute('data-satuan', satuanBarang);
            card.setAttribute('data-spesifikasi', spesifikasi);
            card.setAttribute('data-pengirim', namaDonor);
            card.setAttribute('data-email', emailDonor);
            card.setAttribute('data-alamat', alamatDonor);
            card.setAttribute('data-posko', namaPosko);
            card.setAttribute('data-kota', kotaPosko);
            card.setAttribute('data-estimasi', estimasiFmt);
            card.setAttribute('data-created', createdFmt);
            card.setAttribute('data-updated', updatedFmt);
            card.setAttribute('data-admin', dipantauOleh);
            card.setAttribute('data-catatan', catatanAdmin);
            card.setAttribute('data-foto', fotoUrl);
            card.setAttribute(
                'data-search',
                `${kodeResi} ${namaDonor} ${emailDonor} ${namaPosko} ${namaBarang}`.toLowerCase()
            );

            const strip = document.createElement('div');
            strip.className = 'card-strip';
            const stripCat = document.createElement('span');
            stripCat.className = 'strip-category';
            stripCat.textContent = kodeResi;

            const stripMeta = document.createElement('span');
            stripMeta.id = `strip-meta-${idDonasi}`;
            stripMeta.className = statusVal === 'ditolak' ? 'strip-meta is-alert' : 'strip-meta';
            stripMeta.textContent = statusVal === 'ditolak'
                ? `PERLU TINJAUAN · ${estimasiFmt}`
                : `EST. ${estimasiFmt}`;
            strip.append(stripCat, stripMeta);

            const body = document.createElement('div');
            body.className = 'card-main-body';

            const titleRow = document.createElement('div');
            titleRow.className = 'card-title-row';

            const iconBox = document.createElement('div');
            iconBox.className = 'card-icon-box';
            if (fotoUrl) {
                const thumb = document.createElement('img');
                thumb.src = fotoUrl;
                thumb.alt = `Foto ${namaBarang}`;
                thumb.className = 'card-thumb-img';
                thumb.loading = 'lazy';
                iconBox.appendChild(thumb);
            } else {
                const initSpan = document.createElement('span');
                initSpan.textContent = namaBarang.slice(0, 2).toUpperCase();
                iconBox.appendChild(initSpan);
            }

            const headGroup = document.createElement('div');
            headGroup.className = 'card-heading-group';
            const h3 = document.createElement('h3');
            h3.className = 'card-item-title';
            h3.textContent = namaBarang;
            const sub = document.createElement('p');
            sub.className = 'card-item-subtitle';
            sub.textContent = `${jumlahBarang} ${satuanBarang} · ${namaDonor}`;
            headGroup.append(h3, sub);
            titleRow.append(iconBox, headGroup);

            const desc = document.createElement('p');
            desc.className = 'card-item-desc';
            desc.textContent = spesifikasi !== ''
                ? `${namaPosko} — ${spesifikasi}`
                : namaPosko;

            body.append(titleRow, desc);

            const footer = document.createElement('footer');
            footer.className = 'card-footer-row';

            const badge = document.createElement('span');
            badge.className = `status-badge ${meta.cls}`;
            badge.id = `badge-donasi-${idDonasi}`;
            badge.textContent = meta.label;

            const footerRight = document.createElement('div');
            footerRight.className = 'card-footer-right';

            if (fotoUrl) {
                const btnPhoto = document.createElement('button');
                btnPhoto.type = 'button';
                btnPhoto.className = 'btn-proof-preview card-photo-trigger';
                btnPhoto.setAttribute('data-img', fotoUrl);
                btnPhoto.setAttribute('data-donor', namaDonor);
                btnPhoto.setAttribute('data-barang', `${namaBarang} (${jumlahBarang} ${satuanBarang})`);
                btnPhoto.setAttribute('data-posko', namaPosko);
                btnPhoto.setAttribute('data-kode', kodeResi);
                btnPhoto.textContent = 'FOTO ↗';
                footerRight.appendChild(btnPhoto);
            }

            const avatarChip = document.createElement('span');
            avatarChip.className = 'card-avatar-chip';
            avatarChip.title = `Donatur: ${namaDonor}`;
            avatarChip.textContent = donorInitial;
            footerRight.appendChild(avatarChip);

            footer.append(badge, footerRight);
            card.append(strip, body, footer);
            bindCardInteraction(card);
            grid.appendChild(card);

            if (idx === 0) {
                selectCardIntoInspector(card, false);
            }
        });

        updateCardsPresentationForSection(currentAdminSection);
        applyClientFilters();
    }

    // 10. Pemuatan Data & Proteksi Sesi Server untuk html/admin.html
    async function loadAdminDashboardData() {
        try {
            const res = await fetch('../api/donasi.php?mode=admin', {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });

            if (res.status === 401) {
                sessionStorage.clear();
                localStorage.removeItem('isLoggedIn');
                localStorage.removeItem('userRole');
                localStorage.removeItem('adminEmail');
                localStorage.removeItem('adminSession');
                window.location.replace('login.html?redirect=admin.html&error=unauthenticated');
                return;
            }

            if (res.status === 403) {
                const workspaceEl = document.getElementById('adminWorkspace');
                const forbiddenEl = document.getElementById('adminForbiddenView');
                if (workspaceEl) workspaceEl.classList.add('is-hidden');
                if (forbiddenEl) forbiddenEl.classList.remove('is-hidden');
                document.body.classList.remove('admin-app', 'auth-checking');
                return;
            }

            const payload = await res.json();
            if (!res.ok || payload.status !== 'success') {
                throw new Error(payload.message || 'Gagal memuat data pemantauan.');
            }

            currentCsrfToken = payload.csrf_token || currentCsrfToken;
            const csrfInput = document.getElementById('inspectorCsrfInput');
            if (csrfInput && currentCsrfToken) {
                csrfInput.value = currentCsrfToken;
            }

            if (payload.admin) {
                const name = String(payload.admin.nama_lengkap || payload.admin.nama || 'Admin');
                const email = String(payload.admin.email || '');

                const elSideName = document.getElementById('sidebarAdminName');
                const elSideEmail = document.getElementById('sidebarAdminEmail');
                const elSideAvatar = document.getElementById('sidebarAdminAvatar');
                const elTopName = document.getElementById('topbarAdminName');

                if (elSideName) elSideName.textContent = `Hi, ${name}`;
                if (elSideEmail) elSideEmail.textContent = email;
                if (elSideAvatar) elSideAvatar.textContent = name.charAt(0).toUpperCase() || 'A';
                if (elTopName) elTopName.textContent = name;
            }

            document.body.classList.remove('auth-checking');

            renderStatistikCards(payload.statistik);
            renderDonasiCards(payload.data || []);
        } catch (err) {
            console.error('Admin load error:', err);
            document.body.classList.remove('auth-checking');
            showToast('Gagal memuat data pemantauan dari server.', 'error');
        }
    }

    if (isClientAdminPage) {
        loadAdminDashboardData();

        const btnRefresh = document.getElementById('btnRefreshAdminData');
        if (btnRefresh) {
            btnRefresh.addEventListener('click', () => {
                loadAdminDashboardData();
                showToast('Data posko berhasil disinkronkan.', 'success');
            });
        }

        document.querySelectorAll('.btn-logout-action').forEach((btn) => {
            btn.addEventListener('click', async () => {
                try {
                    await fetch('../api/auth.php?action=logout', {
                        method: 'POST',
                        headers: { 'X-CSRF-Token': currentCsrfToken || '' },
                        credentials: 'same-origin'
                    });
                } catch (e) {}
                sessionStorage.clear();
                localStorage.removeItem('isLoggedIn');
                localStorage.removeItem('userRole');
                localStorage.removeItem('userName');
                localStorage.removeItem('userEmail');
                localStorage.removeItem('userAvatar');
                localStorage.removeItem('adminEmail');
                localStorage.removeItem('adminSession');
                localStorage.removeItem('donasi_form_draft_v2');
                localStorage.removeItem('user_donasi_history');
                localStorage.removeItem('device_google_accounts_v2');
                window.location.replace('login.html?logout=1');
            });
        });
    }
});
