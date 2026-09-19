@php
    $unfinishedPlan = collect($actionPlans)->contains(fn($plan) => in_array($plan['status'], ['draft', 'published'], true));
    $showCreatePlan = $canWrite && !$terminalCase && !$unfinishedPlan;
    $dateToday = \App\Support\SchoolTime::today()->toDateString();
    $planFormContext = is_string(old('form_context')) ? old('form_context') : '';
    $oldPlanText = static function (string $key): string {
        $value = old($key);
        return is_string($value) ? $value : '';
    };
@endphp
<section class="app-card" id="action-plans">
    <div class="section-title"><h2>Action plans</h2></div>
    @forelse($actionPlans as $plan)
    @php
        $editingOld = $planFormContext === 'action-plan-update-'.$plan['id'];
        $retiringOld = $planFormContext === 'action-plan-retire-'.$plan['id'];
        $planStatusLabel = match ($plan['status']) {
            'retired' => 'Cancelled',
            'completed' => 'Finished',
            default => str($plan['status'])->title(),
        };
    @endphp
    <article class="form-section mb-3 action-plan" data-plan-id="{{ $plan['id'] }}">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
            <h3 class="h5 mb-0">{{ $plan['title'] }}</h3>
            <span class="status-badge status-{{ $plan['status'] }}">{{ $planStatusLabel }}</span>
        </div>
        <div class="small text-muted mt-2">
            @if($plan['published_at'])
                Published {{ \App\Support\SchoolTime::display(\Carbon\Carbon::parse($plan['published_at'])) }}
                <br>{{ $plan['is_acknowledged'] ? 'Acknowledged' : ($plan['status'] === 'retired' ? 'Not acknowledged' : 'Awaiting acknowledgment') }}
                @if($plan['acknowledged_at']) · {{ \App\Support\SchoolTime::display(\Carbon\Carbon::parse($plan['acknowledged_at'])) }} @endif
            @else
                Staff-only draft
            @endif
        </div>
        <ol class="action-plan-tasks mt-3 mb-0">
            @foreach($plan['items'] as $task)
            @php
                $taskOld = $planFormContext === 'action-plan-item-'.$task['id'];
            @endphp
            <li class="mb-3" data-plan-task-id="{{ $task['id'] }}">
                <div class="action-plan-text">{{ $task['text'] }}</div>
                <div class="small mt-1"><strong>Due {{ \Carbon\CarbonImmutable::parse($task['due_on'])->format('M d, Y') }}</strong> · {{ str($task['status'])->title() }}
                    @if($task['is_overdue'])<span class="text-danger"> · Overdue</span>@elseif($task['is_due_today'])<span> · Due today</span>@endif
                </div>
                @if($task['completed_at'] || $task['cancelled_at'])<div class="small text-muted">{{ \App\Support\SchoolTime::display(\Carbon\Carbon::parse($task['completed_at'] ?? $task['cancelled_at'])) }}</div>@endif
                @if($canWrite && !empty($task['private_result']))<div class="small mt-2 action-plan-text"><strong>Staff result:</strong> {{ $task['private_result'] }}</div>@endif
                @if($plan['can_update_items'] && $task['status'] === 'pending')
                <details class="mt-2" @if($taskOld) open @endif><summary class="small"><strong>Update task</strong></summary>
                    <form method="POST" action="{{ route('workflow.action-plan-items.update', $task['id']) }}" class="mt-3">@csrf @method('PATCH')
                        <input type="hidden" name="plan_revision" value="{{ $plan['revision'] }}">
                        <input type="hidden" name="form_context" value="action-plan-item-{{ $task['id'] }}">
                        <label class="form-label" for="task-status-{{ $task['id'] }}">Outcome</label><select id="task-status-{{ $task['id'] }}" name="status" class="form-select mb-2" required><option value="">Select outcome</option><option value="completed" @selected($taskOld && $oldPlanText('status') === 'completed')>Completed</option><option value="cancelled" @selected($taskOld && $oldPlanText('status') === 'cancelled')>Cancelled</option></select>
                        <label class="form-label" for="task-result-{{ $task['id'] }}">Staff result / reason</label><textarea id="task-result-{{ $task['id'] }}" name="private_result" class="form-control mb-2" rows="2" minlength="5" maxlength="2000" required>{{ $taskOld ? $oldPlanText('private_result') : '' }}</textarea>
                        <button class="btn btn-sm btn-charcoal">Save task outcome</button>
                    </form>
                </details>
                @endif
            </li>
            @endforeach
        </ol>
        @if($canWrite && !empty($plan['private_reason']))<div class="small action-plan-text"><strong>Staff cancellation reason:</strong> {{ $plan['private_reason'] }}</div>@endif
        @if($plan['can_edit'])
        <details class="mt-3" @if($editingOld) open @endif><summary class="btn btn-sm btn-outline-charcoal">Edit draft</summary>
            <form method="POST" action="{{ route('workflow.action-plans.update', $plan['id']) }}" class="mt-3">@csrf @method('PATCH')
                <input type="hidden" name="plan_revision" value="{{ $plan['revision'] }}">
                <input type="hidden" name="form_context" value="action-plan-update-{{ $plan['id'] }}">
                <label class="form-label" for="plan-title-{{ $plan['id'] }}">Plan title</label><input id="plan-title-{{ $plan['id'] }}" name="title" class="form-control mb-3" value="{{ $editingOld ? $oldPlanText('title') : $plan['title'] }}" minlength="3" maxlength="180" required>
                @foreach($plan['items'] as $index => $task)
                    <input type="hidden" name="items[{{ $index }}][id]" value="{{ $task['id'] }}">
                    <label class="form-label" for="edit-task-{{ $task['id'] }}">Task {{ $index + 1 }}</label><textarea id="edit-task-{{ $task['id'] }}" name="items[{{ $index }}][text]" class="form-control mb-2" rows="2" minlength="5" maxlength="2000" required>{{ $editingOld ? $oldPlanText('items.'.$index.'.text') : $task['text'] }}</textarea>
                    <label class="form-label" for="edit-due-{{ $task['id'] }}">Due date (PHT)</label><input id="edit-due-{{ $task['id'] }}" type="date" name="items[{{ $index }}][due_on]" class="form-control mb-3" min="{{ $dateToday }}" value="{{ $editingOld ? $oldPlanText('items.'.$index.'.due_on') : $task['due_on'] }}" required>
                @endforeach
                <button class="btn btn-sm btn-charcoal">Save draft changes</button>
            </form>
        </details>
        @endif
        <div class="d-flex flex-wrap gap-2 mt-3">
            @if($plan['can_publish'])
            <form method="POST" action="{{ route('workflow.action-plans.publish', $plan['id']) }}" onsubmit="return confirm('Publish this action plan to the student?')">@csrf<input type="hidden" name="plan_revision" value="{{ $plan['revision'] }}"><button class="btn btn-sm btn-charcoal">Publish to student</button></form>
            @endif
            @if($plan['can_acknowledge'])
            <form method="POST" action="{{ route('workflow.action-plans.acknowledge', $plan['id']) }}" onsubmit="return confirm('Acknowledge that you have read this action plan?')">@csrf<input type="hidden" name="plan_revision" value="{{ $plan['revision'] }}"><button class="btn btn-sm btn-charcoal">Acknowledge plan</button></form>
            @endif
        </div>
        @if($plan['can_retire'])
        <details class="mt-3" @if($retiringOld) open @endif><summary class="small text-danger"><strong>Cancel plan</strong></summary>
            <form method="POST" action="{{ route('workflow.action-plans.retire', $plan['id']) }}" class="mt-2" onsubmit="return confirm('Cancel this plan and its remaining tasks?')">@csrf<input type="hidden" name="plan_revision" value="{{ $plan['revision'] }}">
                <input type="hidden" name="form_context" value="action-plan-retire-{{ $plan['id'] }}">
                <label class="form-label" for="retire-reason-{{ $plan['id'] }}">Staff cancellation reason</label><textarea id="retire-reason-{{ $plan['id'] }}" name="private_reason" class="form-control mb-2" rows="2" minlength="5" maxlength="2000" required>{{ $retiringOld ? $oldPlanText('private_reason') : '' }}</textarea><button class="btn btn-sm btn-danger">Cancel plan</button>
            </form>
        </details>
        @endif
    </article>
    @empty<div class="empty-state"><strong>No action plans</strong></div>@endforelse

    @if($showCreatePlan)
    <details class="mt-3" @if($planFormContext === 'action-plan-create') open @endif><summary class="btn btn-outline-charcoal">New action plan</summary>
        <form method="POST" action="{{ route('workflow.action-plans.store', $case) }}" class="mt-3" id="action-plan-create">@csrf
            <input type="hidden" name="form_context" value="action-plan-create">
            <label for="action-plan-title" class="form-label">Plan title</label><input id="action-plan-title" name="title" class="form-control mb-3" minlength="3" maxlength="180" required value="{{ $planFormContext === 'action-plan-create' ? $oldPlanText('title') : '' }}">
            @php
                $draftItems = $planFormContext === 'action-plan-create' && is_array(old('items')) ? array_slice(array_values(old('items')), 0, 10) : [];
                $draftItems = array_map(static fn($item) => is_array($item) ? $item : [], $draftItems);
                if ($draftItems === []) $draftItems = [['text'=>'', 'due_on'=>'']];
            @endphp
            <div id="action-plan-new-tasks">
                @foreach($draftItems as $index => $task)
                    @include('proposal.partials.action-plan-input', ['taskIndex'=>$index, 'taskText'=>is_string($task['text'] ?? null) ? $task['text'] : '', 'taskDue'=>is_string($task['due_on'] ?? null) ? $task['due_on'] : ''])
                @endforeach
            </div>
            <div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-outline-charcoal" id="action-plan-add-task">Add task</button><button class="btn btn-charcoal">Save action plan draft</button></div>
        </form>
    </details>
    <template id="action-plan-task-template">@include('proposal.partials.action-plan-input', ['taskIndex'=>0, 'taskText'=>'', 'taskDue'=>''])</template>
    @push('scripts')<script src="{{ asset('js/action-plans.js') }}" defer></script>@endpush
    @endif
</section>
