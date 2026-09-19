<fieldset class="form-section mb-3" data-action-plan-input>
    <legend class="h6" data-task-number>Task {{ $taskIndex + 1 }}</legend>
    <label class="form-label" data-task-label="text" for="new-plan-task-{{ $taskIndex }}">Task</label><textarea id="new-plan-task-{{ $taskIndex }}" name="items[{{ $taskIndex }}][text]" data-task-field="text" class="form-control mb-2" rows="2" minlength="5" maxlength="2000" required>{{ $taskText }}</textarea>
    <label class="form-label" data-task-label="due_on" for="new-plan-due-{{ $taskIndex }}">Due date (PHT)</label><input id="new-plan-due-{{ $taskIndex }}" name="items[{{ $taskIndex }}][due_on]" data-task-field="due_on" type="date" min="{{ $dateToday }}" class="form-control mb-2" required value="{{ $taskDue }}">
    <button type="button" class="btn btn-sm btn-outline-danger" data-remove-plan-task>Remove task</button>
</fieldset>
