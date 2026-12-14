<script>
(() => {
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
    }

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        window.__pwaPrompt = e;
        window.dispatchEvent(new Event('pwa-ready'));
    });

    window.addEventListener('appinstalled', () => {
        window.__pwaPrompt = null;
        window.dispatchEvent(new Event('pwa-installed'));
    });
})();
</script>