/* Refresh status pages for multiple users without interrupting form entry. */
(() => {
    const interval = Number(document.body.dataset.liveRefresh || 20000);
    if (!Number.isFinite(interval) || interval < 5000) return;

    const isEditing = () => /^(INPUT|SELECT|TEXTAREA)$/i.test(document.activeElement?.tagName || '');
    const reload = () => {
        if (document.visibilityState !== 'visible' || isEditing()) return;
        sessionStorage.setItem('we-booking-scroll-y', String(window.scrollY));
        window.location.reload();
    };

    const savedY = Number(sessionStorage.getItem('we-booking-scroll-y'));
    if (Number.isFinite(savedY) && savedY > 0) {
        window.scrollTo(0, savedY);
        sessionStorage.removeItem('we-booking-scroll-y');
    }
    window.setInterval(reload, interval);
})();
