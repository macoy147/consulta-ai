(() => {
    const STORAGE_COLLAPSE = 'consulta_sidebar_collapsed';
    const STORAGE_GROUPS = 'consulta_nav_groups';

    const body = document.body;
    const sidebar = document.getElementById('app-sidebar');
    if (!sidebar) return;

    /* ------------------------------------------------------------------
       1. Sidebar Collapse Toggle (MongoDB Atlas-style icon rail)
       ------------------------------------------------------------------ */
    const collapseBtn = sidebar.querySelector('[data-sidebar-collapse]');
    const iconClose = collapseBtn ? collapseBtn.querySelector('[data-collapse-icon-close]') : null;
    const iconOpen = collapseBtn ? collapseBtn.querySelector('[data-collapse-icon-open]') : null;

    function syncCollapseUi() {
        const collapsed = body.classList.contains('sidebar-collapsed') && window.innerWidth > 980;
        if (collapseBtn) {
            collapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            collapseBtn.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
            collapseBtn.setAttribute('title', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
        }
        if (iconClose && iconOpen) {
            iconClose.hidden = collapsed;
            iconOpen.hidden = !collapsed;
        }
        document.querySelectorAll('[data-sidebar-pref-toggle]').forEach((btn) => {
            btn.textContent = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
        });
    }

    function setSidebarCollapsed(nextCollapsed, persist = true) {
        if (window.innerWidth <= 980) {
            body.classList.remove('sidebar-collapsed');
            syncCollapseUi();
            return;
        }
        body.classList.toggle('sidebar-collapsed', nextCollapsed);
        if (persist) {
            try {
                localStorage.setItem(STORAGE_COLLAPSE, nextCollapsed ? '1' : '0');
            } catch (e) {}
        }
        syncCollapseUi();
    }

    if (collapseBtn) {
        collapseBtn.addEventListener('click', () => {
            setSidebarCollapsed(!body.classList.contains('sidebar-collapsed'));
        });
    }
    document.querySelectorAll('[data-sidebar-pref-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            setSidebarCollapsed(!body.classList.contains('sidebar-collapsed'));
        });
    });
    window.addEventListener('resize', syncCollapseUi);
    syncCollapseUi();

    /* ------------------------------------------------------------------
       2. Collapsible Category Hierarchy (MongoDB Atlas-style groups)
       ------------------------------------------------------------------ */
    function readGroupState() {
        try {
            const raw = localStorage.getItem(STORAGE_GROUPS);
            return raw ? JSON.parse(raw) : {};
        } catch (e) {
            return {};
        }
    }

    function writeGroupState(state) {
        try {
            localStorage.setItem(STORAGE_GROUPS, JSON.stringify(state));
        } catch (e) {}
    }

    const groupState = readGroupState();
    const groups = Array.from(sidebar.querySelectorAll('[data-nav-group]'));

    function setGroupExpanded(groupEl, expanded, persist = false) {
        const key = groupEl.getAttribute('data-nav-group');
        const toggle = groupEl.querySelector('[data-nav-group-toggle]');
        const items = groupEl.querySelector('.nav-group-items');
        if (!toggle || !items) return;
        groupEl.classList.toggle('is-collapsed', !expanded);
        toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        items.hidden = !expanded;
        if (persist && key) {
            groupState[key] = expanded ? 1 : 0;
            writeGroupState(groupState);
        }
    }

    groups.forEach((groupEl) => {
        const key = groupEl.getAttribute('data-nav-group');
        const hasActive = groupEl.getAttribute('data-has-active') === 'true';
        const toggle = groupEl.querySelector('[data-nav-group-toggle]');
        const initiallyExpanded = hasActive || groupState[key] !== 0;
        setGroupExpanded(groupEl, initiallyExpanded, false);

        if (toggle) {
            toggle.addEventListener('click', () => {
                const isOpen = toggle.getAttribute('aria-expanded') === 'true';
                setGroupExpanded(groupEl, !isOpen, true);
            });
        }
    });

    /* ------------------------------------------------------------------
       3. Settings Page Tabs + Password Visibility Toggles
       ------------------------------------------------------------------ */
    const tabList = document.querySelector('[data-settings-tabs]');
    if (tabList) {
        const tabButtons = Array.from(tabList.querySelectorAll('[data-settings-tab]'));
        const activateTab = (tabName, pushUrl = true) => {
            tabButtons.forEach((btn) => {
                const active = btn.getAttribute('data-settings-tab') === tabName;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
                const panel = document.getElementById('settings-panel-' + btn.getAttribute('data-settings-tab'));
                if (panel) panel.hidden = !active;
            });
            if (pushUrl && window.history && window.history.replaceState) {
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tabName);
                window.history.replaceState({}, '', url.toString());
            }
        };
        tabButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
                activateTab(btn.getAttribute('data-settings-tab'), true);
            });
        });
    }

    document.querySelectorAll('[data-password-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.getAttribute('data-password-toggle'));
            if (!input) return;
            const reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            btn.setAttribute('aria-pressed', reveal ? 'true' : 'false');
            btn.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
            const showIcon = btn.querySelector('[data-icon-show]');
            const hideIcon = btn.querySelector('[data-icon-hide]');
            if (showIcon && hideIcon) {
                showIcon.hidden = reveal;
                hideIcon.hidden = !reveal;
            }
        });
    });

    /* ------------------------------------------------------------------
       4. Interactive Workspace Guide (Coach-Mark Spotlight Overlay)
       ------------------------------------------------------------------ */
    const overlay = document.getElementById('workspace-guide-overlay');
    const spotlight = document.getElementById('workspace-guide-spotlight');
    const popover = document.getElementById('workspace-guide-popover');
    const counterEl = document.getElementById('guide-step-counter');
    const titleEl = document.getElementById('guide-step-title');
    const bodyEl = document.getElementById('guide-step-body');
    const linkRow = document.getElementById('guide-link-row');
    const linkEl = document.getElementById('guide-step-link');
    const linkLabelEl = document.getElementById('guide-step-link-label');
    const dotsEl = document.getElementById('guide-step-dots');
    const prevBtn = overlay ? overlay.querySelector('[data-guide-prev]') : null;
    const nextBtn = overlay ? overlay.querySelector('[data-guide-next]') : null;
    const closeBtn = overlay ? overlay.querySelector('[data-guide-close]') : null;

    let steps = [];
    try {
        steps = JSON.parse(sidebar.getAttribute('data-guide-steps') || '[]');
    } catch (e) {
        steps = [];
    }

    let activeStep = 0;
    let isOpen = false;
    let returnFocusTo = null;
    let wasCollapsedBeforeGuide = false;
    let currentTargetEl = null;

    function clearHighlight() {
        if (currentTargetEl) {
            currentTargetEl.classList.remove('guide-target-active');
            currentTargetEl = null;
        }
    }

    function positionCoachMark(targetEl) {
        if (!spotlight || !popover) return;
        const vw = window.innerWidth;
        const vh = window.innerHeight;
        const pad = 6;

        if (!targetEl) {
            spotlight.style.opacity = '0';
            popover.style.top = Math.max(20, Math.round((vh - popover.offsetHeight) / 2)) + 'px';
            popover.style.left = Math.max(16, Math.round((vw - popover.offsetWidth) / 2)) + 'px';
            return;
        }

        const rect = targetEl.getBoundingClientRect();
        spotlight.style.opacity = '1';
        spotlight.style.top = Math.max(4, rect.top - pad) + 'px';
        spotlight.style.left = Math.max(4, rect.left - pad) + 'px';
        spotlight.style.width = (rect.width + pad * 2) + 'px';
        spotlight.style.height = (rect.height + pad * 2) + 'px';

        const popW = popover.offsetWidth || 340;
        const popH = popover.offsetHeight || 220;

        if (vw <= 720) {
            popover.style.left = Math.max(14, Math.round((vw - popW) / 2)) + 'px';
            popover.style.top = Math.max(16, vh - popH - 18) + 'px';
            return;
        }

        const inSidebar = Boolean(targetEl.closest('#app-sidebar'));
        const inTopbar = Boolean(targetEl.closest('.topbar'));
        let left;
        let top;

        if (inTopbar) {
            left = Math.min(vw - popW - 16, Math.max(16, rect.right - popW));
            top = Math.min(vh - popH - 16, rect.bottom + 14);
        } else {
            const sidebarRight = inSidebar ? sidebar.getBoundingClientRect().right : rect.right;
            left = Math.max(rect.right, sidebarRight) + 18;
            if (left + popW > vw - 16) {
                left = Math.max(16, rect.left - popW - 18);
            }
            top = rect.top - 14;
            if (top + popH > vh - 16) {
                top = Math.max(16, vh - popH - 16);
            }
            if (top < 16) top = 16;
        }

        popover.style.left = Math.round(left) + 'px';
        popover.style.top = Math.round(top) + 'px';
    }

    function renderStep(index) {
        if (!steps.length || !overlay) return;
        activeStep = Math.max(0, Math.min(steps.length - 1, index));
        const step = steps[activeStep];

        clearHighlight();

        const targetEl = step.target ? document.querySelector('[data-guide-target="' + step.target + '"]') : null;
        const inSidebar = Boolean(targetEl && targetEl.closest('#app-sidebar'));

        if (inSidebar) {
            if (window.innerWidth <= 980) {
                body.classList.add('sidebar-open');
            } else if (body.classList.contains('sidebar-collapsed')) {
                setSidebarCollapsed(false, false);
            }
        } else if (window.innerWidth <= 980) {
            body.classList.remove('sidebar-open');
        }

        if (targetEl) {
            const parentGroup = targetEl.closest('[data-nav-group]');
            if (parentGroup) setGroupExpanded(parentGroup, true, false);
            targetEl.scrollIntoView({ block: 'nearest', behavior: 'instant' });
            targetEl.classList.add('guide-target-active');
            currentTargetEl = targetEl;
        }

        if (counterEl) counterEl.textContent = 'STEP ' + (activeStep + 1) + ' OF ' + steps.length;
        if (titleEl) titleEl.textContent = step.title || '';
        if (bodyEl) bodyEl.textContent = step.body || '';

        if (linkRow && linkEl && linkLabelEl) {
            const samePage = step.url && (new URL(step.url, window.location.origin).pathname === window.location.pathname);
            if (step.url && !samePage) {
                linkEl.href = step.url;
                linkLabelEl.textContent = step.action || 'Open page';
                linkRow.hidden = false;
            } else {
                linkRow.hidden = true;
            }
        }

        if (dotsEl) {
            dotsEl.innerHTML = '';
            steps.forEach((_, idx) => {
                const dot = document.createElement('span');
                dot.className = 'guide-dot' + (idx === activeStep ? ' is-active' : '');
                dotsEl.appendChild(dot);
            });
        }

        if (prevBtn) prevBtn.disabled = activeStep === 0;
        if (nextBtn) nextBtn.textContent = activeStep === steps.length - 1 ? 'Done' : 'Next';

        requestAnimationFrame(() => positionCoachMark(targetEl));
    }

    function openGuide(triggerEl) {
        if (!overlay || !steps.length) return;
        returnFocusTo = triggerEl || document.activeElement;
        wasCollapsedBeforeGuide = body.classList.contains('sidebar-collapsed');
        isOpen = true;
        overlay.hidden = false;
        body.classList.add('guide-active');
        renderStep(0);
        if (popover) popover.focus();
    }

    function closeGuide() {
        if (!overlay || !isOpen) return;
        isOpen = false;
        overlay.hidden = true;
        body.classList.remove('guide-active');
        clearHighlight();
        if (wasCollapsedBeforeGuide && window.innerWidth > 980) {
            setSidebarCollapsed(true, false);
        }
        if (window.innerWidth <= 980) {
            body.classList.remove('sidebar-open');
        }
        if (returnFocusTo && typeof returnFocusTo.focus === 'function') {
            returnFocusTo.focus();
        }
    }

    document.querySelectorAll('[data-guide-trigger]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            openGuide(btn);
        });
    });

    if (prevBtn) prevBtn.addEventListener('click', () => renderStep(activeStep - 1));
    if (nextBtn) {
        nextBtn.addEventListener('click', () => {
            if (activeStep >= steps.length - 1) closeGuide();
            else renderStep(activeStep + 1);
        });
    }
    if (closeBtn) closeBtn.addEventListener('click', closeGuide);

    if (overlay) {
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay || e.target === spotlight) closeGuide();
        });
    }

    document.addEventListener('keydown', (e) => {
        if (!isOpen) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            closeGuide();
        } else if (e.key === 'ArrowRight') {
            e.preventDefault();
            if (activeStep < steps.length - 1) renderStep(activeStep + 1);
        } else if (e.key === 'ArrowLeft') {
            e.preventDefault();
            if (activeStep > 0) renderStep(activeStep - 1);
        }
    });

    window.addEventListener('resize', () => {
        if (isOpen) positionCoachMark(currentTargetEl);
    });
    const sidebarNavEl = document.getElementById('sidebar-nav');
    if (sidebarNavEl) {
        sidebarNavEl.addEventListener('scroll', () => {
            if (isOpen) positionCoachMark(currentTargetEl);
        }, { passive: true });
    }

    /* ------------------------------------------------------------------
       5. Top-Right Notification Bell Dropdown & Live Summary Polling
       ------------------------------------------------------------------ */
    const notifWidget = document.querySelector('[data-notif-widget]');
    if (notifWidget) {
        const toggleBtn = notifWidget.querySelector('[data-notif-toggle]');
        const notifPopover = document.getElementById('topbar-notif-popover');
        const badgeEl = notifWidget.querySelector('[data-notif-badge]');
        const pillEl = notifWidget.querySelector('[data-notif-pill]');
        const readAllForm = notifWidget.querySelector('[data-notif-read-all]');
        const listEl = notifWidget.querySelector('[data-notif-list]');
        const summaryUrl = notifWidget.getAttribute('data-summary-url');
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        let notifOpen = false;
        let inFlight = false;

        function setNotifOpen(next) {
            if (!toggleBtn || !notifPopover) return;
            notifOpen = next;
            notifPopover.hidden = !next;
            toggleBtn.setAttribute('aria-expanded', next ? 'true' : 'false');
            if (next) refreshSummary();
        }

        function renderSummary(data) {
            const count = Number(data.unread_count || 0);
            if (badgeEl) {
                badgeEl.hidden = count <= 0;
                badgeEl.textContent = count > 99 ? '99+' : String(count);
            }
            if (toggleBtn) {
                toggleBtn.setAttribute('aria-label', count > 0 ? 'Notifications (' + count + ' unread)' : 'Notifications');
            }
            if (pillEl) {
                pillEl.hidden = count <= 0;
                pillEl.textContent = count + ' unread';
            }
            if (readAllForm) {
                readAllForm.hidden = count <= 0;
            }
            if (!listEl || !Array.isArray(data.items)) return;

            listEl.innerHTML = '';
            if (data.items.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'topbar-notif-empty';
                const strong = document.createElement('strong');
                strong.textContent = 'All caught up';
                const span = document.createElement('span');
                span.textContent = 'New consultation, referral, and account alerts will appear here.';
                empty.appendChild(strong);
                empty.appendChild(span);
                listEl.appendChild(empty);
                return;
            }

            data.items.forEach((item) => {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = item.read_url;
                form.className = 'topbar-notif-form';

                const tokenInput = document.createElement('input');
                tokenInput.type = 'hidden';
                tokenInput.name = '_token';
                tokenInput.value = csrfToken;
                form.appendChild(tokenInput);

                const btn = document.createElement('button');
                btn.type = 'submit';
                btn.className = 'topbar-notif-item' + (item.is_read ? '' : ' is-unread');

                const dot = document.createElement('span');
                dot.className = 'topbar-notif-dot';
                dot.setAttribute('aria-hidden', 'true');

                const copy = document.createElement('span');
                copy.className = 'topbar-notif-copy';

                const title = document.createElement('span');
                title.className = 'topbar-notif-item-title';
                title.textContent = item.title || '';

                const msg = document.createElement('span');
                msg.className = 'topbar-notif-item-msg';
                msg.textContent = item.message || '';

                copy.appendChild(title);
                copy.appendChild(msg);

                if (item.delivered_display) {
                    const time = document.createElement('span');
                    time.className = 'topbar-notif-item-time';
                    time.textContent = item.delivered_display + ' PHT';
                    copy.appendChild(time);
                }

                btn.appendChild(dot);
                btn.appendChild(copy);
                form.appendChild(btn);
                listEl.appendChild(form);
            });
        }

        function refreshSummary() {
            if (!summaryUrl || inFlight || document.visibilityState === 'hidden') return;
            inFlight = true;
            fetch(summaryUrl, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            })
                .then((res) => (res.ok ? res.json() : null))
                .then((data) => {
                    if (data && typeof data.unread_count === 'number') renderSummary(data);
                })
                .catch(() => {})
                .finally(() => {
                    inFlight = false;
                });
        }

        if (toggleBtn) {
            toggleBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                setNotifOpen(!notifOpen);
            });
        }

        document.addEventListener('click', (e) => {
            if (notifOpen && !notifWidget.contains(e.target)) {
                setNotifOpen(false);
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && notifOpen) {
                setNotifOpen(false);
                if (toggleBtn) toggleBtn.focus();
            }
        });

        window.addEventListener('focus', refreshSummary);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') refreshSummary();
        });
        window.setInterval(refreshSummary, 25000);
    }

    /* ------------------------------------------------------------------
       6. Custom Sign-Out Confirmation Modal
       ------------------------------------------------------------------ */
    const signoutForm = document.querySelector('[data-signout-form]');
    const signoutModal = document.getElementById('signout-confirm-modal');
    if (signoutForm && signoutModal) {
        const cancelBtn = signoutModal.querySelector('[data-signout-cancel]');
        const confirmBtn = signoutModal.querySelector('[data-signout-confirm]');
        let signoutOpen = false;
        let lastSignoutFocus = null;

        function openSignoutModal() {
            lastSignoutFocus = document.activeElement;
            signoutOpen = true;
            signoutModal.hidden = false;
            if (cancelBtn) cancelBtn.focus();
        }

        function closeSignoutModal() {
            if (!signoutOpen) return;
            signoutOpen = false;
            signoutModal.hidden = true;
            if (lastSignoutFocus && typeof lastSignoutFocus.focus === 'function') {
                lastSignoutFocus.focus();
            }
        }

        signoutForm.addEventListener('submit', (e) => {
            e.preventDefault();
            openSignoutModal();
        });

        if (cancelBtn) {
            cancelBtn.addEventListener('click', closeSignoutModal);
        }

        if (confirmBtn) {
            confirmBtn.addEventListener('click', () => {
                confirmBtn.disabled = true;
                HTMLFormElement.prototype.submit.call(signoutForm);
            });
        }

        signoutModal.addEventListener('click', (e) => {
            if (e.target === signoutModal) closeSignoutModal();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && signoutOpen) {
                e.preventDefault();
                closeSignoutModal();
            }
        });
    }
})();
