<?php

namespace App\Services;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Local, transient inference. No request text is placed in command lines or files. */
class ConcernModelReader
{
    public const MODELS = [
        'classification' => ['id' => 'MoritzLaurer/mDeBERTa-v3-base-xnli-multilingual-nli-2mil7', 'revision' => 'b5113eb38ab63efdd7f280f8c144ea8b13f978ce'],
        'sentiment' => ['id' => 'cardiffnlp/twitter-xlm-roberta-base-sentiment', 'revision' => 'f2f1202b1bdeb07342385c3f807f9c07cd8f5cf8'],
    ];

    public const CATEGORIES = ['subject_consultation', 'academic_advising', 'policy_exception', 'student_welfare', 'general_consultation'];
    public const SEMANTIC_CATEGORIES = [
        'academic' => 'Academic concern', 'attendance' => 'Attendance concern',
        'behavioral' => 'Behavioral concern', 'advising' => 'Advising concern',
        'performance' => 'Performance concern', 'welfare' => 'Welfare concern',
        'referral' => 'Referral concern', 'other' => 'Other concern',
    ];
    public const PROFILES = ['routing-v1', 'semantic-v1'];
    public const UNAVAILABLE = 'AI analysis is unavailable. You can continue with manual review.';

    public function available(): bool
    {
        try {
            return $this->hasModels();
        } catch (\Throwable) {
            return false;
        }
    }

    private function hasModels(): bool
    {
        $root = (string) config('concern_ai.model_directory');
        if ($this->profile() === null || ! config('concern_ai.enabled') || ! is_file((string) config('concern_ai.python')) || ! is_file($root.'/manifest.json')) {
            return false;
        }
        $manifest = json_decode(file_get_contents($root.'/manifest.json'), true);
        if (! is_array($manifest) || ($manifest['schema_version'] ?? null) !== 1) return false;
        foreach (self::MODELS as $task => $model) {
            foreach ($model as $key => $value) {
                if (($manifest['models'][$task][$key] ?? null) !== $value) return false;
            }
            if (! is_file($root.'/'.$task.'/config.json') || ! is_file($root.'/'.$task.'/model.safetensors')) return false;
        }
        return true;
    }

    public function analyze(string $title, string $description): array
    {
        if (! mb_check_encoding($title.$description, 'UTF-8') || mb_strlen($title) > 180
            || mb_strlen($description) > 5000 || trim($description) === '') {
            throw new HttpException(422, 'This concern cannot be analyzed. Continue with manual review.');
        }
        $profile = $this->profile();
        if ($profile === null || ! $this->available()) throw new HttpException(503, self::UNAVAILABLE);

        try {
            $disk = Storage::disk('local');
            if (! $disk->makeDirectory('concern-ai-runtime')) throw new \RuntimeException();
            $lock = fopen($disk->path('concern-ai-runtime/reader.lock'), 'c');
        } catch (\Throwable) {
            throw new HttpException(503, self::UNAVAILABLE);
        }
        if ($lock === false) throw new HttpException(503, self::UNAVAILABLE);
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new HttpException(429, 'Another concern is being analyzed. Try again shortly.', null, ['Retry-After' => '10']);
        }
        $oldLimit = (int) ini_get('max_execution_time');
        $timeout = max(1, min(120, (int) config('concern_ai.timeout', 120)));
        try {
            if (! @set_time_limit($timeout + 20)) throw new HttpException(503, self::UNAVAILABLE);
            $process = Process::path(base_path())->timeout($timeout)->env([
                'HF_HUB_OFFLINE' => '1', 'TRANSFORMERS_OFFLINE' => '1',
                'HF_HUB_DISABLE_TELEMETRY' => '1', 'HF_HUB_DISABLE_IMPLICIT_TOKEN' => '1',
                'HF_TOKEN' => false, 'HUGGING_FACE_HUB_TOKEN' => false,
                'PYTHONDONTWRITEBYTECODE' => '1', 'TOKENIZERS_PARALLELISM' => 'false',
                'PYTHONIOENCODING' => 'utf-8',
            ])->input(json_encode(['title' => $title, 'description' => $description], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))->run([
                (string) config('concern_ai.python'), base_path('tools/concern-ai/worker.py'),
                '--model-directory', (string) config('concern_ai.model_directory'),
                '--threads', (string) max(1, min(4, (int) config('concern_ai.threads', 2))),
                '--profile', $profile,
            ]);
            $output = $process->output();
            $result = strlen($output) <= 16000 ? json_decode($output, true) : null;
            if (! $process->successful() || ! $this->validResult($result, $profile)) {
                throw new HttpException(503, self::UNAVAILABLE);
            }
            // Reconstruct an allow-listed response; never echo worker diagnostics or arbitrary text.
            return [
                'profile' => $profile,
                'classification' => array_intersect_key($result['classification'], array_flip([
                    $profile === 'semantic-v1' ? 'semantic_label' : 'category_code', 'score', 'scores',
                ])),
                'sentiment' => array_intersect_key($result['sentiment'], array_flip(['label', 'score', 'scores'])),
                'truncated' => $result['truncated'], 'models' => self::MODELS,
            ];
        } catch (ProcessTimedOutException) {
            throw new HttpException(504, 'AI analysis took too long. Try again or continue with manual review.');
        } catch (HttpException $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw new HttpException(503, self::UNAVAILABLE);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
            @set_time_limit($oldLimit);
        }
    }

    private function profile(): ?string
    {
        $profile = config('concern_ai.profile', 'routing-v1');
        return is_string($profile) && in_array($profile, self::PROFILES, true) ? $profile : null;
    }

    private function validResult(mixed $result, string $profile): bool
    {
        if (! is_array($result) || ($result['engine'] ?? null) !== 'local_transformers' || ! is_bool($result['truncated'] ?? null)) return false;
        // Unversioned output is accepted only for the existing five-category worker.
        if ((array_key_exists('profile', $result) ? $result['profile'] : 'routing-v1') !== $profile) return false;
        foreach (self::MODELS as $task => $model) {
            foreach ($model as $key => $value) if (($result['models'][$task][$key] ?? null) !== $value) return false;
        }
        $semantic = $profile === 'semantic-v1';
        if ($semantic && (! is_array($result['classification'] ?? null)
            || array_diff(array_keys($result['classification']), ['semantic_label', 'score', 'scores']))) return false;
        return $this->validScores($result['classification'] ?? null,
                $semantic ? array_keys(self::SEMANTIC_CATEGORIES) : self::CATEGORIES,
                $semantic ? 'semantic_label' : 'category_code')
            && $this->validScores($result['sentiment'] ?? null, ['negative', 'neutral', 'positive'], 'label');
    }

    private function validScores(mixed $result, array $labels, string $labelKey): bool
    {
        if (! is_array($result) || ! in_array($result[$labelKey] ?? null, $labels, true) || ! is_array($result['scores'] ?? null)) return false;
        if (count($result['scores']) !== count($labels)) return false;
        foreach ($labels as $label) {
            $value = $result['scores'][$label] ?? null;
            if ((! is_int($value) && ! is_float($value)) || ! is_finite((float) $value) || $value < 0 || $value > 1) return false;
        }
        $score = $result['score'] ?? null;
        return (is_int($score) || is_float($score)) && is_finite((float) $score)
            && abs(array_sum($result['scores']) - 1) < 0.001
            && abs($score - max($result['scores'])) < 0.00001
            && abs($score - $result['scores'][$result[$labelKey]]) < 0.00001;
    }
}
