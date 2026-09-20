(() => {
    'use strict';
    const section = document.getElementById('office-records');
    if (!section) return;

    section.querySelectorAll('[data-office-record-fields]').forEach(fields => {
        const outcome = fields.querySelector('[data-office-outcome]');
        const followUp = fields.querySelector('[data-office-follow-up]');
        const date = followUp?.querySelector('input');
        if (!outcome || !followUp || !date) return;

        const refresh = () => {
            const planned = outcome.value === 'follow_up_planned';
            followUp.hidden = !planned;
            date.disabled = !planned;
            date.required = planned;
        };
        outcome.addEventListener('change', refresh);
        refresh();
    });

    section.querySelectorAll('form[data-office-confirm]').forEach(form => {
        form.addEventListener('submit', event => {
            if (!window.confirm(form.dataset.officeConfirm)) event.preventDefault();
        });
    });
})();
