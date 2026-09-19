<?php

namespace App\Services;

use App\Models\ConcernCategory;

class AutomatedTriageService
{
    public function assessAutomatically(string $title, string $description, bool $hasVerifiedSubject = false): array
    {
        $text = strtolower($title.' '.$description);
        $profiles = [
            'welfare' => ['student_welfare', ['welfare', 'mental health', 'depressed', 'anxiety', 'harassment', 'bullying', 'family problem', 'financial problem', 'personal support']],
            'policy' => ['policy_exception', ['appeal', 'exception', 'policy', 'waiver', 'dean approval', 'formal complaint']],
            'advising' => ['academic_advising', ['study load', 'prerequisite', 'enrollment', 'enrolment', 'shift course', 'retake', 'units', 'graduation', 'academic plan', 'advising']],
            'subject' => ['subject_consultation', ['grade', 'quiz', 'exam', 'subject', 'project', 'assignment', 'laboratory', 'lesson', 'topic', 'requirement']],
        ];

        $requestType = 'general';
        $categoryCode = 'general_consultation';
        $matched = collect();
        foreach ($profiles as $type => [$code, $keywords]) {
            $matches = collect($keywords)->filter(fn (string $keyword) => str_contains($text, $keyword))->values();
            if ($matches->isNotEmpty()) {
                $requestType = $type;
                $categoryCode = $code;
                $matched = $matches;
                break;
            }
        }
        if ($requestType === 'general' && $hasVerifiedSubject) {
            $requestType = 'subject';
            $categoryCode = 'subject_consultation';
            $matched = collect(['verified subject selected']);
        }

        $urgentTerms = ['immediate danger', 'suicide', 'self harm', 'self-harm', 'hurt myself', 'unsafe now', 'emergency'];
        $highTerms = ['urgent', 'depressed', 'anxiety', 'overwhelmed', 'cannot cope', 'threatened', 'violence', 'harassment', 'bullying'];
        $urgentMatches = collect($urgentTerms)->filter(fn (string $keyword) => str_contains($text, $keyword))->values();
        $highMatches = collect($highTerms)->filter(fn (string $keyword) => str_contains($text, $keyword))->values();

        $category = ConcernCategory::where('category_code', $categoryCode)->first();
        $priority = $category?->default_priority ?? ($requestType === 'general' ? 'Low' : 'Normal');
        if ($highMatches->isNotEmpty()) $priority = 'High';
        if ($urgentMatches->isNotEmpty()) $priority = 'Urgent';

        $reason = ['Request type and category were generated from the title and concern details.'];
        if ($matched->isNotEmpty()) $reason[] = 'Matched terms: '.$matched->join(', ').'.';
        if ($highMatches->isNotEmpty() || $urgentMatches->isNotEmpty()) $reason[] = 'Risk or urgency terms require prompt faculty validation.';

        return [
            'request_type' => $requestType,
            'category_code' => $categoryCode,
            'category_id' => $category?->id,
            'category' => $category?->category_name ?? str($requestType)->replace('_', ' ')->title()->toString(),
            'priority' => $priority,
            'reason' => implode(' ', $reason),
            'rule' => 'automated_text_classification_rules_v1',
            'risk_flag' => $urgentMatches->isNotEmpty(),
        ];
    }

    public function assess(string $title, string $description, ?string $requestType = null): array
    {
        if (! $requestType) return $this->assessAutomatically($title, $description);
        $result = $this->assessAutomatically($title, $description, $requestType === 'subject');
        if ($result['request_type'] === 'general' && in_array($requestType, ['subject', 'advising', 'policy', 'welfare'], true)) {
            $mapping = ['subject'=>'subject_consultation','advising'=>'academic_advising','policy'=>'policy_exception','welfare'=>'student_welfare'];
            $category = ConcernCategory::where('category_code', $mapping[$requestType])->first();
            $result['request_type'] = $requestType;
            $result['category_code'] = $mapping[$requestType];
            $result['category_id'] = $category?->id;
            $result['category'] = $category?->category_name ?? str($requestType)->title()->toString();
            $result['priority'] = $category?->default_priority ?? $result['priority'];
        }
        return $result;
    }
}
