<?php

namespace App\Services;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Organizes every source passage from typed staff notes; never saves a case record. */
class SessionSummaryReader
{
    public const MODEL = [
        'id' => 'Qwen/Qwen3-4B-GGUF',
        'revision' => 'bc640142c66e1fdd12af0bd68f40445458f3869b',
        'quantization' => 'Q5_K_M',
    ];
    public const SECTIONS = ['concern' => 'Concern', 'discussion' => 'Discussion', 'actions' => 'Actions discussed', 'follow_up' => 'Follow-up notes'];
    public const UNAVAILABLE = 'Note organization is unavailable. You can continue writing your documentation.';

    public function available(): bool
    {
        try {
            $root = (string) config('session_summary.runtime_directory');
            if (! config('session_summary.enabled') || ! is_file((string) config('session_summary.python'))
                || ! is_file($root.'/manifest.json') || ! is_file($root.'/model.gguf')
                || ! is_file($root.'/runtime/llama-completion.exe')) return false;
            $manifest = json_decode(file_get_contents($root.'/manifest.json'), true);
            if (! is_array($manifest) || ($manifest['schema_version'] ?? null) !== 1) return false;
            foreach (self::MODEL as $key => $value) if (($manifest['model'][$key] ?? null) !== $value) return false;
            return ($manifest['runtime']['id'] ?? null) === 'ggml-org/llama.cpp'
                && ($manifest['runtime']['revision'] ?? null) === 'b11067';
        } catch (\Throwable) {
            return false;
        }
    }

