/**
 * uygulama-kur.js — "Uygulamayı İndir" alanı (PWA kurulumu)
 *
 * <head> içinde SENKRON yüklenir: beforeinstallprompt olayı sayfa bitmeden
 * gelebilir, kaçırılırsa tek dokunuşla kurulum düğmesi çalışmaz.
 *
 * <html> üzerine koyduğu sınıflar (stilleri header.php'de):
 *   dp-standalone   → sayfa zaten kurulu uygulamada açık; kurulum alanları gizlenir
 *   dp-show-install → üstteki kurulum şeridi gösterilsin
 *   dp-can-install  → tarayıcı tek dokunuşla kuruluma hazır
 *
 * [data-dp-install] taşıyan bağlantılar /uygulama.php'ye gider; tarayıcı
 * destekliyorsa tıklama sayfaya gitmek yerine kurulum penceresini açar.
 */
(function () {
    'use strict';

    var root = document.documentElement;
    var DISMISS_KEY = 'dpInstallDismissedAt';
    var INSTALLED_KEY = 'dpInstalled';
    var DISMISS_DAYS = 14;
    var deferredPrompt = null;

    // Gizli sekmede localStorage hata fırlatabilir
    function getItem(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    function setItem(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
    function removeItem(k) { try { localStorage.removeItem(k); } catch (e) {} }

    function isStandalone() {
        return window.navigator.standalone === true ||
            (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches);
    }

    function detectPlatform() {
        var ua = navigator.userAgent || '';
        if (/iPad/.test(ua)) return 'ipad';
        if (/iPhone|iPod/.test(ua)) return 'iphone';
        // iPadOS kendini Mac olarak tanıtır; dokunmatik ekrandan ayırt edilir
        if (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1) return 'ipad';
        if (/Android/.test(ua)) return 'android';
        return 'bilgisayar';
    }

    // Instagram, Facebook vb. uygulamaların içindeki tarayıcıdan kurulum yapılamaz
    function isInAppBrowser() {
        return /Instagram|FBAN|FBAV|FB_IAB|Twitter|TikTok|musical_ly|Snapchat|LinkedInApp|; wv\)/i
            .test(navigator.userAgent || '');
    }

    function dismissedRecently() {
        var at = parseInt(getItem(DISMISS_KEY) || '0', 10);
        return at > 0 && (Date.now() - at) < DISMISS_DAYS * 24 * 60 * 60 * 1000;
    }

    function refresh() {
        var standalone = isStandalone();
        root.classList.toggle('dp-standalone', standalone);
        root.classList.toggle('dp-can-install', !standalone && !!deferredPrompt);
        root.classList.toggle('dp-show-install',
            !standalone && !dismissedRecently() && getItem(INSTALLED_KEY) !== '1');
    }

    function promptInstall() {
        if (!deferredPrompt) return;
        var p = deferredPrompt;
        deferredPrompt = null; // olay yalnızca bir kez kullanılabilir
        p.prompt();
        p.userChoice.then(function (choice) {
            if (choice && choice.outcome === 'dismissed') setItem(DISMISS_KEY, String(Date.now()));
            refresh();
        }, refresh);
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredPrompt = e;
        // Bu olay yalnızca uygulama kurulu DEĞİLKEN gelir (kaldırılmış olabilir)
        removeItem(INSTALLED_KEY);
        refresh();
    });

    window.addEventListener('appinstalled', function () {
        deferredPrompt = null;
        setItem(INSTALLED_KEY, '1');
        refresh();
        document.dispatchEvent(new CustomEvent('dp:installed'));
    });

    document.addEventListener('click', function (e) {
        if (!e.target || !e.target.closest) return;
        if (e.target.closest('[data-dp-install-dismiss]')) {
            setItem(DISMISS_KEY, String(Date.now()));
            refresh();
            return;
        }
        if (e.target.closest('[data-dp-install]') && deferredPrompt) {
            e.preventDefault();
            promptInstall();
        }
    });

    window.DPInstall = {
        platform: detectPlatform(),
        inAppBrowser: isInAppBrowser()
    };

    refresh();
})();
