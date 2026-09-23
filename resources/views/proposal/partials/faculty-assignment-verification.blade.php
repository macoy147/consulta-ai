@if($assignment->verified_at && $assignment->source_reference && $assignment->verified_schedule_revision)
<dl class="small mb-0 mt-2" data-teaching-verification="{{ $assignment->id }}">
    <dt>{{ $assignment->is_active && (int)$assignment->verified_schedule_revision === (int)$editing->schedule_revision ? 'Verified teaching source' : 'Previous teaching verification' }}</dt>
    <dd>{{ $assignment->source_reference }}</dd>
    <dt>Verified by</dt><dd>{{ $assignment->verifier?->name ?? 'Unavailable account' }}</dd>
    <dt>Verified on</dt><dd>{{ \App\Support\SchoolTime::local($assignment->verified_at)->format('M j, Y g:i A') }}</dd>
</dl>
@endif
