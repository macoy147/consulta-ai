<section id="ocr-import-preview" class="app-card mt-4" hidden aria-labelledby="ocr-import-heading">
    <div class="section-title"><h2 id="ocr-import-heading">Teaching assignment matches</h2><span id="ocr-import-state" class="status-badge"></span></div>
    <div id="ocr-import-issues" class="alert alert-warning" role="status" hidden></div>
    <div class="table-responsive"><table class="table app-table"><thead><tr><th>EDP / source rows</th><th>Current instructor</th><th>Class meetings</th><th>Change</th><th>Review</th></tr></thead><tbody id="ocr-import-rows"></tbody></table></div>
    <p id="ocr-import-preserved" class="small" hidden></p>
    <form id="ocr-import-form" hidden>
        <div class="mb-3"><label for="ocr-import-source" class="form-label">Institutional source / reference</label><input id="ocr-import-source" class="form-control" maxlength="255" required autocomplete="off"></div>
        <div class="form-check my-3"><input id="ocr-import-verified" type="checkbox" class="form-check-input" required><label for="ocr-import-verified" class="form-check-label">I verified this Faculty account, every class meeting, the printed units and class types against the independently supplied institutional source.</label></div>
        <p id="ocr-import-expiry" class="small"></p>
        <button id="ocr-import-commit" class="btn btn-charcoal" type="submit">Save verified assignments</button>
    </form>
    <button id="ocr-import-cancel" class="btn btn-outline-charcoal mt-2" type="button">Cancel review</button>
</section>
