<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SessionTranscriptionReader
{
    public const MODEL = 'openai/whisper-base';
    public const REVISION = 'e37978b90ca9030d5170a5c07aadb050351a65bb';
    public const REQUIRED_FILES = ['added_tokens.json', 'config.json', 'generation_config.json', 'merges.txt',
        'model.safetensors', 'normalizer.json', 'preprocessor_config.json', 'special_tokens_map.json',
        'tokenizer_config.json', 'tokenizer.json', 'vocab.json'];
    private const UUID_WAV = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.wav$/D';

    public function available(): bool
    {
        try {
            if (!config('session_transcription.enabled') || !is_file((string) config('session_transcription.python'))) return false;
            $manifestPath = (string) config('session_transcription.manifest');
            if (!is_file($manifestPath) || filesize($manifestPath) > 20000) return false;
            $manifest = json_decode((string) file_get_contents($manifestPath), true);
            if (!is_array($manifest) || ($manifest['model_id'] ?? null) !== self::MODEL || ($manifest['revision'] ?? null) !== self::REVISION
                || !is_array($manifest['files'] ?? null) || count($manifest['files']) !== count(self::REQUIRED_FILES)) return false;
            $names = [];
            foreach ($manifest['files'] as $entry) {
                if (!is_array($entry) || !is_string($entry['name'] ?? null) || !in_array($entry['name'], self::REQUIRED_FILES, true)
                    || in_array($entry['name'], $names, true) || !is_int($entry['bytes'] ?? null) || $entry['bytes'] < 1 || $entry['bytes'] > 400000000
                    || !is_string($entry['sha256'] ?? null) || !preg_match('/^[0-9a-f]{64}$/D', $entry['sha256'])) return false;
                $file = (string) config('session_transcription.model_directory').'/'.$entry['name'];
                if (!is_file($file) || filesize($file) !== $entry['bytes']) return false;
                $names[] = $entry['name'];
            }
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function read(UploadedFile $audio): array
    {
        abort_unless($this->available(), 503, 'Local transcription is unavailable. Please try again later.');
        abort_unless($audio->isValid() && strtolower($audio->getClientOriginalExtension()) === 'wav', 422, 'Choose a valid WAV recording.');
        abort_if($audio->getSize() > 8 * 1024 * 1024, 422, 'Choose a WAV recording up to 8 MB.');
        try {
            $disk = Storage::disk('local');
            $disk->makeDirectory('transcription-runtime');
            $lock = @fopen($disk->path('transcription-runtime/reader.lock'), 'c');
        } catch (\Throwable) {
            throw new HttpException(503, 'Local transcription is unavailable. Please try again later.');
        }
        if ($lock === false) throw new HttpException(503, 'Local transcription is unavailable. Please try again later.');
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new HttpException(429, 'Another recording is being transcribed. Please try again shortly.', null, ['Retry-After' => '10']);
        }
        $path = 'transcription-runtime/'.Str::uuid().'.wav';
        $previousTimeLimit = (int) ini_get('max_execution_time');
        $timeout = max(1, min(210, (int) config('session_transcription.timeout', 210)));
        try {
            if (!@set_time_limit($timeout + 20)) throw new HttpException(503, 'Local transcription is unavailable. Please try again later.');
            foreach ($disk->files('transcription-runtime') as $stale) {
                if (preg_match(self::UUID_WAV, basename($stale)) && !$disk->delete($stale)) {
                    throw new HttpException(503, 'Local transcription is unavailable. Please try again later.');
                }
            }
            $handle = @fopen($audio->getRealPath(), 'rb');
            if ($handle === false) throw new HttpException(422, 'The recording could not be opened.');
            try { $bytes = stream_get_contents($handle, 8 * 1024 * 1024 + 1); }
            finally { fclose($handle); }
            abort_unless(is_string($bytes) && $bytes !== '' && strlen($bytes) <= 8 * 1024 * 1024, 422, 'Choose a WAV recording up to 8 MB.');
            if (!$disk->put($path, $bytes, ['visibility' => 'private'])) throw new HttpException(503, 'The recording could not be opened. Please try again.');
            $result = Process::path(base_path())->timeout($timeout)->env([
                'HF_HUB_OFFLINE' => '1', 'TRANSFORMERS_OFFLINE' => '1', 'HF_HUB_DISABLE_TELEMETRY' => '1',
                'HF_HUB_DISABLE_IMPLICIT_TOKEN' => '1', 'HF_TOKEN' => false, 'HUGGING_FACE_HUB_TOKEN' => false,
                'PYTHONDONTWRITEBYTECODE' => '1', 'TOKENIZERS_PARALLELISM' => 'false',
            ])->run([(string) config('session_transcription.python'), base_path('tools/transcription/worker.py'),
                '--audio', $disk->path($path), '--model-dir', (string) config('session_transcription.model_directory'),
                '--manifest', (string) config('session_transcription.manifest'), '--threads',
                (string) max(1, min(2, (int) config('session_transcription.threads', 2)))]);
            $output = $result->output();
            $payload = strlen($output) <= 150000 ? json_decode($output, true) : null;
            if (!$result->successful() || !is_array($payload) || ($payload['ok'] ?? null) !== true) {
                $keys = is_array($payload) ? array_keys($payload) : []; sort($keys);
                $errorKeys = is_array($payload['error'] ?? null) ? array_keys($payload['error']) : []; sort($errorKeys);
                $controlled = $result->exitCode() === 2 && $keys === ['error', 'ok'] && ($payload['ok'] ?? null) === false
                    && $errorKeys === ['code', 'message'] && is_string($payload['error']['code']) && is_string($payload['error']['message']);
                $code = $controlled ? $payload['error']['code'] : '';
                $message = match ($code) {
                    'invalid_audio', 'unsupported_audio' => 'Choose a complete 16 kHz, 16-bit PCM WAV recording.',
                    'audio_too_large' => 'Choose a WAV recording up to 8 MB and 180 seconds.',
                    'no_speech' => 'No clear speech was detected. Choose an audible recording.',
                    'unclear_audio' => 'The recording could not be transcribed reliably. Choose a shorter or clearer recording.',
                    'unsupported_language' => 'Choose a clear English recording.',
                    'too_much_text' => 'The transcription exceeds the preview limit. Choose a shorter recording.',
                    default => null,
                };
                if ($message !== null) throw new HttpException(422, $message);
                throw new HttpException(503, 'The recording could not be transcribed. Please try again.');
            }
            return $this->validateResponse($payload);
        } catch (ProcessTimedOutException) {
            throw new HttpException(504, 'Transcription took too long. Choose a shorter recording and try again.');
        } catch (HttpException $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw new HttpException(503, 'Local transcription is unavailable. Please try again later.');
        } finally {
            try {
                if (!$disk->delete($path)) throw new \RuntimeException();
            } catch (\Throwable) {
                throw new HttpException(503, 'Local transcription is unavailable. Please try again later.');
            }
            finally { flock($lock, LOCK_UN); fclose($lock); @set_time_limit($previousTimeLimit); }
        }
    }

    private function validateResponse(array $payload): array
    {
        $invalid = fn () => new HttpException(503, 'The transcription reader returned an invalid response. Please try again.');
        $keys = array_keys($payload); sort($keys);
        $expected = ['ok', 'engine', 'model', 'revision', 'language', 'duration_ms', 'text', 'chunks', 'elapsed_ms']; sort($expected);
        if ($keys !== $expected || $payload['engine'] !== 'whisper' || $payload['model'] !== self::MODEL
            || $payload['revision'] !== self::REVISION || $payload['language'] !== 'en'
            || !is_int($payload['duration_ms']) || $payload['duration_ms'] < 1 || $payload['duration_ms'] > 180000
            || !is_int($payload['elapsed_ms']) || $payload['elapsed_ms'] < 0 || $payload['elapsed_ms'] > 210000
            || !is_string($payload['text']) || !mb_check_encoding($payload['text'], 'UTF-8')
            || mb_strlen($payload['text']) < 1 || mb_strlen($payload['text']) > 5000
            || !is_array($payload['chunks']) || !array_is_list($payload['chunks']) || count($payload['chunks']) < 1 || count($payload['chunks']) > 10) throw $invalid();
        $cursor = 0; $texts = [];
        foreach ($payload['chunks'] as $chunk) {
            if (!is_array($chunk)) throw $invalid();
            $keys = array_keys($chunk); sort($keys);
            if ($keys !== ['end_ms', 'start_ms', 'status', 'text'] || !is_int($chunk['start_ms']) || !is_int($chunk['end_ms'])
                || $chunk['start_ms'] !== $cursor || $chunk['end_ms'] <= $cursor || $chunk['end_ms'] - $cursor > 30000
                || $chunk['end_ms'] > $payload['duration_ms'] || !is_string($chunk['text']) || !mb_check_encoding($chunk['text'], 'UTF-8')
                || mb_strlen($chunk['text']) > 5000 || preg_match('/[\x00-\x1F\x7F]/u', $chunk['text'])
                || !in_array($chunk['status'], ['silence', 'transcribed'], true)
                || ($chunk['status'] === 'silence' && $chunk['text'] !== '')
                || ($chunk['status'] === 'transcribed' && ($chunk['text'] === '' || trim($chunk['text']) !== $chunk['text']))) throw $invalid();
            if ($chunk['status'] === 'transcribed') $texts[] = $chunk['text'];
            $cursor = $chunk['end_ms'];
        }
        if ($cursor !== $payload['duration_ms'] || implode(' ', $texts) !== $payload['text']) throw $invalid();
        return array_intersect_key($payload, array_flip(['engine', 'model', 'revision', 'language', 'duration_ms', 'text', 'chunks']));
    }
}
