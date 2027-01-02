(() => {
    'use strict';
    const tour = document.querySelector('.page-tour');
    if (!tour) return;
    const groups = [...tour.querySelectorAll('[data-tour-group]')];
    const roleButtons = [...tour.querySelectorAll('[data-tour-role-button]')];
    const selection = new Map(groups.map(group => [group, 0]));
    let activeGroup = groups[0];

    function selectPage(group, index, animate = false) {
        const pages = [...group.querySelectorAll('[data-tour-page]')];
        const buttons = [...group.querySelectorAll('[data-tour-page-button]')];
        index = Math.max(0, Math.min(index, pages.length - 1));
        selection.set(group, index);
        pages.forEach((page, i) => {
            const isActive = i === index;
            page.hidden = !isActive;
            page.classList.remove('is-entering');
            if (isActive && animate) {
                void page.offsetWidth;
                page.classList.add('is-entering');
            }
        });
        buttons.forEach((button, i) => button.setAttribute('aria-pressed', String(i === index)));
        group.querySelector('[data-tour-prev]').disabled = index === 0;
        group.querySelector('[data-tour-next]').disabled = index === pages.length - 1;
        group.querySelector('.tour-live-position').textContent = `${index + 1} of ${pages.length}`;
        // Fetch only the selected preview eagerly; the remaining images stay lazy.
        pages[index].querySelector('img').loading = 'eager';
    }

    function selectRole(role, animate = false) {
        const target = groups.find(group => group.dataset.tourGroup === role);
        if (!target) return;
        activeGroup = target;
        groups.forEach(group => { group.hidden = group !== target; });
        roleButtons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.tourRoleButton === role)));
        selectPage(target, selection.get(target), animate);
    }

    tour.classList.add('tour-enhanced');
    tour.querySelector('.tour-role-picker').hidden = false;
    groups.forEach(group => {
        group.querySelector('.tour-page-picker').hidden = false;
        group.querySelector('.tour-pagination').hidden = false;
        group.querySelectorAll('[data-tour-page-button]').forEach((button, index) => {
            button.addEventListener('click', () => selectPage(group, index, true));
        });
        group.querySelector('[data-tour-prev]').addEventListener('click', () => selectPage(group, selection.get(group) - 1, true));
        group.querySelector('[data-tour-next]').addEventListener('click', () => selectPage(group, selection.get(group) + 1, true));
    });
    roleButtons.forEach(button => button.addEventListener('click', () => selectRole(button.dataset.tourRoleButton, true)));
    selectRole(activeGroup.dataset.tourGroup, false);

    document.querySelectorAll('[data-tour-shortcut]').forEach(link => {
        link.addEventListener('click', () => {
            const page = tour.querySelector(`[data-tour-page="${link.dataset.tourShortcut}"]`);
            if (!page) return;
            const group = page.closest('[data-tour-group]');
            selectRole(group.dataset.tourGroup, true);
            const index = [...group.querySelectorAll('[data-tour-page]')].indexOf(page);
            selectPage(group, index, true);
        });
    });

    document.querySelectorAll('[data-tour-role-jump]').forEach(button => {
        button.addEventListener('click', () => {
            const role = button.dataset.tourRoleJump;
            selectRole(role, true);
            const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            tour.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
        });
    });

    const dialog = document.getElementById('tour-lightbox');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    tour.querySelectorAll('[data-tour-zoom]').forEach(link => {
        link.addEventListener('click', event => {
            // Preserve the browser's open-in-new-tab controls.
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            const source = link.querySelector('img');
            const preview = dialog.querySelector('img');
            preview.src = link.href;
            preview.alt = source.alt;
            document.getElementById('tour-lightbox-title').textContent = link.closest('figure').querySelector('h4').textContent;
            dialog.showModal();
            document.body.classList.add('tour-modal-open');
            dialog.querySelector('.tour-lightbox-image').scrollLeft = 0;
        });
    });
    dialog.addEventListener('close', () => document.body.classList.remove('tour-modal-open'));
    dialog.addEventListener('click', event => {
        const rect = dialog.getBoundingClientRect();
        if (event.target === dialog && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom)) dialog.close();
    });
})();
