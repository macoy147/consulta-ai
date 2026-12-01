<?php

namespace App\Services;

use App\Models\ConcernCategory;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\StudyLoad;
use App\Models\User;
use App\Support\CaseAccess;
use App\Support\PriorityLabel;

class ConcernReviewService
{
    public function __construct(private readonly ConcernModelReader $reader) {}

    public function analyze(ConsultationRequest $request, User $reviewer): array
    {
        $facultyOrigin = $request->initiation_source === 'faculty';
        $result = $this->reader->analyze($request->concern_title, $request->concern_description);
        $classification = $result['classification'];
        $scores = array_values($classification['scores']);
        rsort($scores);
        $uncertain = $classification['score'] < 0.75 || ($scores[0] - $scores[1]) < 0.20 || $result['truncated'];
        $profile = $result['profile'] ?? 'routing-v1';
        $semantic = null;
        $mappingReason = null;
        if ($profile === 'semantic-v1') {
            $label = $classification['semantic_label'];
            $semantic = ['code' => $label, 'name' => ConcernModelReader::SEMANTIC_CATEGORIES[$label],
                'score' => $classification['score'], 'uncertain' => $uncertain];
            [$categoryCode, $mappingReason] = $this->mapSemanticCategory($label, $request);
        } else {
            $categoryCode = $classification['category_code'];
        }
        $category = $categoryCode === null ? null
            : ConcernCategory::where('category_code', $categoryCode)->where('is_active', true)->first();
        if ($semantic !== null && $category === null && $mappingReason === null) $mappingReason = 'category_unavailable';

        // History is restricted to the reviewer's existing full-case access, never a student's private office history.
        $history = CaseAccess::scopeFullCases(ConsultationCase::query(), $reviewer)
            ->where('student_id', $request->student_id)->where('consultation_request_id', '!=', $request->id)
            ->where('opened_at', '>=', now()->subDays(90));
        $open = (clone $history)->whereNotIn('case_status', CaseLifecycleService::TERMINAL_CASES)->exists();
        // Advancing a case's current meeting must not hide an earlier missed meeting.
        $missed = (clone $history)->whereHas('appointments', fn ($query) => $query->where('status', 'no_show'))->exists();
        $repeated = (clone $history)->count() >= 2;

        $weights = ['Low' => 0, 'Normal' => 20, 'High' => 60, 'Urgent' => 100];
        $attentionPriority = $request->validatedPriority() ?? $request->triageLog?->suggested_priority;
        $baseline = $weights[$attentionPriority] ?? 20;
        $score = $baseline;
        $factors = ['Review baseline: '.PriorityLabel::display($attentionPriority).' ('.$baseline.' points).'];
        if (! $facultyOrigin && ! $result['truncated'] && $result['sentiment']['label'] === 'negative' && $result['sentiment']['score'] >= 0.70) {
            $score += 15;
            $factors[] = 'Negative sentiment signal (+15).';
        }
        if ($open) { $score += 15; $factors[] = 'Another accessible case is unresolved (+15).'; }
        if ($missed) { $score += 20; $factors[] = 'A recent accessible appointment was missed (+20).'; }
        if ($repeated) { $score += 10; $factors[] = 'Two or more recent accessible cases (+10).'; }
        $score = min(100, $score);
        // Negative sentiment is not a clinical assessment. Only an existing Urgent priority stays Urgent.
        $priority = $attentionPriority === 'Urgent' ? 'Urgent' : ($score >= 60 ? 'High' : ($score >= 20 ? 'Normal' : 'Low'));

        return [
            'profile' => $profile, 'semantic_category' => $semantic,
            'category' => ['id' => $category?->id, 'code' => $categoryCode,
                'name' => $category?->category_name ?? 'Unavailable category', 'score' => $classification['score'],
                'uncertain' => $uncertain || ! $category, 'mapping_reason' => $mappingReason],
            'input_source' => $request->initiation_source ?? 'unrecorded',
            'sentiment' => $facultyOrigin ? null : ['label' => $result['sentiment']['label'], 'score' => $result['sentiment']['score'],
                'uncertain' => $result['truncated'] || $result['sentiment']['score'] < 0.60],
            'priority' => ['label' => $priority, 'display_label' => PriorityLabel::display($priority),
                'score' => $score, 'factors' => $factors],
            'review_required' => true, 'models' => $result['models'], 'truncated' => $result['truncated'],
            // Faculty cannot reclassify an academic case into confidential Guidance ownership through this form.
            'usable_category' => $category !== null && $category->category_code !== 'student_welfare' && ! $uncertain,
        ];
    }

    private function mapSemanticCategory(string $label, ConsultationRequest $request): array
    {
        return match ($label) {
            'academic', 'attendance', 'performance' => $this->hasCurrentVerifiedSubject($request)
                ? ['subject_consultation', null] : [null, 'subject_required'],
            'advising' => ['academic_advising', null],
            'other' => ['general_consultation', null],
            'welfare' => ['student_welfare', 'referral_required'],
            'referral' => [null, 'referral_required'],
            default => [null, 'manual_category'],
        };
    }

    private function hasCurrentVerifiedSubject(ConsultationRequest $request): bool
    {
        if ($request->request_type !== 'subject' || ! $request->study_load_item_id) return false;
        $student = User::whereKey($request->student_id)->first();
        $load = $student ? StudyLoad::currentVerifiedForStudent($student) : null;
        if (! $load || (int) $load->academic_term_id !== (int) $request->academic_term_id) return false;
        return $load->items()->whereKey($request->study_load_item_id)->where('enrollment_status', 'enrolled')
            ->whereHas('classOffering', fn ($offering) => $offering
                ->where('academic_term_id', $load->academic_term_id)->where('status', 'active'))->exists();
    }
}
