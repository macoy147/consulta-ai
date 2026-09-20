@php
    $officeRecords = $officeWork['records'] ?? [];
    $officeCreate = $officeWork['create'] ?? null;
    $officeToday = \App\Support\SchoolTime::today()->toDateString();
    $officeFormContext = is_string(old('form_context')) ? old('form_context') : '';
    $officeOldText = static function (string $field): string {
        $value = old($field);
        return is_string($value) ? $value : '';
    };
    $officeDate = static fn (string $date): string => \Carbon\CarbonImmutable::parse($date)->format('M d, Y');
    $officeTimestamp = static fn (string $date): string => \App\Support\SchoolTime::display(\Carbon\Carbon::parse($date));
@endphp
@if(count($officeRecords) > 0 || $officeCreate)
<section class="app-card office-records" id="office-records" aria-labelledby="office-records-heading">
    <div class="section-title"><h2 id="office-records-heading">Office records</h2></div>
    @foreach($officeRecords as $officeRecord)
        @php
            $officePrivate = $officeRecord['is_private'];
            $officeGuidance = $officeRecord['record_type'] === 'guidance_intervention';
            $officeTypeLabel = $officeGuidance ? 'Guidance intervention' : 'Dean decision';
            $officeStatusLabel = match ($officeRecord['status']) {
                'draft' => 'Private draft',
                'published' => 'Follow-up pending',
                'completed' => $officeRecord['follow_up_on'] ? 'Follow-up completed' : 'Recorded',
                'cancelled' => 'Cancelled',
                default => str($officeRecord['status'])->replace('_', ' ')->title(),
            };
            $officeEditOld = $officeFormContext === 'office-record-update-'.$officeRecord['id'];
            $officeCompleteOld = $officeFormContext === 'office-record-complete-'.$officeRecord['id'];
            $officeCancelOld = $officeFormContext === 'office-record-cancel-'.$officeRecord['id'];
        @endphp
        <article class="form-section office-record mb-3" data-office-record-id="{{ $officeRecord['id'] }}" aria-labelledby="office-record-heading-{{ $officeRecord['id'] }}">
            <div class="office-record-heading">
                <div>
                    @if($officePrivate)<div class="small text-muted mb-1">{{ $officeTypeLabel }}</div>@endif
                    <h3 id="office-record-heading-{{ $officeRecord['id'] }}" class="h5 mb-0">{{ $officePrivate ? $officeRecord['title'] : ($officeGuidance ? 'Guidance update' : $officeTypeLabel) }}</h3>
                </div>
                <span class="status-badge status-{{ $officeRecord['status'] }}">{{ $officeStatusLabel }}</span>
            </div>
            @if($officePrivate)
                <dl class="office-record-meta mt-3 mb-0">
                    <div><dt>{{ $officeGuidance ? 'Outcome' : 'Decision' }}</dt><dd>{{ str($officeRecord['outcome'])->replace('_', ' ')->title() }}</dd></div>
                    <div><dt>Record date</dt><dd>{{ $officeDate($officeRecord['recorded_on']) }}</dd></div>
                    @if($officeRecord['referral_number'])<div><dt>Referral</dt><dd>{{ $officeRecord['referral_number'] }}</dd></div>@endif
                </dl>
                <div class="office-record-content mt-3">
                    <h4 class="small fw-bold mb-1">{{ $officeGuidance ? 'Private intervention notes' : 'Private decision reason' }}</h4>
                    <div class="office-record-text">{{ $officeRecord['private_details'] }}</div>
                </div>
                @if($officeRecord['student_summary'])
                    <div class="office-record-message mt-3">
                        <h4 class="small fw-bold mb-1">Message to student <span class="fw-normal text-muted">· {{ $officeRecord['published_at'] ? 'Published' : 'Unpublished' }}</span></h4>
                        <div class="office-record-text">{{ $officeRecord['student_summary'] }}</div>
                    </div>
                @endif
                @if($officeRecord['staff_summary'])
                    <div class="office-record-message mt-3">
                        <h4 class="small fw-bold mb-1">Message to case staff <span class="fw-normal text-muted">· {{ $officeRecord['published_at'] ? 'Published' : 'Unpublished' }}</span></h4>
                        <div class="office-record-text">{{ $officeRecord['staff_summary'] }}</div>
                    </div>
                @endif
                @if($officeRecord['private_result'])
                    <div class="office-record-content mt-3">
                        <h4 class="small fw-bold mb-1">Private follow-up result</h4>
                        <div class="office-record-text">{{ $officeRecord['private_result'] }}</div>
                    </div>
                @endif
                @if(!empty($officeRecord['private_reason']))
                    <div class="office-record-content mt-3">
                        <h4 class="small fw-bold mb-1">Private cancellation reason</h4>
                        <div class="office-record-text">{{ $officeRecord['private_reason'] }}</div>
                    </div>
                @endif
            @else
                <div class="office-record-text mt-3">{{ $officeRecord['summary'] }}</div>
            @endif
            @if($officeRecord['follow_up_on'])
                <div class="small mt-3"><strong>Follow-up: {{ $officeDate($officeRecord['follow_up_on']) }}</strong>
                    @if($officeRecord['is_overdue'])<span class="text-danger"> · Overdue</span>@elseif($officeRecord['is_due_today'])<span> · Due today</span>@endif
                </div>
            @endif
            <div class="office-record-dates small text-muted mt-2">
                @if($officeRecord['published_at'])<div>Published {{ $officeTimestamp($officeRecord['published_at']) }}</div>@endif
                @if($officeRecord['completed_at'] && $officeRecord['follow_up_on'])<div>Completed {{ $officeTimestamp($officeRecord['completed_at']) }}</div>@endif
                @if($officeRecord['cancelled_at'])<div>Cancelled {{ $officeTimestamp($officeRecord['cancelled_at']) }}</div>@endif
            </div>
            @if($officePrivate)
                @if($officeRecord['can_edit'])
                    <details class="office-record-action mt-3" @if($officeEditOld) open @endif>
                        <summary class="btn btn-sm btn-outline-charcoal">Edit draft</summary>
                        <form method="POST" action="{{ route('workflow.office-records.update', $officeRecord['id']) }}" class="mt-3" data-office-record-form>
                            @csrf @method('PATCH')
                            <input type="hidden" name="record_revision" value="{{ $officeRecord['revision'] }}">
                            <input type="hidden" name="form_context" value="office-record-update-{{ $officeRecord['id'] }}">
                            @include('proposal.partials.office-record-fields', ['officeFieldId' => 'office-edit-'.$officeRecord['id'], 'officeRecordType' => $officeRecord['record_type'], 'officeValues' => $officeRecord, 'officeRecoverInput' => $officeEditOld])
                            <button class="btn btn-sm btn-charcoal mt-3">Save draft changes</button>
                        </form>
                    </details>
                @endif
                @if($officeRecord['can_publish'])
                    <form method="POST" action="{{ route('workflow.office-records.publish', $officeRecord['id']) }}" class="mt-3" data-office-confirm="Publish this record and release its messages to the selected recipients?">
                        @csrf
                        <input type="hidden" name="record_revision" value="{{ $officeRecord['revision'] }}">
                        <input type="hidden" name="form_context" value="office-record-publish-{{ $officeRecord['id'] }}">
                        <button class="btn btn-sm btn-charcoal">Publish record</button>
                    </form>
                @endif
                @if($officeRecord['can_complete'])
                    <details class="office-record-action mt-3" @if($officeCompleteOld) open @endif>
                        <summary class="btn btn-sm btn-outline-charcoal">Complete follow-up</summary>
                        <form method="POST" action="{{ route('workflow.office-records.complete', $officeRecord['id']) }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="record_revision" value="{{ $officeRecord['revision'] }}">
                            <input type="hidden" name="form_context" value="office-record-complete-{{ $officeRecord['id'] }}">
                            <label for="office-result-{{ $officeRecord['id'] }}" class="form-label">Private follow-up result</label>
                            <textarea id="office-result-{{ $officeRecord['id'] }}" name="private_result" class="form-control" rows="3" minlength="5" maxlength="5000" required>{{ $officeCompleteOld ? $officeOldText('private_result') : '' }}</textarea>
                            <button class="btn btn-sm btn-charcoal mt-3">Save follow-up result</button>
                        </form>
                    </details>
                @endif
                @if($officeRecord['can_cancel'])
                    <details class="office-record-action mt-3" @if($officeCancelOld) open @endif>
                        <summary class="small text-danger"><strong>Cancel record</strong></summary>
                        <form method="POST" action="{{ route('workflow.office-records.cancel', $officeRecord['id']) }}" class="mt-3" data-office-confirm="Cancel this record? Its published history will remain available.">
                            @csrf
                            <input type="hidden" name="record_revision" value="{{ $officeRecord['revision'] }}">
                            <input type="hidden" name="form_context" value="office-record-cancel-{{ $officeRecord['id'] }}">
                            <label for="office-cancel-reason-{{ $officeRecord['id'] }}" class="form-label">Private cancellation reason</label>
                            <textarea id="office-cancel-reason-{{ $officeRecord['id'] }}" name="private_reason" class="form-control" rows="3" minlength="5" maxlength="5000" required>{{ $officeCancelOld ? $officeOldText('private_reason') : '' }}</textarea>
                            <button class="btn btn-sm btn-danger mt-3">Cancel record</button>
                        </form>
                    </details>
                @endif
            @endif
        </article>
    @endforeach
    @if($officeCreate)
        @php
            $officeCreatingOld = $officeFormContext === 'office-record-create';
            $officeCreateGuidance = $officeCreate['record_type'] === 'guidance_intervention';
        @endphp
        <details class="office-record-action" @if($officeCreatingOld) open @endif>
            <summary class="btn btn-outline-charcoal">{{ $officeCreateGuidance ? 'New intervention' : 'New Dean decision' }}</summary>
            <form method="POST" action="{{ route('workflow.office-records.store', $case) }}" id="office-record-create" class="mt-3" data-office-record-form>
                @csrf
                <input type="hidden" name="form_context" value="office-record-create">
                @if(count($officeCreate['referrals']) > 0)
                    <label for="office-create-referral" class="form-label">Case / referral</label>
                    <select id="office-create-referral" name="referral_id" class="form-select mb-3" @required(!$officeCreate['can_create_owned'])>
                        @if($officeCreate['can_create_owned'])<option value="" @selected(!$officeCreatingOld || $officeOldText('referral_id') === '')>Assigned case</option>@else<option value="">Select referral</option>@endif
                        @foreach($officeCreate['referrals'] as $officeReferral)
                            <option value="{{ $officeReferral['id'] }}" @selected($officeCreatingOld && $officeOldText('referral_id') === (string) $officeReferral['id'])>{{ $officeReferral['number'] }}</option>
                        @endforeach
                    </select>
                @else
                    <input type="hidden" name="referral_id" value="">
                @endif
                @include('proposal.partials.office-record-fields', ['officeFieldId' => 'office-create', 'officeRecordType' => $officeCreate['record_type'], 'officeValues' => ['recorded_on' => $officeToday], 'officeRecoverInput' => $officeCreatingOld])
                <button class="btn btn-charcoal mt-3">Save office draft</button>
            </form>
        </details>
    @endif
</section>
@endif
