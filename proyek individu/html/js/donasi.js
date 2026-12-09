document.addEventListener('DOMContentLoaded', () => {
    // 1. Guard Protected Route & Sesi Pengguna Terverifikasi Server
    const btnOpenLogin = document.querySelector('#btn-open-login');
    const navAdminItem = document.querySelector('#nav-admin-item');
    const riwayatListEl = document.querySelector('#riwayat-donasi-list');

    let activeSessionUser = null;
    let activeCsrfToken = '';
    let isSubmittingDonasi = false;

    if (navAdminItem) {
        navAdminItem.classList.add('is-hidden');
    }

    // =========================================================================
    // A. FLOATING LABEL SYNCHRONIZATION & INTERACTIVE BUTTON RIPPLE
    // =========================================================================
    const floatingInputs = Array.from(document.querySelectorAll('.floating-donasi-control .floating-donasi-input'));

    function syncFloatingControl(inputEl) {
        const wrap = inputEl ? inputEl.closest('.floating-donasi-control') : null;
        if (!wrap) return;
        const isDateInput = inputEl.type === 'date';
        const hasVal = isDateInput || String(inputEl.value || '').trim().length > 0;
        wrap.classList.toggle('has-value', hasVal);
    }

    function syncAllFloatingControls() {
        floatingInputs.forEach(syncFloatingControl);
    }

    floatingInputs.forEach((inputEl) => {
        inputEl.addEventListener('input', () => syncFloatingControl(inputEl));
        inputEl.addEventListener('change', () => syncFloatingControl(inputEl));
        inputEl.addEventListener('blur', () => syncFloatingControl(inputEl));
    });

    function attachButtonRipple(root = document) {
        root.querySelectorAll('.anim-btn, .btn-cancel-history').forEach((btn) => {
            if (btn.dataset.rippleBound === '1') return;
            btn.dataset.rippleBound = '1';
            btn.addEventListener('pointerdown', (e) => {
                const rect = btn.getBoundingClientRect();
                const size = Math.max(rect.width, rect.height);
                const wave = document.createElement('span');
                wave.className = 'btn-ripple-wave';
                wave.style.width = `${size}px`;
                wave.style.height = `${size}px`;
                wave.style.left = `${e.clientX - rect.left - size / 2}px`;
                wave.style.top = `${e.clientY - rect.top - size / 2}px`;
                btn.appendChild(wave);
                setTimeout(() => wave.remove(), 600);
            });
        });
    }

    attachButtonRipple();

    // =========================================================================
    // B. VERIFIKASI SESI DONATUR & RIWAYAT PENGAJUAN
    // =========================================================================
    async function verifyDonorSessionAndLoadHistory() {
        try {
            const res = await fetch('../api/auth.php?action=check_session', {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });

            if (res.status === 401) {
                sessionStorage.clear();
                localStorage.removeItem('isLoggedIn');
                localStorage.removeItem('userRole');
                localStorage.removeItem('userName');
                localStorage.removeItem('userEmail');
                localStorage.removeItem('userAvatar');
                window.location.replace('login.html?redirect=donasi.html&error=unauthenticated');
                return;
            }

            const data = await res.json();
            if (!res.ok || !data.authenticated || !data.user) {
                window.location.replace('login.html?redirect=donasi.html&error=unauthenticated');
                return;
            }

            activeSessionUser = data.user;
            activeCsrfToken = data.csrf_token || '';

            if (navAdminItem) {
                if (activeSessionUser.role === 'admin') {
                    navAdminItem.classList.remove('is-hidden');
                } else {
                    navAdminItem.classList.add('is-hidden');
                }
            }

            const elNama = document.querySelector('#nama-donatur');
            const elEmail = document.querySelector('#email-donatur');
            if (elNama && !elNama.value) {
                elNama.value = activeSessionUser.nama_lengkap || activeSessionUser.nama || '';
            }
            if (elEmail && !elEmail.value) {
                elEmail.value = activeSessionUser.email || '';
            }
            syncAllFloatingControls();

            if (btnOpenLogin) {
                btnOpenLogin.replaceChildren();
                const rawAvatar = String(activeSessionUser.foto_profil || '');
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
                    if (confirm('Apakah Anda yakin ingin keluar (Logout)?')) {
                        try {
                            await fetch('../api/auth.php?action=logout', {
                                method: 'POST',
                                credentials: 'same-origin'
                            });
                        } catch (err) {}
                        sessionStorage.clear();
                        localStorage.removeItem('isLoggedIn');
                        localStorage.removeItem('userRole');
                        localStorage.removeItem('userName');
                        localStorage.removeItem('userEmail');
                        localStorage.removeItem('userAvatar');
                        window.location.replace('login.html?logout=1');
                    }
                };
            }

            await loadMyDonationHistory();
        } catch (err) {
            window.location.replace('login.html?redirect=donasi.html&error=unauthenticated');
        }
    }

    async function loadMyDonationHistory() {
        if (!riwayatListEl) return;
        try {
            const res = await fetch('../api/donasi.php', {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            const json = await res.json();
            riwayatListEl.replaceChildren();

            if (!res.ok || json.status !== 'success' || !Array.isArray(json.data) || json.data.length === 0) {
                const emptyP = document.createElement('p');
                emptyP.className = 'history-empty-text';
                emptyP.textContent = 'Belum ada pengajuan donasi yang tercatat pada akun Anda.';
                riwayatListEl.appendChild(emptyP);
                return;
            }

            if (json.csrf_token) {
                activeCsrfToken = json.csrf_token;
            }

            json.data.forEach((item) => {
                const card = document.createElement('div');
                card.className = 'history-item-card';

                const left = document.createElement('div');
                left.className = 'history-item-info';

                const codeStrong = document.createElement('strong');
                codeStrong.className = 'history-item-title';
                codeStrong.textContent = `DNS-${String(item.id).padStart(4, '0')} \u2014 ${item.nama_barang || 'Bantuan'} (${item.jumlah || 0} ${item.satuan || 'unit'})`;

                const subMeta = document.createElement('span');
                subMeta.className = 'history-item-meta';
                subMeta.textContent = `Posko: ${item.nama_posko || '-'} | Jadwal Kirim: ${item.estimasi_pengiriman || '-'}`;
                left.append(codeStrong, subMeta);

                if (item.catatan_admin) {
                    const noteP = document.createElement('p');
                    noteP.className = 'history-item-note';
                    noteP.textContent = `Catatan Admin: ${item.catatan_admin}`;
                    left.appendChild(noteP);
                }

                const right = document.createElement('div');
                right.className = 'history-item-actions';

                const badge = document.createElement('span');
                badge.className = 'history-status-badge';

                if (item.status === 'disetujui') {
                    badge.classList.add('history-status-disetujui');
                    badge.textContent = 'Disetujui';
                } else if (item.status === 'ditolak') {
                    badge.classList.add('history-status-ditolak');
                    badge.textContent = 'Ditolak';
                } else {
                    badge.classList.add('history-status-menunggu');
                    badge.textContent = 'Menunggu';
                }
                right.appendChild(badge);

                if (item.status === 'menunggu') {
                    const btnCancel = document.createElement('button');
                    btnCancel.type = 'button';
                    btnCancel.className = 'btn-cancel-history';
                    btnCancel.textContent = 'Batalkan';
                    btnCancel.addEventListener('click', async () => {
                        if (!confirm('Batalkan pengajuan donasi ini?')) return;
                        const delRes = await fetch('../api/donasi.php', {
                            method: 'DELETE',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                            credentials: 'same-origin',
                            body: JSON.stringify({ donasi_id: item.id, csrf_token: activeCsrfToken })
                        });
                        if (delRes.ok) {
                            await loadMyDonationHistory();
                        }
                    });
                    right.appendChild(btnCancel);
                }

                card.append(left, right);
                riwayatListEl.appendChild(card);
            });

            attachButtonRipple(riwayatListEl);
        } catch (err) {}
    }

    const storedUserName = localStorage.getItem('userName');
    const storedUserEmail = localStorage.getItem('userEmail');
    verifyDonorSessionAndLoadHistory();

    // =========================================================================
    // C. SELEKTOR ELEMEN FORMULIR & MODAL
    // =========================================================================
    const formDonasi = document.querySelector('#donasi-form');
    const inputNama = document.querySelector('#nama-donatur');
    const inputEmail = document.querySelector('#email-donatur');
    const inputAlamat = document.querySelector('#alamat-donatur');
    const inputKategori = document.querySelector('#kategori-barang');
    const inputJumlah = document.querySelector('#jumlah-unit');
    const inputPosko = document.querySelector('#posko-tujuan');
    const inputTanggal = document.querySelector('#tanggal-pengiriman');
    const textareaDetail = document.querySelector('#detail-barang');
    const checkKelayakan = document.querySelector('#check-kelayakan');

    // Selektor Unggah Foto
    const inputFoto = document.querySelector('#input-foto-barang');
    const dropZoneFoto = document.querySelector('#drop-zone-foto');
    const previewFotoBox = document.querySelector('#preview-foto-box');
    const previewFotoImg = document.querySelector('#preview-foto-img');
    const previewFotoName = document.querySelector('#preview-foto-name');
    const previewFotoSize = document.querySelector('#preview-foto-size');
    const btnHapusFoto = document.querySelector('#btn-hapus-foto');
    const errorFoto = document.querySelector('#error-foto');

    let currentFotoBase64 = null;

    // Selektor Draft & Error
    const draftStatusEl = document.querySelector('#draft-status');
    const btnClearDraft = document.querySelector('#btn-clear-draft');
    const errorSummary = document.querySelector('#errorSummary');
    const errorList = document.querySelector('#errorList');

    // Selektor Dialog Modal Loading & Sukses
    const modalSukses = document.querySelector('#modal-sukses');
    const modalStateLoading = document.querySelector('#modal-state-loading');
    const modalStateSuccess = document.querySelector('#modal-state-success');
    const modalTargetEmail = document.querySelector('#modal-target-email');
    const modalSummaryContent = document.querySelector('#modal-summary-content');
    const modalSummaryPhotoContainer = document.querySelector('#modal-summary-photo-container');
    const modalSummaryPhoto = document.querySelector('#modal-summary-photo');
    const btnModalDashboard = document.querySelector('#btn-modal-dashboard');
    const btnModalAgain = document.querySelector('#btn-modal-again');
    const btnSubmitLabel = document.querySelector('#btn-submit-label');

    const STORAGE_KEY_DRAFT = 'donasi_form_draft_v2';

    if (storedUserName && inputNama && !inputNama.value) {
        inputNama.value = storedUserName;
    }
    if (storedUserEmail && inputEmail && !inputEmail.value) {
        inputEmail.value = storedUserEmail;
    }

    // Helper parser tanggal ketikan fleksibel (DD-MM-YYYY, DD/MM/YYYY, YYYY-MM-DD, atau "28 Nov 2026")
    const MONTH_MAP = {
        jan: 1, januari: 1, january: 1,
        feb: 2, februari: 2, february: 2,
        mar: 3, maret: 3, march: 3,
        apr: 4, april: 4,
        mei: 5, may: 5,
        jun: 6, juni: 6, june: 6,
        jul: 7, juli: 7, july: 7,
        agu: 8, ags: 8, agustus: 8, aug: 8, august: 8,
        sep: 9, sept: 9, september: 9,
        okt: 10, oktober: 10, oct: 10, october: 10,
        nov: 11, november: 11,
        des: 12, desember: 12, dec: 12, december: 12
    };

    function parseTypedDateToIso(rawInput) {
        const str = String(rawInput || '').trim();
        if (!str) return null;

        let year = 0;
        let month = 0;
        let day = 0;

        let m = str.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/);
        if (m) {
            year = Number(m[1]);
            month = Number(m[2]);
            day = Number(m[3]);
        } else {
            m = str.match(/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/);
            if (m) {
                day = Number(m[1]);
                month = Number(m[2]);
                year = Number(m[3]);
            } else {
                m = str.toLowerCase().match(/^(\d{1,2})\s+([a-z]+)\s+(\d{4})$/);
                if (m && MONTH_MAP[m[2]]) {
                    day = Number(m[1]);
                    month = MONTH_MAP[m[2]];
                    year = Number(m[3]);
                } else {
                    return null;
                }
            }
        }

        if (month < 1 || month > 12 || day < 1 || day > 31 || year < 2024 || year > 2100) {
            return null;
        }

        const check = new Date(year, month - 1, day);
        if (check.getFullYear() !== year || check.getMonth() !== month - 1 || check.getDate() !== day) {
            return null;
        }

        const iso = `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        return { dateObj: check, iso };
    }

    // Set batas tanggal minimum (hari ini) & buka popup kalender saat input tanggal diklik
    if (inputTanggal) {
        const now = new Date();
        const todayIso = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
        inputTanggal.min = todayIso;
        if (!inputTanggal.value) {
            inputTanggal.value = todayIso;
        }
        inputTanggal.addEventListener('click', () => {
            if (typeof inputTanggal.showPicker === 'function') {
                try {
                    inputTanggal.showPicker();
                } catch (err) {}
            }
        });
    }

    // =========================================================================
    // D. LOGIKA UNGGAH FOTO KONDISI BARANG
    // =========================================================================
    function isSafeImageSrc(val) {
        if (typeof val !== 'string') return false;
        const trimmed = val.trim();
        return /^data:image\/(jpeg|jpg|png|webp|gif);base64,[A-Za-z0-9+/=\s]+$/i.test(trimmed)
            || trimmed.startsWith('uploads/')
            || trimmed.startsWith('../uploads/')
            || trimmed.startsWith('https://');
    }

    function handleFotoFile(file) {
        if (!file) return;

        if (!file.type.startsWith('image/')) {
            if (errorFoto) errorFoto.textContent = 'Berkas yang dipilih harus berupa gambar (JPG, PNG, atau WEBP).';
            return;
        }

        if (file.size > 5 * 1024 * 1024) {
            if (errorFoto) errorFoto.textContent = 'Ukuran gambar maksimal 5 MB.';
            return;
        }

        if (errorFoto) errorFoto.textContent = '';

        const reader = new FileReader();
        reader.onload = (e) => {
            currentFotoBase64 = e.target.result;

            if (previewFotoImg && isSafeImageSrc(currentFotoBase64)) {
                previewFotoImg.src = currentFotoBase64;
            }
            if (previewFotoName) previewFotoName.textContent = file.name;
            if (previewFotoSize) {
                const kb = (file.size / 1024).toFixed(1);
                previewFotoSize.textContent = kb > 1024 ? `${(kb / 1024).toFixed(2)} MB` : `${kb} KB`;
            }

            if (dropZoneFoto) dropZoneFoto.classList.add('is-hidden');
            if (previewFotoBox) previewFotoBox.classList.add('show');
            saveDraft();
        };
        reader.readAsDataURL(file);
    }

    if (dropZoneFoto && inputFoto) {
        dropZoneFoto.addEventListener('click', () => inputFoto.click());

        dropZoneFoto.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropZoneFoto.classList.add('dragover');
        });

        dropZoneFoto.addEventListener('dragleave', () => {
            dropZoneFoto.classList.remove('dragover');
        });

        dropZoneFoto.addEventListener('drop', (e) => {
            e.preventDefault();
            dropZoneFoto.classList.remove('dragover');
            if (e.dataTransfer.files && e.dataTransfer.files[0]) {
                handleFotoFile(e.dataTransfer.files[0]);
            }
        });

        inputFoto.addEventListener('change', () => {
            if (inputFoto.files && inputFoto.files[0]) {
                handleFotoFile(inputFoto.files[0]);
            }
        });
    }

    if (btnHapusFoto) {
        btnHapusFoto.addEventListener('click', () => {
            currentFotoBase64 = null;
            if (inputFoto) inputFoto.value = '';
            if (previewFotoImg) previewFotoImg.src = 'data:image/gif;base64,R0lGODlhAQABAAAAACwAAAAAAQABAAA=';
            if (previewFotoBox) previewFotoBox.classList.remove('show');
            if (dropZoneFoto) dropZoneFoto.classList.remove('is-hidden');
            saveDraft();
        });
    }

    // =========================================================================
    // E. SIMPAN & PULIHKAN DRAFT OTOMATIS
    // =========================================================================
    function setDraftStatusMessage(message) {
        if (!draftStatusEl) return;
        draftStatusEl.textContent = message;
    }

    function restoreDraft() {
        localStorage.removeItem('donasi_form_draft');
        const raw = localStorage.getItem(STORAGE_KEY_DRAFT);
        if (!raw) {
            syncAllFloatingControls();
            return;
        }

        try {
            const data = JSON.parse(raw);
            if (data.nama && inputNama) inputNama.value = data.nama;
            if (data.email && inputEmail) inputEmail.value = data.email;
            if (data.alamat && inputAlamat) inputAlamat.value = data.alamat;
            if (data.kategori && inputKategori) inputKategori.value = data.kategori;
            if (data.jumlah && inputJumlah) inputJumlah.value = data.jumlah;
            if (data.posko && inputPosko) inputPosko.value = data.posko;
            if (data.tanggal && inputTanggal) {
                const parsedDraftDate = parseTypedDateToIso(data.tanggal);
                if (parsedDraftDate) {
                    inputTanggal.value = parsedDraftDate.iso;
                }
            }
            if (data.detail && textareaDetail) textareaDetail.value = data.detail;
            if (data.kelayakan && checkKelayakan) checkKelayakan.checked = Boolean(data.kelayakan);

            if (data.foto && isSafeImageSrc(data.foto)) {
                currentFotoBase64 = data.foto;
                if (previewFotoImg) previewFotoImg.src = currentFotoBase64;
                if (previewFotoName) previewFotoName.textContent = data.fotoName || 'foto-tersimpan.jpg';
                if (previewFotoSize) previewFotoSize.textContent = 'Tersimpan di draft';
                if (dropZoneFoto) dropZoneFoto.classList.add('is-hidden');
                if (previewFotoBox) previewFotoBox.classList.add('show');
            }

            setDraftStatusMessage('Draft isian sebelumnya berhasil dipulihkan otomatis.');
        } catch (err) {}

        syncAllFloatingControls();
    }

    function saveDraft() {
        const draft = {
            nama: inputNama ? inputNama.value : '',
            email: inputEmail ? inputEmail.value : '',
            alamat: inputAlamat ? inputAlamat.value : '',
            kategori: inputKategori ? inputKategori.value : '',
            jumlah: inputJumlah ? inputJumlah.value : '',
            posko: inputPosko ? inputPosko.value : '',
            tanggal: inputTanggal ? inputTanggal.value : '',
            detail: textareaDetail ? textareaDetail.value : '',
            kelayakan: checkKelayakan ? checkKelayakan.checked : false,
            foto: currentFotoBase64,
            fotoName: previewFotoName ? previewFotoName.textContent : ''
        };
        try {
            localStorage.setItem(STORAGE_KEY_DRAFT, JSON.stringify(draft));
        } catch (e) {}
        setDraftStatusMessage('Perubahan tersimpan otomatis di draft peramban.');
    }

    if (formDonasi) {
        formDonasi.addEventListener('input', (ev) => {
            const target = ev.target;
            if (target && target.getAttribute('aria-invalid') === 'true') {
                target.removeAttribute('aria-invalid');
                const fieldWrap = target.closest('.field');
                if (fieldWrap) {
                    fieldWrap.removeAttribute('data-invalid');
                    const errSpan = fieldWrap.querySelector('.field-error');
                    if (errSpan) errSpan.textContent = '';
                }
            }
            saveDraft();
        });
    }

    if (btnClearDraft) {
        btnClearDraft.addEventListener('click', () => {
            if (confirm('Kosongkan seluruh isian formulir saat ini?')) {
                localStorage.removeItem(STORAGE_KEY_DRAFT);
                formDonasi.reset();
                resetErrors();
                currentFotoBase64 = null;
                if (inputFoto) inputFoto.value = '';
                if (previewFotoBox) previewFotoBox.classList.remove('show');
                if (dropZoneFoto) dropZoneFoto.classList.remove('is-hidden');
                if (activeSessionUser) {
                    if (inputNama) inputNama.value = activeSessionUser.nama_lengkap || activeSessionUser.nama || '';
                    if (inputEmail) inputEmail.value = activeSessionUser.email || '';
                }
                syncAllFloatingControls();
                setDraftStatusMessage('Formulir telah dikosongkan.');
            }
        });
    }

    // =========================================================================
    // F. KONTROL POP-UP MODAL LOADING (TAHAP 1) & SUKSES (TAHAP 2)
    // =========================================================================
    function openLoadingModal() {
        if (!modalSukses) return;
        isSubmittingDonasi = true;
        if (modalStateLoading) modalStateLoading.classList.remove('is-hidden');
        if (modalStateSuccess) modalStateSuccess.classList.add('is-hidden');

        if (typeof modalSukses.showModal === 'function') {
            if (!modalSukses.open) modalSukses.showModal();
        } else {
            modalSukses.setAttribute('open', '');
        }
    }

    function closeDonasiModal() {
        if (!modalSukses) return;
        isSubmittingDonasi = false;
        if (typeof modalSukses.close === 'function' && modalSukses.open) {
            modalSukses.close();
        } else {
            modalSukses.removeAttribute('open');
        }
    }

    function transitionModalToSuccess(resiKode, data) {
        isSubmittingDonasi = false;

        const submittedData = {
            id: Date.now(),
            resi: resiKode,
            nama: data.nama,
            email: data.email,
            alamat: data.alamat,
            kategori: data.kategori,
            jumlah: data.jumlah_donasi,
            posko: data.posko,
            tanggal: data.tanggal,
            detail: data.detail,
            foto: data.foto,
            waktu: new Date().toLocaleString('id-ID')
        };

        try {
            const list = JSON.parse(localStorage.getItem('user_donasi_history') || '[]');
            list.unshift(submittedData);
            localStorage.setItem('user_donasi_history', JSON.stringify(list));
        } catch (err) {}

        if (modalTargetEmail) {
            modalTargetEmail.textContent = submittedData.email || '-';
        }

        if (modalSummaryPhotoContainer && modalSummaryPhoto) {
            if (submittedData.foto && isSafeImageSrc(submittedData.foto)) {
                modalSummaryPhoto.src = submittedData.foto;
                modalSummaryPhotoContainer.style.display = 'block';
            } else {
                modalSummaryPhotoContainer.style.display = 'none';
            }
        }

        if (modalSummaryContent) {
            const grid = document.createElement('div');
            grid.className = 'modal-summary-grid';

            const appendRow = (label, valueNodeOrText) => {
                const p = document.createElement('p');
                p.className = 'modal-summary-row';
                const strong = document.createElement('strong');
                strong.textContent = `${label}: `;
                p.appendChild(strong);
                if (typeof valueNodeOrText === 'string') {
                    p.appendChild(document.createTextNode(valueNodeOrText));
                } else {
                    p.appendChild(valueNodeOrText);
                }
                grid.appendChild(p);
            };

            const resiSpan = document.createElement('span');
            resiSpan.className = 'modal-resi-code';
            resiSpan.textContent = String(submittedData.resi || '');

            const statusSpan = document.createElement('span');
            statusSpan.className = 'modal-status-ok';
            statusSpan.textContent = 'Menunggu Verifikasi Admin';

            appendRow('Nomor Resi', resiSpan);
            appendRow('Nama Donatur', String(submittedData.nama || '-'));
            appendRow('Alamat Pengirim', String(submittedData.alamat || '-'));
            appendRow('Bantuan', `${submittedData.kategori || '-'} (${submittedData.jumlah || 0} unit)`);
            appendRow('Posko Tujuan', String(submittedData.posko || '-'));
            appendRow('Estimasi Kirim', String(submittedData.tanggal || '-'));
            appendRow('Status', statusSpan);

            modalSummaryContent.replaceChildren(grid);
        }

        if (modalStateLoading) modalStateLoading.classList.add('is-hidden');
        if (modalStateSuccess) modalStateSuccess.classList.remove('is-hidden');

        if (modalSukses) {
            if (typeof modalSukses.showModal === 'function') {
                if (!modalSukses.open) modalSukses.showModal();
            } else {
                modalSukses.setAttribute('open', '');
            }
        }

        localStorage.removeItem(STORAGE_KEY_DRAFT);
        if (formDonasi) formDonasi.reset();
        currentFotoBase64 = null;
        if (inputFoto) inputFoto.value = '';
        if (previewFotoBox) previewFotoBox.classList.remove('show');
        if (dropZoneFoto) dropZoneFoto.classList.remove('is-hidden');
        if (activeSessionUser) {
            if (inputNama) inputNama.value = activeSessionUser.nama_lengkap || activeSessionUser.nama || '';
            if (inputEmail) inputEmail.value = activeSessionUser.email || '';
        }
        syncAllFloatingControls();
    }

    // Cegah penutupan modal via tombol Esc selama tahap Loading pengiriman berlangsung
    if (modalSukses) {
        modalSukses.addEventListener('cancel', (e) => {
            if (isSubmittingDonasi) {
                e.preventDefault();
            }
        });

        modalSukses.addEventListener('click', (e) => {
            if (!isSubmittingDonasi && e.target === modalSukses) {
                closeDonasiModal();
            }
        });
    }

    // Dukungan parameter status sukses dari redirect PHP (?status=sukses atau ?success=1)
    const pageParams = new URLSearchParams(window.location.search);
    if (pageParams.get('status') === 'sukses' || pageParams.get('success') === '1') {
        transitionModalToSuccess(pageParams.get('resi') || 'DNS-VERIFIED', {
            nama: storedUserName || 'Donatur',
            email: storedUserEmail || '-',
            alamat: '-',
            kategori: 'Bantuan Logistik',
            jumlah_donasi: 1,
            posko: 'Posko Tanggap Bencana',
            tanggal: new Date().toISOString().slice(0, 10),
            detail: '-',
            foto: null
        });
    }

    // =========================================================================
    // G. VALIDASI INPUT KETIKAN & PENGIRIMAN KE REST API
    // =========================================================================
    function resetErrors() {
        if (errorSummary) errorSummary.classList.add('is-hidden');
        if (errorList) errorList.replaceChildren();
        if (!formDonasi) return;
        formDonasi.querySelectorAll('.field-error').forEach((span) => {
            span.textContent = '';
        });
        formDonasi.querySelectorAll('.field').forEach((fld) => {
            fld.removeAttribute('data-invalid');
        });
        formDonasi.querySelectorAll('input, textarea').forEach((el) => {
            el.removeAttribute('aria-invalid');
        });
    }

    function markError(inputEl, errorSpanId, message) {
        if (inputEl) {
            inputEl.setAttribute('aria-invalid', 'true');
            const fieldWrap = inputEl.closest('.field');
            if (fieldWrap) fieldWrap.setAttribute('data-invalid', 'true');
        }
        const errSpan = document.querySelector(`#${errorSpanId}`);
        if (errSpan) errSpan.textContent = message;
    }

    if (formDonasi) {
        formDonasi.addEventListener('submit', (e) => {
            e.preventDefault();
            if (isSubmittingDonasi) return;

            resetErrors();
            const errors = [];

            const namaVal = inputNama ? inputNama.value.trim() : '';
            if (namaVal.length < 2) {
                const msg = 'Nama lengkap donatur wajib diketik (minimal 2 karakter).';
                markError(inputNama, 'error-nama', msg);
                errors.push({ el: inputNama, msg });
            }

            const emailVal = inputEmail ? inputEmail.value.trim() : '';
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailVal || !emailRegex.test(emailVal)) {
                const msg = 'Ketik alamat email aktif dengan format yang benar (contoh: nama@gmail.com).';
                markError(inputEmail, 'error-email', msg);
                errors.push({ el: inputEmail, msg });
            }

            const alamatVal = inputAlamat ? inputAlamat.value.trim() : '';
            if (alamatVal.length < 5) {
                const msg = 'Alamat pengirim wajib diketik (minimal 5 karakter).';
                markError(inputAlamat, 'error-alamat', msg);
                errors.push({ el: inputAlamat, msg });
            }

            const kategoriVal = inputKategori ? inputKategori.value.trim() : '';
            if (kategoriVal.length < 3) {
                const msg = 'Ketik jenis atau nama barang donasi (minimal 3 karakter).';
                markError(inputKategori, 'error-kategori', msg);
                errors.push({ el: inputKategori, msg });
            }

            const rawJumlah = inputJumlah ? inputJumlah.value.trim().replace(/[^0-9]/g, '') : '';
            const jml = rawJumlah !== '' ? Number(rawJumlah) : NaN;
            if (!Number.isInteger(jml) || jml < 1 || jml > 5000) {
                const msg = 'Ketik jumlah barang berupa angka antara 1 sampai 5000.';
                markError(inputJumlah, 'error-jumlah', msg);
                errors.push({ el: inputJumlah, msg });
            }

            const detailVal = textareaDetail ? textareaDetail.value.trim() : '';
            if (detailVal.length < 10) {
                const msg = 'Spesifikasi dan kondisi barang minimal 10 karakter.';
                markError(textareaDetail, 'error-detail', msg);
                errors.push({ el: textareaDetail, msg });
            }

            const poskoVal = inputPosko ? inputPosko.value.trim() : '';
            if (poskoVal.length < 3) {
                const msg = 'Ketik nama posko penerima tujuan (minimal 3 karakter).';
                markError(inputPosko, 'error-posko', msg);
                errors.push({ el: inputPosko, msg });
            }

            const rawTanggal = inputTanggal ? inputTanggal.value.trim() : '';
            const parsedDate = parseTypedDateToIso(rawTanggal);
            if (!parsedDate) {
                const msg = 'Pilih tanggal estimasi pengiriman dari kalender.';
                markError(inputTanggal, 'error-tanggal', msg);
                errors.push({ el: inputTanggal, msg });
            } else {
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                if (parsedDate.dateObj < today) {
                    const msg = 'Tanggal pengiriman tidak boleh berada di masa lampau.';
                    markError(inputTanggal, 'error-tanggal', msg);
                    errors.push({ el: inputTanggal, msg });
                }
            }

            if (checkKelayakan && !checkKelayakan.checked) {
                const msg = 'Centang pernyataan kelayakan barang sebelum mengirim pengajuan.';
                markError(checkKelayakan, 'error-kelayakan', msg);
                errors.push({ el: checkKelayakan, msg });
            }

            if (errors.length > 0) {
                errors.forEach((err) => {
                    const li = document.createElement('li');
                    const a = document.createElement('a');
                    a.href = `#${err.el ? err.el.id : 'donasi-form'}`;
                    a.className = 'error-summary-link';
                    a.textContent = err.msg;
                    a.addEventListener('click', (ev) => {
                        ev.preventDefault();
                        if (err.el) err.el.focus();
                    });
                    li.appendChild(a);
                    if (errorList) errorList.appendChild(li);
                });
                if (errorSummary) {
                    errorSummary.classList.remove('is-hidden');
                    errorSummary.focus();
                }
                if (errors[0].el) errors[0].el.focus();
                return;
            }

            let noResi = 'DNS-' + Math.floor(100000 + Math.random() * 900000);
            const submitBtn = formDonasi.querySelector('button[type="submit"]');
            const originalBtnText = btnSubmitLabel ? btnSubmitLabel.textContent : 'Kirim Pengajuan Donasi';

            if (submitBtn) {
                submitBtn.disabled = true;
            }
            if (btnSubmitLabel) {
                btnSubmitLabel.textContent = 'Memproses donasi...';
            }

            // Tampilkan Pop-Up Modal Tahap 1: State Loading
            openLoadingModal();
            const requestStartTime = Date.now();

            const payloadData = {
                nama: namaVal,
                email: emailVal,
                alamat: alamatVal,
                kategori: kategoriVal,
                jumlah_donasi: jml,
                posko: poskoVal,
                tanggal: parsedDate.iso,
                detail: detailVal,
                foto: currentFotoBase64,
                csrf_token: activeCsrfToken
            };

            fetch('../api/donasi.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': activeCsrfToken
                },
                credentials: 'same-origin',
                body: JSON.stringify(payloadData)
            })
            .then(async (res) => {
                if (res.status === 401) {
                    closeDonasiModal();
                    window.location.replace('login.html?redirect=donasi.html&error=unauthenticated');
                    return null;
                }
                const json = await res.json().catch(() => null);
                const elapsed = Date.now() - requestStartTime;
                const minLoadingDelay = Math.max(0, 680 - elapsed);

                await new Promise((resolve) => setTimeout(resolve, minLoadingDelay));

                if (!res.ok || !json || json.status !== 'success') {
                    closeDonasiModal();
                    const errMsg = (json && json.message) ? json.message : 'Gagal menyimpan pengajuan donasi ke server.';
                    if (errorList && errorSummary) {
                        errorList.replaceChildren();
                        const li = document.createElement('li');
                        li.textContent = errMsg;
                        errorList.appendChild(li);
                        errorSummary.classList.remove('is-hidden');
                        errorSummary.focus();
                    }
                    return null;
                }
                return json;
            })
            .then((resData) => {
                if (!resData) return;
                if (resData.data && resData.data.no_resi) {
                    noResi = resData.data.no_resi;
                }
                // Transisikan Pop-Up Modal ke Tahap 2: State Sukses ("Terima kasih sudah berdonasi")
                transitionModalToSuccess(noResi, payloadData);
                loadMyDonationHistory();
            })
            .catch((err) => {
                closeDonasiModal();
                console.warn('Gagal mengirim pengajuan ke server:', err);
            })
            .finally(() => {
                if (submitBtn) {
                    submitBtn.disabled = false;
                }
                if (btnSubmitLabel) {
                    btnSubmitLabel.textContent = originalBtnText;
                }
            });
        });
    }

    if (btnModalDashboard) {
        btnModalDashboard.addEventListener('click', () => {
            window.location.href = 'dashboard.html';
        });
    }

    if (btnModalAgain) {
        btnModalAgain.addEventListener('click', () => {
            closeDonasiModal();
            if (window.lenis) {
                window.lenis.scrollTo(0);
            } else {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        });
    }

    restoreDraft();
});
