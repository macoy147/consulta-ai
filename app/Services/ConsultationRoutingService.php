<?php

namespace App\Services;

use App\Models\AiTriageLog;
use App\Models\CaseAssignment;
use App\Models\CaseStatusHistory;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\RoutingDecision;
use App\Models\StudyLoadItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ConsultationRoutingService
{
    public function __construct(
        private readonly AutomatedTriageService $triage,
        private readonly NotificationService $notifications,
        private readonly AuditService $audit,
    ) {}

    public function submit(ConsultationRequest $request, User $student): ConsultationCase
    {
        return DB::transaction(function () use ($request, $student) {
            $assessment = $this->triage->assess(
                $request->concern_title,
                $request->concern_description,
                $request->request_type,
            );

            $route = $this->resolveTarget($request);

            $request->update([
                'request_number' => $request->request_number ?: $this->uniqueReference('CR', ConsultationRequest::class, 'request_number'),
                'concern_category_id' => $assessment['category_id'],
                'category' => $assessment['category'],
                'priority' => $assessment['priority'],
                'assigned_faculty_id' => $route['role'] === User::ROLE_FACULTY ? $route['user']?->id : null,
                'routing_destination' => $route['label'],
                'routing_reason' => $route['reason'],
                'is_sensitive' => in_array($request->request_type, ['welfare'], true),
                'request_status' => 'pending',
                'submitted_at' => now(),
            ]);

            AiTriageLog::create([
                'consultation_request_id' => $request->id,
                'input_text' => hash('sha256', $request->concern_title.' '.$request->concern_description),
                'detected_category' => $assessment['category'],
                'detected_priority' => $assessment['priority'],
                'triage_reason' => $assessment['reason'],
                'rule_used' => $assessment['rule'],
                'review_status' => 'pending',
            ]);

            RoutingDecision::create([
                'consultation_request_id' => $request->id,
                'source' => $route['source'],
                'target_role' => $route['role'],
                'target_user_id' => $route['user']?->id,
                'reason' => $route['reason'],
                'confidence_score' => $route['confidence'],
                'is_final' => $route['source'] === 'deterministic',
                'decided_by' => $route['source'] === 'deterministic' ? $student->id : null,
                'validated_by' => $route['source'] === 'deterministic' ? $student->id : null,
                'validated_at' => $route['source'] === 'deterministic' ? now() : null,
            ]);

            $case = ConsultationCase::create([
                'case_number' => $this->uniqueReference('CASE', ConsultationCase::class, 'case_number'),
                'originating_request_id' => $request->id,
                'student_id' => $student->id,
                'concern_category_id' => $assessment['category_id'],
                'assigned_role' => $route['role'],
                'assigned_user_id' => $route['user']?->id,
                'priority' => $assessment['priority'],
                'confidentiality_level' => $request->is_sensitive ? 'restricted' : 'standard',
                'case_status' => 'assigned',
                'opened_at' => now(),
            ]);

            CaseAssignment::create([
                'consultation_case_id' => $case->id,
                'assigned_role' => $route['role'],
                'assigned_user_id' => $route['user']?->id,
                'assignment_type' => 'primary',
                'assignment_reason' => $route['reason'],
                'assigned_by' => $student->id,
                'started_at' => now(),
            ]);

            CaseStatusHistory::create([
                'consultation_case_id' => $case->id,
                'from_status' => null,
                'to_status' => 'assigned',
                'changed_by' => $student->id,
                'reason' => 'Consultation request submitted and routed.',
                'changed_at' => now(),
            ]);

            if ($route['user']) {
                $this->notifications->send(
                    $route['user'],
                    'New consultation case',
                    "{$request->request_number} has been routed to your queue.",
                    'request',
                    $this->caseUrl($route['role'], $request, $case),
                    $assessment['priority'] === 'Urgent' ? 'urgent' : 'normal',
                );
            } else {
                $this->notifications->sendToRole(
                    $route['role'],
                    'New consultation case',
                    "{$request->request_number} is waiting in your role queue.",
                    'request',
                    $this->caseUrl($route['role'], $request, $case),
                    $assessment['priority'] === 'Urgent' ? 'urgent' : 'normal',
                );
            }

            $this->audit->record('request', 'consultation_request_submitted', $request, $student, null, [
                'request_number' => $request->request_number,
                'request_type' => $request->request_type,
                'priority' => $request->priority,
                'routing_destination' => $request->routing_destination,
            ]);

            return $case;
        });
    }

    private function resolveTarget(ConsultationRequest $request): array
    {
        if ($request->request_type === 'subject' && $request->study_load_item_id) {
            $item = StudyLoadItem::with('classOffering.activeFacultyAssignment.faculty')
                ->findOrFail($request->study_load_item_id);
            $faculty = $item->classOffering?->activeFacultyAssignment?->faculty;

            if ($faculty?->isFaculty() && $faculty->account_status === 'active') {
                return [
                    'role' => User::ROLE_FACULTY,
                    'user' => $faculty,
                    'label' => $faculty->name,
                    'source' => 'deterministic',
                    'confidence' => 1,
                    'reason' => 'Matched through the verified study-load item, EDP code, and official faculty assignment.',
                ];
            }
        }

        $role = match ($request->request_type) {
            'policy' => User::ROLE_DEAN,
            'welfare' => User::ROLE_GUIDANCE_SAO,
            default => User::ROLE_FACULTY,
        };

        if ($request->request_type === 'subject') {
            throw ValidationException::withMessages(['study_load_item_id' => 'This class needs one active assigned faculty member. Contact academic administration.']);
        }
        // Legacy callers share the explicit intake configuration and cannot select
        // an arbitrary account or override the assigned recipient with client input.
        $user = app(IntakeRoutingService::class)->resolve($role, true);

        return [
            'role' => $role,
            'user' => $user,
            'label' => $user?->name ?? User::roleDisplayName($role),
            'source' => 'rules',
            'confidence' => 0.75,
            'reason' => match ($role) {
                User::ROLE_DEAN => 'Policy and academic-exception concerns enter the Dean review queue.',
                User::ROLE_GUIDANCE_SAO => 'Student-welfare concerns enter the restricted Guidance/SAO queue.',
                default => 'General and advising concerns enter the Faculty/Adviser review queue.',
            },
        ];
    }

    private function uniqueReference(string $prefix, string $modelClass, string $column): string
    {
        do {
            $reference = $prefix.'-'.now()->format('ym').'-'.Str::upper(Str::random(6));
        } while ($modelClass::where($column, $reference)->exists());

        return $reference;
    }

    private function caseUrl(string $role, ConsultationRequest $request, ConsultationCase $case): string
    {
        return match ($role) {
            User::ROLE_DEAN => route('dean.cases.show', $case),
            User::ROLE_GUIDANCE_SAO => route('guidance.cases.show', $case),
            default => route('faculty.requests.show', $request),
        };
    }
}
