document.addEventListener('DOMContentLoaded', () => {
    document.body.classList.add('ux-ready');

    const revealItems = document.querySelectorAll(
        '.hotel-card, .room-card, .reservation-card, .booking-card, .stat-card, main > .card'
    );

    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('ux-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.08 });

        revealItems.forEach((item, index) => {
            item.classList.add('ux-reveal');
            item.style.transitionDelay = `${Math.min(index % 6, 5) * 55}ms`;
            observer.observe(item);
        });
    } else {
        revealItems.forEach((item) => item.classList.add('ux-visible'));
    }

    document.querySelectorAll('button, .btn, [class*="btn-"]').forEach((button) => {
        button.addEventListener('click', (event) => {
            const rect = button.getBoundingClientRect();
            const ripple = document.createElement('span');
            const size = Math.max(rect.width, rect.height);
            ripple.className = 'ux-ripple';
            ripple.style.width = ripple.style.height = `${size}px`;
            ripple.style.left = `${event.clientX - rect.left - size / 2}px`;
            ripple.style.top = `${event.clientY - rect.top - size / 2}px`;
            button.appendChild(ripple);
            window.setTimeout(() => ripple.remove(), 600);
        });
    });
});

document.addEventListener('click', (event) => {
    const menuButton = event.target.closest('#mobileMenuBtn');
    if (menuButton) {
        event.preventDefault();
        event.stopImmediatePropagation();
        const menu = document.getElementById('mobileMenu');
        const isOpen = menu?.classList.toggle('show') ?? false;
        menuButton.setAttribute('aria-expanded', String(isOpen));
        menuButton.querySelector('i')?.classList.toggle('fa-bars', !isOpen);
        menuButton.querySelector('i')?.classList.toggle('fa-xmark', isOpen);
        return;
    }

    const themeButton = event.target.closest('#themeBtn');
    if (themeButton) {
        event.preventDefault();
        event.stopImmediatePropagation();
        const dark = !document.body.classList.contains('dark');
        document.body.classList.toggle('dark', dark);
        localStorage.setItem('travelora-theme', dark ? 'dark' : 'light');
        const icon = document.getElementById('themeIcon');
        icon?.classList.toggle('fa-moon', !dark);
        icon?.classList.toggle('fa-sun', dark);
    }
}, true);

document.addEventListener('DOMContentLoaded', () => {
    const dark = localStorage.getItem('travelora-theme') === 'dark';
    document.body.classList.toggle('dark', dark);
    document.getElementById('themeIcon')?.classList.toggle('fa-moon', !dark);
    document.getElementById('themeIcon')?.classList.toggle('fa-sun', dark);
});
