<?php

namespace App\Services;

use App\Models\ConcernCategory;

class AutomatedTriageService
{
    public function assess(string $title, string $description, string $requestType): array
    {
        $text = strtolower($title.' '.$description);

        $profiles = [
            'subject' => [
                'category_code' => 'subject_consultation',
                'category' => 'Subject Consultation',
                'priority' => 'Normal',
                'keywords' => ['grade', 'quiz', 'exam', 'subject', 'project', 'assignment', 'laboratory'],
            ],
            'advising' => [
                'category_code' => 'academic_advising',
                'category' => 'Academic Advising',
                'priority' => 'Normal',
                'keywords' => ['enroll', 'study load', 'prerequisite', 'shift', 'retake', 'units', 'graduation'],
            ],
            'policy' => [
                'category_code' => 'policy_exception',
                'category' => 'Policy / Academic Escalation',
                'priority' => 'High',
                'keywords' => ['appeal', 'exception', 'policy', 'dean', 'waiver'],
            ],
            'welfare' => [
                'category_code' => 'student_welfare',
                'category' => 'Student Welfare',
                'priority' => 'High',
                'keywords' => ['welfare', 'financial', 'family', 'harassment', 'bullying', 'support'],
            ],
            'general' => [
                'category_code' => 'general_consultation',
                'category' => 'General Consultation',
                'priority' => 'Low',
                'keywords' => [],
            ],
        ];

        $profile = $profiles[$requestType] ?? $profiles['general'];
        $matched = collect($profile['keywords'])->filter(fn (string $keyword) => str_contains($text, $keyword))->values();

        $urgent = ['immediate danger', 'suicide', 'self harm', 'self-harm', 'hurt myself', 'unsafe now', 'emergency'];
        $high = ['urgent', 'depressed', 'anxiety', 'overwhelmed', 'cannot cope', 'threatened', 'violence'];

        $urgentMatches = collect($urgent)->filter(fn (string $keyword) => str_contains($text, $keyword))->values();
        $highMatches = collect($high)->filter(fn (string $keyword) => str_contains($text, $keyword))->values();

        $priority = $profile['priority'];
        $riskFlag = false;

        if ($highMatches->isNotEmpty()) {
            $priority = 'High';
        }

        if ($urgentMatches->isNotEmpty()) {
            $priority = 'Urgent';
            $riskFlag = true;
        }

        $category = ConcernCategory::where('code', $profile['category_code'])->first();

        $reasonParts = ["Request type: {$requestType}."];
        if ($matched->isNotEmpty()) {
            $reasonParts[] = 'Related terms: '.$matched->join(', ').'.';
        }
        if ($highMatches->isNotEmpty() || $urgentMatches->isNotEmpty()) {
            $reasonParts[] = 'Urgency terms require prompt authorized human review.';
        }

        return [
            'category_id' => $category?->id,
            'category' => $category?->name ?? $profile['category'],
            'priority' => $priority,
            'reason' => implode(' ', $reasonParts),
            'rule' => 'automated_triage_rules_v2',
            'risk_flag' => $riskFlag,
        ];
    }
}
