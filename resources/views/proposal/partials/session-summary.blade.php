@php($summaryAvailable = app(\App\Services\SessionSummaryReader::class)->available())
<div id="session-summary" class="form-section mt-3" data-url="{{ route('workflow.cases.summary.preview', $case) }}">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <strong>Organize notes</strong>
        <div class="d-flex gap-2">
            <button type="button" id="summary-generate" class="btn btn-outline-charcoal btn-sm" @disabled(!$summaryAvailable)>Prepare organized draft</button>
            <button type="button" id="summary-cancel" class="btn btn-outline-charcoal btn-sm" hidden>Cancel</button>
        </div>
    </div>
    <div id="summary-status" class="small text-muted mt-2" role="status" aria-live="polite">{{ $summaryAvailable ? '' : 'Note organization is unavailable.' }}</div>
    <div id="summary-preview" class="mt-3" hidden>
        <span class="status-badge">Review required</span>
        <div id="summary-sections" class="mt-3"></div>
        <div class="form-check mt-3">
            <input type="checkbox" id="summary-reviewed" class="form-check-input">
            <label for="summary-reviewed" class="form-check-label">I compared this draft with the original notes.</label>
        </div>
        <button type="button" id="summary-use" class="btn btn-outline-charcoal btn-sm mt-2" disabled>Use in documentation</button>
    </div>
    <button type="button" id="summary-undo" class="btn btn-outline-charcoal btn-sm mt-2" hidden>Restore original notes</button>
</div>
