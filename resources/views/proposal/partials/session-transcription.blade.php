<details id="session-transcription" class="form-section mt-3" data-url="{{ route('workflow.cases.transcription.preview', $case) }}">
    <summary class="fw-semibold">Transcribe recording</summary>
    <div class="mt-3">
        <label for="transcription-appointment" class="form-label">Completed meeting</label>
        <select id="transcription-appointment" class="form-select">
            @foreach($transcriptionAppointments as $meeting)
                <option value="{{ $meeting['id'] }}" data-revision="{{ $meeting['revision'] }}">Meeting {{ $meeting['meeting_number'] }} · {{ $meeting['scheduled_start_label'] }}</option>
            @endforeach
        </select>
        <label for="transcription-audio" class="form-label mt-3">Recording</label>
        <input id="transcription-audio" type="file" accept=".wav,audio/wav,audio/x-wav" class="form-control" aria-describedby="transcription-limits">
        <div id="transcription-limits" class="small text-muted mt-1">English · WAV, 16 kHz, 16-bit PCM · up to 8 MB and 3 minutes</div>
        <label class="form-check mt-3"><input id="transcription-permission" type="checkbox" class="form-check-input"><span class="form-check-label">I have permission from everyone recorded to transcribe this recording.</span></label>
        <div class="action-row mt-3">
            <button id="transcription-generate" type="button" class="btn btn-outline-charcoal" @disabled(!$transcriptionAvailable)>Transcribe</button>
            <button id="transcription-cancel" type="button" class="btn btn-outline-secondary" hidden>Cancel</button>
        </div>
        <div id="transcription-status" class="small mt-2" role="status" aria-live="polite">{{ $transcriptionAvailable ? '' : 'Local transcription is unavailable.' }}</div>
        <div id="transcription-preview" class="mt-3" hidden>
            <div class="d-flex justify-content-between align-items-center mb-2"><label for="transcription-text" class="form-label mb-0">Transcript preview</label><span class="status-badge status-pending">Review required</span></div>
            <textarea id="transcription-text" class="form-control" rows="6" maxlength="5000" aria-describedby="transcription-review-status"></textarea>
            <div id="transcription-review-status" class="small text-muted mt-1">Check names, numbers and meaning against the recording. Audio is deleted after processing.</div>
            <label class="form-check mt-3"><input id="transcription-reviewed" type="checkbox" class="form-check-input"><span class="form-check-label">I reviewed and corrected this transcript.</span></label>
            <button id="transcription-use" type="button" class="btn btn-outline-charcoal mt-2" disabled>Append to documentation</button>
        </div>
        <button id="transcription-undo" type="button" class="btn btn-link mt-2" hidden>Undo appended transcript</button>
    </div>
</details>
