(() => {
    const container = document.getElementById('class-meetings');
    const template = document.getElementById('class-meeting-template');
    const add = document.getElementById('add-class-meeting');
    if (!container || !template || !add) return;
    const rows = () => [...container.querySelectorAll('[data-class-meeting]')];
    function renumber() {
        const meetings = rows();
        meetings.forEach((row, index) => {
            row.querySelector('[data-meeting-number]').textContent = index + 1;
            row.querySelectorAll('[data-meeting-field]').forEach(field => {
                const label = [...row.querySelectorAll('label')].find(item => item.htmlFor === field.id);
                field.name = `meetings[${index}][${field.dataset.meetingField}]`;
                field.id = `class-meeting-${index}-${field.dataset.meetingField}`;
                if (label) label.htmlFor = field.id;
            });
            const remove = row.querySelector('[data-remove-meeting]');
            remove.disabled = meetings.length === 1;
            remove.setAttribute('aria-label', `Remove meeting ${index + 1}`);
        });
        add.disabled = meetings.length >= 28;
    }
    add.addEventListener('click', () => {
        if (rows().length >= 28) return;
        container.append(template.content.cloneNode(true));
        renumber();
        rows().at(-1).querySelector('select').focus();
    });
    container.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-meeting]');
        if (!button || rows().length <= 1) return;
        const row = button.closest('[data-class-meeting]');
        const focusRow = row.nextElementSibling || row.previousElementSibling;
        row.remove();
        renumber();
        focusRow?.querySelector('select').focus();
    });
    renumber();
})();
