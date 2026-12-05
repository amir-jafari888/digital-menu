/* Monochi — landing + shared page interactions.
   No backend requests are made from this file. */
(() => {
    'use strict';

    const root = document.documentElement;
    root.classList.add('js-ready');

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---- Top app bar elevation ------------------------------------------ */
    const header = document.querySelector('[data-header]');
    if (header) {
        const onScroll = () => {
            header.classList.toggle('is-scrolled', window.scrollY > 8);
        };
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
    }

    /* ---- Mobile navigation sheet ---------------------------------------- */
    const navToggle = document.querySelector('[data-nav-toggle]');
    const navSheet = document.querySelector('[data-nav-sheet]');
    const navScrim = document.querySelector('.sheet-scrim');
    const navClosers = document.querySelectorAll('[data-nav-close]');
    let lastFocused = null;

    const focusableIn = (container) =>
        Array.from(
            container.querySelectorAll(
                'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
            )
        ).filter((el) => el.offsetWidth > 0 || el.offsetHeight > 0);

    const openNav = () => {
        if (!navSheet || !navToggle) return;
        const active = document.activeElement;
        lastFocused = active && active !== document.body ? active : navToggle;
        if (navScrim) navScrim.hidden = false;
        window.requestAnimationFrame(() => {
            if (navScrim && navSheet.classList.contains('is-open')) navScrim.classList.add('is-visible');
        });
        navSheet.classList.add('is-open');
        navSheet.setAttribute('aria-hidden', 'false');
        navToggle.setAttribute('aria-expanded', 'true');
        document.body.classList.add('nav-locked');
        const first = focusableIn(navSheet)[0];
        if (first) window.setTimeout(() => first.focus(), 60);
    };

    const closeNav = (restoreFocus = true) => {
        if (!navSheet || !navToggle) return;
        navSheet.classList.remove('is-open');
        navSheet.setAttribute('aria-hidden', 'true');
        navToggle.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('nav-locked');
        if (navScrim) {
            navScrim.classList.remove('is-visible');
            window.setTimeout(() => {
                if (!navSheet.classList.contains('is-open')) navScrim.hidden = true;
            }, 500);
        }
        if (restoreFocus) {
            const target = lastFocused && document.contains(lastFocused) ? lastFocused : navToggle;
            target.focus();
        }
    };

    if (navToggle && navSheet) {
        navToggle.addEventListener('click', () => {
            if (navSheet.classList.contains('is-open')) closeNav();
            else openNav();
        });

        navClosers.forEach((el) => el.addEventListener('click', () => closeNav()));

        navSheet.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => closeNav(false));
        });

        document.addEventListener('keydown', (event) => {
            if (!navSheet.classList.contains('is-open')) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                closeNav();
                return;
            }
            if (event.key === 'Tab') {
                const items = focusableIn(navSheet);
                if (!items.length) return;
                const first = items[0];
                const last = items[items.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
        });

        window.addEventListener('resize', () => {
            if (window.innerWidth > 980 && navSheet.classList.contains('is-open')) {
                closeNav(false);
            }
        });
    }

    /* ---- Pricing billing toggle ----------------------------------------- */
    const billingButtons = Array.from(document.querySelectorAll('[data-billing]'));
    const priceNodes = Array.from(document.querySelectorAll('[data-monthly]'));
    if (billingButtons.length) {
        const setBilling = (mode) => {
            billingButtons.forEach((btn) => {
                const active = btn.getAttribute('data-billing') === mode;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', String(active));
            });
            priceNodes.forEach((node) => {
                const value = node.getAttribute('data-' + mode);
                if (value) node.textContent = value;
            });
        };
        billingButtons.forEach((btn) => {
            btn.addEventListener('click', () => setBilling(btn.getAttribute('data-billing')));
        });
        setBilling('monthly');
    }

    /* ---- Cart demo (visual only) ---------------------------------------- */
    const addButtons = Array.from(document.querySelectorAll('.add-item'));
    const countNode = document.querySelector('.cart-count');
    const totalNode = document.querySelector('.cart-total');
    if (addButtons.length && countNode && totalNode) {
        let count = 0;
        let total = 0;
        const fa = new Intl.NumberFormat('fa-IR');
        addButtons.forEach((button) => {
            button.addEventListener('click', () => {
                const price = Number(button.getAttribute('data-price') || 0);
                count += 1;
                total += price;
                countNode.textContent = fa.format(count);
                totalNode.textContent = fa.format(total) + ' تومان';
                button.textContent = '✓';
                window.setTimeout(() => {
                    button.textContent = '+';
                }, 700);
            });
        });
    }

    /* ---- Reveal elements as they enter the viewport ---------------------- */
    const revealNodes = Array.from(document.querySelectorAll('[data-reveal]'));
    if (revealNodes.length) {
        if (reduceMotion || !('IntersectionObserver' in window)) {
            revealNodes.forEach((node) => node.classList.add('is-in'));
        } else {
            // Stagger siblings a little so groups cascade instead of popping in together.
            const seen = new Map();
            revealNodes.forEach((node) => {
                const parent = node.parentElement;
                const index = seen.get(parent) || 0;
                seen.set(parent, index + 1);
                if (index > 0) {
                    node.style.setProperty('--reveal-delay', Math.min(index, 5) * 55 + 'ms');
                }
            });

            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (!entry.isIntersecting) return;
                    entry.target.classList.add('is-in');
                    observer.unobserve(entry.target);
                });
            }, { rootMargin: '0px 0px -8% 0px', threshold: 0.12 });

            revealNodes.forEach((node) => observer.observe(node));
        }
    }

    /* ---- Smooth FAQ accordions ------------------------------------------ */
    document.querySelectorAll('.faq-list').forEach((list) => {
        const items = Array.from(list.querySelectorAll('details.faq-item'));
        if (!items.length) return;

        // Reduced motion keeps the native, instant toggle.
        if (reduceMotion) {
            items.forEach((item) => {
                item.addEventListener('toggle', () => {
                    if (!item.open) return;
                    items.forEach((other) => {
                        if (other !== item && other.open) other.open = false;
                    });
                });
            });
            return;
        }

        const openItem = (c) => {
            if (c.state === 'opening') return;
            if (c.timer) { clearTimeout(c.timer); c.timer = null; }
            c.state = 'opening';
            c.item.open = true;
            c.item.classList.remove('is-closing');
            c.body.style.height = '0px';
            c.body.style.opacity = '0';
            void c.body.offsetHeight;
            c.body.style.height = c.inner.offsetHeight + 'px';
            c.body.style.opacity = '1';
            c.timer = setTimeout(() => finishOpen(c), 400);
        };

        const closeItem = (c) => {
            if (c.state === 'closing') return;
            if (c.timer) { clearTimeout(c.timer); c.timer = null; }
            c.state = 'closing';
            c.item.classList.add('is-closing');
            c.body.style.height = c.body.getBoundingClientRect().height + 'px';
            c.body.style.opacity = '1';
            void c.body.offsetHeight;
            c.body.style.height = '0px';
            c.body.style.opacity = '0';
            c.timer = setTimeout(() => finishClose(c), 400);
        };

        const finishOpen = (c) => {
            if (c.state !== 'opening') return;
            if (c.timer) { clearTimeout(c.timer); c.timer = null; }
            c.state = null;
            c.body.style.height = 'auto';
        };

        const finishClose = (c) => {
            if (c.state !== 'closing') return;
            if (c.timer) { clearTimeout(c.timer); c.timer = null; }
            c.state = null;
            c.item.open = false;
            c.item.classList.remove('is-closing');
            c.body.style.height = '0px';
            c.body.style.opacity = '0';
        };

        // Closing immediately (used when a sibling is opened mid-animation).
        const snapClosed = (c) => {
            if (c.timer) { clearTimeout(c.timer); c.timer = null; }
            c.state = null;
            c.item.open = false;
            c.item.classList.remove('is-closing');
            c.body.style.height = '0px';
            c.body.style.opacity = '0';
        };

        const controllers = items.map((item) => {
            const summary = item.querySelector('summary');
            const body = item.querySelector('.faq-item__body');
            if (!summary || !body) return null;

            // Wrap the content so the outer element can collapse to a true zero
            // height without leaving the body's bottom padding behind.
            let inner = body.firstElementChild;
            if (!inner || !inner.classList.contains('faq-item__body-inner')) {
                inner = document.createElement('div');
                inner.className = 'faq-item__body-inner';
                while (body.firstChild) inner.appendChild(body.firstChild);
                body.appendChild(inner);
            }

            const c = { item, body, inner, state: null, timer: null };
            const startOpen = item.open;
            body.style.height = startOpen ? 'auto' : '0px';
            body.style.opacity = startOpen ? '1' : '0';

            body.addEventListener('transitionend', (event) => {
                if (event.target !== body || event.propertyName !== 'height') return;
                if (c.state === 'opening') finishOpen(c);
                else if (c.state === 'closing') finishClose(c);
            });

            summary.addEventListener('click', (event) => {
                if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
                event.preventDefault();

                controllers.forEach((other) => {
                    if (!other || other === c || !other.item.open) return;
                    if (other.state === 'closing') return;
                    if (other.state === 'opening') {
                        snapClosed(other);
                    } else {
                        closeItem(other);
                    }
                });

                if (c.state === 'closing') {
                    openItem(c);
                } else if (item.open) {
                    closeItem(c);
                } else {
                    openItem(c);
                }
            });

            return c;
        });

        list.classList.add('faq-list--animated');
    });

    /* ---- Back to top ----------------------------------------------------- */
    const toTop = document.querySelector('[data-to-top]');
    if (toTop) {
        const footer = document.querySelector('.site-footer');
        const toggleToTop = () => {
            // Hide at the top of the page and once the footer is in view, so the
            // button never sits on top of footer text.
            const footerVisible = footer
                ? footer.getBoundingClientRect().top < window.innerHeight - 80
                : false;
            toTop.hidden = window.scrollY < 640 || footerVisible;
        };
        toggleToTop();
        window.addEventListener('scroll', toggleToTop, { passive: true });
        window.addEventListener('resize', toggleToTop, { passive: true });
        toTop.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' });
        });
    }
})();
