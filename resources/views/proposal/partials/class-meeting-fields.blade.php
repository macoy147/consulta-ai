<fieldset class="border rounded p-3 mb-3" data-class-meeting>
    <legend class="float-none w-auto px-1 h6">Meeting <span data-meeting-number>{{ is_numeric($index) ? $index + 1 : '' }}</span></legend>
    <div class="mb-3"><label for="class-day-{{ $index }}" class="form-label">Day</label><select id="class-day-{{ $index }}" name="meetings[{{ $index }}][day_of_week]" data-meeting-field="day_of_week" class="form-select" required><option value="">Select day</option>@foreach($days as $day)<option @selected(($meeting['day_of_week'] ?? '') === $day)>{{ $day }}</option>@endforeach</select></div>
    <div class="row g-2 mb-3">
        <div class="col-sm-6"><label for="class-start-{{ $index }}" class="form-label">Start time</label><input id="class-start-{{ $index }}" name="meetings[{{ $index }}][start_time]" data-meeting-field="start_time" type="time" step="1" class="form-control" value="{{ $meeting['start_time'] ?? '' }}" required></div>
        <div class="col-sm-6"><label for="class-end-{{ $index }}" class="form-label">End time</label><input id="class-end-{{ $index }}" name="meetings[{{ $index }}][end_time]" data-meeting-field="end_time" type="time" step="1" class="form-control" value="{{ $meeting['end_time'] ?? '' }}" required></div>
    </div>
    <div class="mb-3"><label for="class-room-{{ $index }}" class="form-label">Room or meeting link</label><input id="class-room-{{ $index }}" name="meetings[{{ $index }}][room_or_link]" data-meeting-field="room_or_link" class="form-control" maxlength="255" value="{{ $meeting['room_or_link'] ?? '' }}"></div>
    <div class="mb-3"><label for="class-mode-{{ $index }}" class="form-label">Mode</label><select id="class-mode-{{ $index }}" name="meetings[{{ $index }}][delivery_mode]" data-meeting-field="delivery_mode" class="form-select" required>@foreach(['Face-to-face', 'Online', 'Hybrid'] as $mode)<option @selected(($meeting['delivery_mode'] ?? 'Face-to-face') === $mode)>{{ $mode }}</option>@endforeach</select></div>
    <button type="button" class="btn btn-sm btn-outline-danger" data-remove-meeting>Remove meeting</button>
</fieldset>
