(() => {
    'use strict';
    const list = document.getElementById('action-plan-new-tasks');
    const template = document.getElementById('action-plan-task-template');
    const add = document.getElementById('action-plan-add-task');
    if (!list || !template || !add) return;
    function refresh() {
        const tasks = [...list.querySelectorAll('[data-action-plan-input]')];
        tasks.forEach((task, index) => {
            task.querySelector('[data-task-number]').textContent = `Task ${index + 1}`;
            task.querySelectorAll('[data-task-field]').forEach(input => {
                const field = input.dataset.taskField;
                input.name = `items[${index}][${field}]`;
                input.id = `new-plan-${field}-${index}`;
                task.querySelector(`[data-task-label="${field}"]`).htmlFor = input.id;
            });
            task.querySelector('[data-remove-plan-task]').disabled = tasks.length === 1;
        });
        add.disabled = tasks.length >= 10;
    }
    add.addEventListener('click', () => {
        if (list.children.length >= 10) return;
        list.append(template.content.cloneNode(true));
        refresh();
        list.lastElementChild.querySelector('textarea').focus();
    });
    list.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-plan-task]');
        if (!button || list.children.length <= 1) return;
        button.closest('[data-action-plan-input]').remove();
        refresh();
        add.focus();
    });
    refresh();
})();
