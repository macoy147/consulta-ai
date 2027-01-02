(() => {
    'use strict';

    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const root = document.documentElement;
    if (!reduceMotion) {
        root.classList.add('has-motion');
    }

    // 1. Assign smooth stagger delays inside [data-reveal-group] containers
    document.querySelectorAll('[data-reveal-group]').forEach((group) => {
        const items = group.querySelectorAll('[data-reveal]');
        items.forEach((el, index) => {
            el.style.setProperty('--reveal-delay', `${Math.min(index, 6) * 70}ms`);
        });
    });

    const revealEls = [...document.querySelectorAll('[data-reveal]')];
    const stepTracks = [...document.querySelectorAll('[data-steps-track]')];

    function showElement(el) {
        el.classList.add('is-visible');
    }

    function activateTrack(el) {
        el.classList.add('is-active');
    }

    if (reduceMotion || !('IntersectionObserver' in window)) {
        revealEls.forEach(showElement);
        stepTracks.forEach(activateTrack);
    } else {
        // Immediately show anything already in or above the viewport (e.g., deep links like #account-access)
        const viewportBottom = window.innerHeight || 900;
        const pending = [];
        revealEls.forEach((el) => {
            const rect = el.getBoundingClientRect();
            if (rect.top < viewportBottom * 0.96) {
                showElement(el);
            } else {
                pending.push(el);
            }
        });

        const revealObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    showElement(entry.target);
                    observer.unobserve(entry.target);
                }
            });
        }, {
            rootMargin: '0px 0px -8% 0px',
            threshold: 0.08,
        });

        pending.forEach((el) => revealObserver.observe(el));

        // Progress line observer for the 4-step workflow rail
        const trackObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    activateTrack(entry.target);
                    observer.unobserve(entry.target);
                }
            });
        }, {
            rootMargin: '0px 0px -12% 0px',
            threshold: 0.2,
        });

        stepTracks.forEach((track) => {
            const rect = track.getBoundingClientRect();
            if (rect.top < viewportBottom * 0.92) {
                activateTrack(track);
            } else {
                trackObserver.observe(track);
            }
        });

        // Also reveal anything skipped above the viewport during instant anchor jumps
        function revealPassedElements() {
            const limit = window.innerHeight || 900;
            revealEls.forEach((el) => {
                if (!el.classList.contains('is-visible') && el.getBoundingClientRect().top < limit) {
                    showElement(el);
                }
            });
            stepTracks.forEach((track) => {
                if (!track.classList.contains('is-active') && track.getBoundingClientRect().top < limit) {
                    activateTrack(track);
                }
            });
        }
        window.addEventListener('scroll', revealPassedElements, { passive: true });
        window.addEventListener('hashchange', () => window.setTimeout(revealPassedElements, 60));
        window.setTimeout(revealPassedElements, 1800);
    }

    // 2. Sticky Navbar Scroll-Spy
    const navLinks = [...document.querySelectorAll('.public-nav-center .public-nav-link[href^="#"]')];
    const spyTargets = navLinks
        .map((link) => {
            const id = link.getAttribute('href').slice(1);
            const target = document.getElementById(id);
            return target ? { link, target } : null;
        })
        .filter(Boolean);

    function setActiveNav(activeLink) {
        navLinks.forEach((link) => {
            const isCurrent = link === activeLink;
            link.classList.toggle('is-active', isCurrent);
            if (isCurrent) {
                link.setAttribute('aria-current', 'true');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    }

    if (spyTargets.length) {
        const updateSpy = () => {
            const probeY = (window.scrollY || 0) + Math.min(200, window.innerHeight * 0.28);
            let current = null;
            for (const item of spyTargets) {
                const top = item.target.getBoundingClientRect().top + (window.scrollY || 0);
                if (top <= probeY) {
                    current = item.link;
                }
            }
            if ((window.scrollY || 0) + window.innerHeight >= document.documentElement.scrollHeight - 24) {
                current = spyTargets[spyTargets.length - 1].link;
            }
            setActiveNav(current);
        };
        window.addEventListener('scroll', updateSpy, { passive: true });
        window.addEventListener('resize', updateSpy, { passive: true });
        updateSpy();
    }

    // 3. Smooth anchor scrolling honoring sticky header offset
    document.querySelectorAll('a[href^="#"]').forEach((anchor) => {
        const href = anchor.getAttribute('href');
        if (!href || href === '#') return;
        const target = document.getElementById(href.slice(1));
        if (!target) return;

        anchor.addEventListener('click', (event) => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (href === '#top') {
                window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' });
                if (window.location.hash) {
                    history.pushState(null, '', window.location.pathname + window.location.search);
                }
                return;
            }
            if (target.tagName === 'DETAILS') {
                target.open = true;
            }
            target.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
            history.pushState(null, '', href);
            // Reveal target and its descendants promptly on anchor jump
            if (target.hasAttribute('data-reveal')) showElement(target);
            target.querySelectorAll('[data-reveal]').forEach(showElement);
            target.querySelectorAll('[data-steps-track]').forEach(activateTrack);
        });
    });

    // If loaded directly on a hash (e.g. /#account-access), ensure the FAQ item is open and visible
    if (window.location.hash) {
        const hashTarget = document.getElementById(window.location.hash.slice(1));
        if (hashTarget) {
            if (hashTarget.tagName === 'DETAILS') {
                hashTarget.open = true;
            }
            showElement(hashTarget);
            const parentReveal = hashTarget.closest('[data-reveal]');
            if (parentReveal) showElement(parentReveal);
        }
    }

    // 4. Smooth FAQ <details> height transitions
    if (!reduceMotion) {
        document.querySelectorAll('.landing-faq-list details').forEach((details) => {
            const summary = details.querySelector('summary');
            const answer = details.querySelector('.faq-answer');
            if (!summary || !answer) return;

            let isAnimating = false;
            summary.addEventListener('click', (event) => {
                event.preventDefault();
                if (isAnimating) return;
                isAnimating = true;

                if (details.open) {
                    const startHeight = answer.offsetHeight;
                    answer.style.height = `${startHeight}px`;
                    answer.style.overflow = 'hidden';
                    answer.style.transition = 'height 240ms cubic-bezier(0.22, 1, 0.36, 1), opacity 180ms ease';
                    requestAnimationFrame(() => {
                        answer.style.height = '0px';
                        answer.style.opacity = '0';
                    });
                    window.setTimeout(() => {
                        details.open = false;
                        answer.style.height = '';
                        answer.style.overflow = '';
                        answer.style.opacity = '';
                        answer.style.transition = '';
                        isAnimating = false;
                    }, 250);
                } else {
                    details.open = true;
                    const endHeight = answer.scrollHeight;
                    answer.style.height = '0px';
                    answer.style.overflow = 'hidden';
                    answer.style.opacity = '0';
                    answer.style.transition = 'height 260ms cubic-bezier(0.22, 1, 0.36, 1), opacity 220ms ease';
                    requestAnimationFrame(() => {
                        answer.style.height = `${endHeight}px`;
                        answer.style.opacity = '1';
                    });
                    window.setTimeout(() => {
                        answer.style.height = '';
                        answer.style.overflow = '';
                        answer.style.opacity = '';
                        answer.style.transition = '';
                        isAnimating = false;
                    }, 270);
                }
            });
        });
    }

    // 5. Subtle desktop hero preview micro-parallax (capped at +-10px)
    const parallaxEl = document.querySelector('[data-hero-parallax]');
    if (parallaxEl && !reduceMotion) {
        let ticking = false;
        const applyParallax = () => {
            ticking = false;
            if (window.innerWidth <= 980) {
                parallaxEl.style.transform = '';
                return;
            }
            const progress = Math.min(1, Math.max(0, (window.scrollY || 0) / 680));
            const offset = -10 * progress;
            parallaxEl.style.transform = `translate3d(0, ${offset.toFixed(2)}px, 0)`;
        };
        window.addEventListener('scroll', () => {
            if (!ticking) {
                ticking = true;
                window.requestAnimationFrame(applyParallax);
            }
        }, { passive: true });
        window.addEventListener('resize', applyParallax, { passive: true });
        applyParallax();
    }
})();
