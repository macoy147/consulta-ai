<?php

namespace App\Services;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/** Backend-only adapter. Text uses stdin and never logs/CLI/temp documents. */
class PriorityAiService
{
    public const MODEL = 'qwen3:4b-instruct';
    public const DIGEST = '0edcdef34593eac1aa2be9c7d06c432dcf81945adca5eca2f27662c18f168ba0';
    public const PROMPT = '2426aba18b0a502622270174c2635494e51dd8e286c626ad1549ca28b49c10ef';
    public const UNAVAILABLE = 'AI classification unavailable. Continue with faculty manual review.';
    public const LABELS = ['Low', 'Moderate', 'High'];
    public const FIELDS = [
        'meaningful_current_academic_impact', 'routine_clarification_or_planning_only',
        'minor_isolated_or_resolved_issue', 'substantial_accumulated_academic_impact',
        'multiple_major_requirements_affected', 'explicit_risk_of_failing_or_serious_progression_delay',
        'unresolved_serious_difficulty_after_prior_help', 'repeated_major_assessment_problem',
        'critical_required_process_blocked_near_consequential_deadline',
        'imminent_same_day_or_next_day_consequence', 'actively_blocked_from_critical_required_action',
    ];

    public function classifyPriority(string $concernText): array
    {
        if (! config('priority_ai.enabled')) return $this->unavailable('disabled');
        if (! mb_check_encoding($concernText, 'UTF-8') || ! trim($concernText)
            || mb_strlen($concernText) > 5000 || strlen($concernText) > 20000 || str_contains($concernText, "\0")) {
            return $this->unavailable('invalid_input');
        }
        $timeout = (int) config('priority_ai.timeout', 600);
        if ($timeout < 1 || $timeout > 600 || config('priority_ai.model') !== self::MODEL
            || ! is_file((string) config('priority_ai.python'))) return $this->unavailable('configuration');
        $lock = null;
        $oldLimit = (int) ini_get('max_execution_time');
        try {
            $disk = Storage::disk('local');
            if (! $disk->makeDirectory('priority-ai-runtime')) return $this->unavailable('storage');
            $lock = fopen($disk->path('priority-ai-runtime/reader.lock'), 'c');
            if (! $lock) return $this->unavailable('storage');
            if (! flock($lock, LOCK_EX | LOCK_NB)) return $this->unavailable('busy');
            if (! @set_time_limit($timeout + 30)) return $this->unavailable('configuration');
            $process = Process::path(base_path())->timeout($timeout + 20)->env([
                'PRIORITY_AI_URL' => (string) config('priority_ai.url'),
                'PRIORITY_AI_TIMEOUT' => (string) $timeout, 'PRIORITY_AI_MODEL' => self::MODEL,
                'PYTHONDONTWRITEBYTECODE' => '1', 'PYTHONIOENCODING' => 'utf-8',
                'HTTP_PROXY' => false, 'HTTPS_PROXY' => false, 'ALL_PROXY' => false,
            ])->input(json_encode(['concern_text' => $concernText], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))
                ->run([(string) config('priority_ai.python'), '-B', base_path('tools/priority-ai/worker.py')]);
            $output = $process->output();
            $result = strlen($output) <= 131072 ? json_decode($output, true) : null;
            if (! $process->successful() || ! $this->validResult($result, $concernText)) {
                $code = is_array($result) ? ($result['error']['code'] ?? 'invalid_response') : 'invalid_response';
                return $this->unavailable(in_array($code, ['unavailable', 'integrity', 'configuration', 'invalid_input', 'invalid_response', 'public_endpoint_forbidden', 'remote_model_forbidden'], true) ? $code : 'invalid_response');
            }
            return array_intersect_key($result, array_flip([
                'status', 'priority', 'possible_urgent', 'raw_evidence', 'resolved', 'effective_flags',
                'evidence_issues', 'model', 'model_digest', 'classifier_version', 'rubric_version',
                'prompt_sha256', 'input_sha256', 'timestamp', 'duration_seconds', 'human_validation_required',
            ]));
        } catch (ProcessTimedOutException) {
            return $this->unavailable('timeout');
        } catch (\Throwable) {
            return $this->unavailable('unavailable');
        } finally {
            if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
            @set_time_limit($oldLimit);
        }
    }

    public function unavailable(string $code): array
    {
        Log::warning('Priority AI unavailable', ['code' => $code]);
        return ['status' => 'unavailable', 'priority' => null, 'possible_urgent' => null,
            'error' => ['code' => $code, 'message' => self::UNAVAILABLE],
            'timestamp' => now('UTC')->toIso8601String(), 'human_validation_required' => true];
    }

    private function validResult(mixed $r, string $text): bool
    {
        if (! is_array($r) || ($r['status'] ?? null) !== 'ok' || ! in_array($r['priority'] ?? null, self::LABELS, true)
            || ! is_bool($r['possible_urgent'] ?? null) || ($r['model'] ?? null) !== self::MODEL
            || ($r['model_digest'] ?? null) !== self::DIGEST || ($r['prompt_sha256'] ?? null) !== self::PROMPT
            || ($r['classifier_version'] ?? null) !== 'hybrid-rubric-v0.2' || ($r['rubric_version'] ?? null) !== 'v2.1'
            || ($r['input_sha256'] ?? null) !== hash('sha256', $text) || ($r['human_validation_required'] ?? null) !== true
            || ! is_string($r['timestamp'] ?? null) || ! is_numeric($r['duration_seconds'] ?? null)
            || ! is_finite((float) $r['duration_seconds']) || $r['duration_seconds'] < 0
            || ! is_array($r['raw_evidence'] ?? null) || count($r['raw_evidence']) !== 11
            || ! is_array($r['effective_flags'] ?? null) || count($r['effective_flags']) !== 11
            || ! is_array($r['resolved'] ?? null) || ! is_array($r['evidence_issues'] ?? null)) return false;
        foreach (self::FIELDS as $field) {
            $item = $r['raw_evidence'][$field] ?? null;
            if (! is_array($item) || count($item) !== 2 || ! is_bool($item['value'] ?? null)
                || ! is_string($item['evidence'] ?? null) || ! is_bool($r['effective_flags'][$field] ?? null)) return false;
        }
        return ($r['resolved']['priority'] ?? null) === $r['priority']
            && ($r['resolved']['possible_urgent'] ?? null) === $r['possible_urgent']
            && ($r['resolved']['effective_flags'] ?? null) === $r['effective_flags'];
    }
}
