<section id="priority-ai-review" class="app-card"
    data-show-url="{{ route('faculty.requests.priority.show', $item) }}"
    data-analyze-url="{{ route('faculty.requests.priority.analyze', $item) }}"
    data-review-url="{{ route('faculty.requests.priority.review', $item) }}">
    <div class="section-title"><h2>Academic priority review</h2><span id="priority-ai-state" class="status-badge">Loading</span></div>
    <p class="small">Review the concern above and the original evidence below before recording a decision.</p>
    <p id="priority-ai-status" role="status" aria-live="polite" aria-atomic="true"></p>
    <p id="priority-ai-validation" class="system-note"></p>
    <div class="action-row">
        <button id="priority-ai-analyze" class="btn btn-outline-charcoal" type="button" hidden>Analyze academic priority</button>
        <button id="priority-ai-refresh" class="btn btn-outline-secondary" type="button">Reload current record</button>
    </div>
    <div id="priority-ai-result" class="mt-3" hidden>
        <div class="detail-grid">
            <div class="detail-item"><span>AI-suggested academic priority</span><strong id="priority-ai-suggestion"></strong></div>
            <div class="detail-item"><span>Possible Urgent</span><strong id="priority-ai-urgent"></strong></div>
        </div>
        <p class="small mt-2">Possible Urgent requires a separate authorized disposition. It does not approve formal Urgent priority or create a referral.</p>
        <p id="priority-ai-warnings" class="alert alert-warning" hidden></p>
        <details class="mt-3" open><summary>Original extracted evidence</summary>
            <p class="small">Excerpts are model-provided and require comparison with the concern. Raw signals and resolver flags are shown separately.</p>
            <div class="table-responsive"><table class="table"><thead><tr><th scope="col">Signal</th><th scope="col">Raw value</th><th scope="col">Original excerpt</th><th scope="col">Effective flag</th></tr></thead><tbody id="priority-ai-evidence"></tbody></table></div>
        </details>
        <details class="mt-3"><summary>Stored provenance and resolver diagnostics</summary><dl id="priority-ai-provenance" class="small"></dl><pre id="priority-ai-diagnostics" class="small text-wrap"></pre></details>
    </div>
    <div id="priority-ai-decision" class="form-section mt-3" hidden></div>
    <form id="priority-ai-form" class="form-section mt-3" hidden>
        <div class="mb-3"><label for="priority-ai-action" class="form-label">Review decision</label>
            <select id="priority-ai-action" class="form-select" required>
                <option value="">Choose a decision</option>
                <option value="accepted">Accept AI recommendation</option>
                <option value="modified">Modify recommendation</option>
                <option value="overridden">Override recommendation</option>
                <option value="manual">Manual assessment (unavailable or unsuitable AI)</option>
            </select>
        </div>
        <div class="row g-3">
            <div class="col-md-6"><label for="priority-ai-priority" class="form-label">Academic priority</label><select id="priority-ai-priority" class="form-select" required><option value="">Choose priority</option>@foreach(['Low','Moderate','High'] as $priority)<option value="{{ $priority }}">{{ $priority }}</option>@endforeach</select></div>
            <div class="col-md-6"><label for="priority-ai-possible" class="form-label">Possible Urgent</label><select id="priority-ai-possible" class="form-select" required><option value="">Choose disposition</option><option value="yes">Yes</option><option value="no">No</option></select></div>
            <div class="col-12"><label for="priority-ai-notes" class="form-label">Decision reason (required for changes or manual assessment)</label><textarea id="priority-ai-notes" class="form-control" minlength="5" maxlength="500"></textarea></div>
        </div>
        <button id="priority-ai-save" class="btn btn-charcoal mt-3">Record priority decision</button>
    </form>
    <p class="small mt-3 mb-0">Category and intake recipient require their separate review below. Recorded priority decisions cannot be amended here. Use the case's authorized safety handoff when immediate assistance is needed.</p>
    <a id="priority-ai-manual-link" href="#intake-human-review" class="small" hidden>Open manual intake review</a>
    <noscript><p class="small">JavaScript is required for Qwen analysis. The authorized intake review below remains available.</p></noscript>
</section>