    public function summarize(string $notes): array
    {
        if (! mb_check_encoding($notes, 'UTF-8') || mb_strlen($notes) > 5000 || mb_strlen(trim($notes)) < 5
            || str_contains($notes, "\0")) throw new HttpException(422, 'Enter between 5 and 5,000 characters of notes.');
        if (! $this->available()) throw new HttpException(503, self::UNAVAILABLE);
        try {
            $disk = Storage::disk('local');
            if (! $disk->makeDirectory('summary-runtime')) throw new \RuntimeException();
            $lock = fopen($disk->path('summary-runtime/reader.lock'), 'c');
        } catch (\Throwable) {
            throw new HttpException(503, self::UNAVAILABLE);
        }
        if ($lock === false) throw new HttpException(503, self::UNAVAILABLE);
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new HttpException(429, 'Another draft is being prepared. Try again shortly.', null, ['Retry-After' => '10']);
        }
        $oldLimit = (int) ini_get('max_execution_time');
        $timeout = max(1, min(120, (int) config('session_summary.timeout', 120)));
        $job = 'summary-runtime/jobs/'.Str::uuid();
        try {
            if (! @set_time_limit($timeout + 20)) throw new HttpException(503, self::UNAVAILABLE);
            if (! $disk->makeDirectory($job)) throw new HttpException(503, self::UNAVAILABLE);
            $process = Process::path(base_path())->timeout($timeout)->env([
                'HF_HUB_OFFLINE' => '1', 'TRANSFORMERS_OFFLINE' => '1',
                'HF_HUB_DISABLE_TELEMETRY' => '1', 'HF_TOKEN' => false,
                'HUGGING_FACE_HUB_TOKEN' => false, 'PYTHONDONTWRITEBYTECODE' => '1',
                'PYTHONIOENCODING' => 'utf-8',
            ])->input(json_encode(['notes' => $notes], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))->run([
                (string) config('session_summary.python'), base_path('tools/session-summary/worker.py'),
                '--runtime-directory', (string) config('session_summary.runtime_directory'),
                '--work-directory', $disk->path($job),
                '--threads', (string) max(1, min(4, (int) config('session_summary.threads', 2))),
            ]);
            if (in_array($process->exitCode(), [2, 4], true)) throw new HttpException(422, 'These notes exceed the drafting limits or contain unsupported characters. Use fewer passages or continue manually.');
            if ($process->exitCode() === 6) throw new HttpException(504, 'Drafting took too long. Try again or continue manually.');
            if ($process->exitCode() === 5) throw new HttpException(422, 'A reliable draft could not be created. Review your notes and continue manually.');
            $output = $process->output();
            $result = strlen($output) <= 60000 ? json_decode($output, true) : null;
            if (! $process->successful() || ! $this->validResult($result, $notes)) throw new HttpException(503, self::UNAVAILABLE);
            $parts = [];
            foreach (self::SECTIONS as $key => $label) {
                if ($result['sections'][$key]) $parts[] = $label."\n".implode("\n", $result['sections'][$key]);
            }
            $draft = implode("\n\n", $parts);
            if (mb_strlen($draft) > 5000) throw new HttpException(422, 'This draft exceeds the documentation limit. Shorten the notes or continue manually.');
            return [
                'sections' => array_intersect_key($result['sections'], self::SECTIONS),
                'content' => $draft, 'source_count' => $result['source_count'],
                'selected_count' => $result['selected_count'], 'model' => self::MODEL,
                'review_required' => true,
            ];
        } catch (ProcessTimedOutException) {
            throw new HttpException(504, 'Drafting took too long. Try again or continue manually.');
        } catch (HttpException $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw new HttpException(503, self::UNAVAILABLE);
        } finally {
            try {
                $disk->deleteDirectory($job);
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
                @set_time_limit($oldLimit);
            }
        }
    }

    private function validResult(mixed $result, string $notes): bool
    {
        if (! is_array($result) || ($result['engine'] ?? null) !== 'local_qwen' || ($result['truncated'] ?? null) !== false
            || ($result['mode'] ?? null) !== 'organize_notes' || ($result['policy_version'] ?? null) !== 'organize-all-sources-v1'
            || ! is_int($result['source_count'] ?? null) || $result['source_count'] < 1 || $result['source_count'] > 40
            || ! is_int($result['selected_count'] ?? null) || $result['selected_count'] < 1
            || $result['selected_count'] !== $result['source_count'] || ! is_array($result['sections'] ?? null)
            || count($result['sections']) !== count(self::SECTIONS)) return false;
        foreach (self::MODEL as $key => $value) if (($result['model'][$key] ?? null) !== $value) return false;
        $seen = [];
        foreach (self::SECTIONS as $key => $label) {
            $snippets = $result['sections'][$key] ?? null;
            if (! is_array($snippets) || ! array_is_list($snippets) || count($snippets) > 40) return false;
            foreach ($snippets as $snippet) {
                if (! is_string($snippet) || trim($snippet) === '' || ! str_contains($notes, $snippet)) return false;
                $seen[] = $snippet;
            }
        }
        // Independently check complete source coverage, including repeated source sentences.
        $sources = preg_split('/(*UCP)(?:\r\n|\r|\n)+|(?<=[.!?])[\t ]+(?=[A-Z0-9\x{00c0}-\x{024f}])/u', $notes);
        if ($sources === false) return false;
        $sources = array_values(array_filter(array_map(fn ($part) => preg_replace('/(*UCP)^\s+|\s+$/u', '', $part), $sources), fn ($part) => $part !== ''));
        if (count($sources) !== $result['source_count'] || count($seen) !== $result['selected_count']) return false;
        $mappedIds = $result['selected_source_ids'] ?? null;
        if (! is_array($mappedIds) || count($mappedIds) !== 4) return false;
        $covered = [];
        foreach (self::SECTIONS as $key => $label) {
            $ids = $mappedIds[$key] ?? null;
            if (! is_array($ids) || ! array_is_list($ids) || count($ids) !== count($result['sections'][$key])) return false;
            $previous = 0;
            foreach ($ids as $index => $id) {
                if (! is_int($id) || $id <= $previous || $id > count($sources) || in_array($id, $covered, true)
                    || $sources[$id - 1] !== $result['sections'][$key][$index]) return false;
                $previous = $id; $covered[] = $id;
            }
        }
        sort($covered, SORT_NUMERIC);
        return $covered === range(1, count($sources));
    }
}
