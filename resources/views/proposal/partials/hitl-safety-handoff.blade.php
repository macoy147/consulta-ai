<details class="mt-3">
    <summary>Immediate safety assistance</summary>
    <input type="hidden" name="assessment_revision" value="{{ app(\App\Services\HitlReviewService::class)->revision($case->request, $case) }}">
    <label class="d-block my-2"><input type="checkbox" name="safety_exception" value="1"> Authorize an immediate safety handoff</label>
    <label for="safety-reason" class="form-label">Safety disposition and reason</label>
    <textarea id="safety-reason" name="safety_reason" class="form-control mb-2" minlength="10" maxlength="1000"></textarea>
    <label for="safety-procedure" class="form-label">Institutional procedure reference</label>
    <input id="safety-procedure" name="safety_procedure" class="form-control" minlength="5" maxlength="255">
</details>
