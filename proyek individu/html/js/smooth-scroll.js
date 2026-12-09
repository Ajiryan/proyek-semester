/**
 * Inisialisasi Global Lenis Smooth Scroll (v1.3.28)
 * Aktif di seluruh halaman (Dashboard, Donasi, Login/Register, dan Panel Admin)
 * Menghormati preferensi aksesibilitas prefers-reduced-motion pengguna.
 */
(function () {
    if (typeof window === 'undefined' || typeof window.Lenis !== 'function') {
        return;
    }

    const motionMedia = window.matchMedia('(prefers-reduced-motion: no-preference)');
    const desktopPointer = window.matchMedia('(pointer: fine)');
    let lenisInstance = null;

    function createLenis() {
        // Nonaktifkan Lenis pada layar sentuh/mobile (< 1024px) agar CPU & baterai perangkat rendah tetap ringan
        if (lenisInstance || !motionMedia.matches || !desktopPointer.matches || window.innerWidth < 1024) {
            return;
        }

        lenisInstance = new window.Lenis({
            autoRaf: true,
            lerp: 0.1,
            duration: 1.15,
            smoothWheel: true,
            wheelMultiplier: 1,
            touchMultiplier: 1.4,
            allowNestedScroll: true,
            stopInertiaOnNavigate: true,
            respectReducedMotion: true,
            anchors: {
                offset: -92
            },
            prevent: function (node) {
                if (!node || typeof node.closest !== 'function') {
                    return false;
                }
                return Boolean(
                    node.closest(
                        '[data-lenis-prevent], .google-window-content, .modal-window, .modal-card, .modal-box, .sidebar-menu, .table-responsive, #news-slider-container, textarea, select'
                    )
                );
            }
        });

        window.lenis = lenisInstance;
    }

    function destroyLenis() {
        if (!lenisInstance) {
            return;
        }
        lenisInstance.destroy();
        lenisInstance = null;
        window.lenis = null;
    }

    function initSmoothScroll() {
        createLenis();

        // Gulir halus otomatis apabila halaman dibuka dengan hash tujuan (mis. dashboard.html#panduan)
        if (lenisInstance && window.location.hash && window.location.hash.length > 1) {
            try {
                const hashTarget = document.querySelector(window.location.hash);
                if (hashTarget) {
                    requestAnimationFrame(function () {
                        if (lenisInstance) {
                            lenisInstance.scrollTo(hashTarget, { offset: -92 });
                        }
                    });
                }
            } catch (e) {}
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSmoothScroll);
    } else {
        initSmoothScroll();
    }

    if (typeof motionMedia.addEventListener === 'function') {
        motionMedia.addEventListener('change', function (event) {
            if (event.matches) {
                createLenis();
            } else {
                destroyLenis();
            }
        });
    }
})();
