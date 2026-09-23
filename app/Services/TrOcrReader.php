<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TrOcrReader
{
    public const MODEL = 'microsoft/trocr-small-printed';
    public const REVISION = '04e994ab854b0089d4929f48c2b4dbe2ce78a340';

    public const REQUIRED_FILES = ['config.json', 'generation_config.json', 'model.safetensors',
        'preprocessor_config.json', 'sentencepiece.bpe.model', 'special_tokens_map.json', 'tokenizer_config.json'];

    public function available(): bool
    {
        $directory = (string) config('ocr.trocr.model_directory');
        if (! config('ocr.trocr.enabled') || ! is_file((string) config('ocr.trocr.python'))
            || ! is_file($directory.'/model.safetensors') || ! is_file($directory.'/consulta-model.json')) {
            return false;
        }
        $manifest = json_decode(file_get_contents($directory.'/consulta-model.json'), true);

        foreach (self::REQUIRED_FILES as $file) {
            if (! is_file($directory.'/'.$file) || filesize($directory.'/'.$file) < 1) {
                return false;
            }
        }

        return is_array($manifest) && ($manifest['model'] ?? null) === self::MODEL
            && ($manifest['revision'] ?? null) === self::REVISION;
    }

    /** Read temporary private image bytes; never promote the result to enrollment. */
    public function read(UploadedFile $image): array
    {
        return $this->readUsingProfile($image, false);
    }

    /** Selected only by the authorized Faculty teaching-load endpoints. */
    public function readTeachingLoad(UploadedFile $image): array
    {
        return $this->readUsingProfile($image, true);
    }

    private function readUsingProfile(UploadedFile $image, bool $teachingLoad): array
    {
        if (! $this->available()) {
            throw new HttpException(503, 'TrOCR is unavailable. Choose Standard or try again later.');
        }

        $disk = Storage::disk('local');
        $disk->makeDirectory('ocr-runtime');
        // Keep this stable file: unlinking a held lock would allow another process to bypass it.
        $lock = fopen($disk->path('ocr-runtime/reader.lock'), 'c');
        if ($lock === false) {
            throw new HttpException(503, 'The image reader is unavailable. Please try again later.');
        }
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new HttpException(429, 'TrOCR is reading another image. Please try again shortly.', null, ['Retry-After' => '10']);
        }

        $path = 'ocr-runtime/'.Str::uuid().'.image';
        $previousTimeLimit = (int) ini_get('max_execution_time');
        $timeout = max(1, min(210, (int) config('ocr.trocr.timeout', 210)));
        try {
            // On Windows PHP counts child-process waiting against its request limit.
            // Let the bounded process timeout finish first so finally can remove the upload.
            if (! @set_time_limit($timeout + 20)) {
                throw new HttpException(503, 'TrOCR is unavailable. Choose Standard or try again later.');
            }
            // Under this lock, no other active reader owns an image here. Remove only
            // our UUID uploads left behind by an interrupted/crashed earlier request.
            foreach ($disk->files('ocr-runtime') as $stale) {
                if (preg_match('/^[0-9a-f-]{36}\.image$/D', basename($stale))) {
                    $disk->delete($stale);
                }
            }
            $bytes = file_get_contents($image->getRealPath());
            if ($bytes === false || ! $disk->put($path, $bytes, ['visibility' => 'private'])) {
                throw new HttpException(503, 'The image could not be opened. Please try again.');
            }
            $arguments = [
                (string) config('ocr.trocr.python'), base_path('tools/trocr/worker.py'),
                '--image', $disk->path($path), '--model-dir', (string) config('ocr.trocr.model_directory'),
                '--threads', (string) config('ocr.trocr.threads', 2),
            ];
            if ($teachingLoad) array_push($arguments, '--profile', 'teaching-load');
            $result = Process::path(base_path())->timeout($timeout)->env([
                'HF_HUB_OFFLINE' => '1', 'TRANSFORMERS_OFFLINE' => '1',
                'HF_HUB_DISABLE_TELEMETRY' => '1', 'HF_HUB_DISABLE_IMPLICIT_TOKEN' => '1',
                'HF_TOKEN' => false, 'HUGGING_FACE_HUB_TOKEN' => false,
                'PYTHONDONTWRITEBYTECODE' => '1', 'TOKENIZERS_PARALLELISM' => 'false',
            ])->run($arguments);
            $output = $result->output();
            $payload = strlen($output) <= 1000000 ? json_decode($output, true) : null;
            if (! $result->successful() || ! is_array($payload) || ($payload['ok'] ?? false) !== true) {
                $code = is_array($payload) ? ($payload['error']['code'] ?? '') : '';
                if (in_array($code, ['invalid_image', 'blank_image', 'no_text', 'too_many_lines', 'too_much_text', 'image_too_large'], true)) {
                    throw new HttpException(422, 'This image could not be read. Choose a clear, upright page with readable text.');
                }
                throw new HttpException(503, 'TrOCR could not read the image. Try again or choose Standard.');
            }
            if (($payload['engine'] ?? null) !== 'trocr' || ($payload['model'] ?? null) !== self::MODEL
                || ($payload['revision'] ?? null) !== self::REVISION || ! is_string($payload['text'] ?? null)
                || ! mb_check_encoding($payload['text'], 'UTF-8') || mb_strlen($payload['text']) > 40000) {
                throw new HttpException(503, 'The image reader returned an invalid response. Please try again.');
            }
            $text = trim($payload['text']);
            if ($text === '') {
                throw new HttpException(422, 'No readable text was found. Choose a clearer image.');
            }

            return ['text' => $text, 'engine' => 'trocr', 'model' => self::MODEL, 'revision' => self::REVISION];
        } catch (ProcessTimedOutException) {
            throw new HttpException(504, 'TrOCR took too long. Try a smaller image or choose Standard.');
        } catch (HttpException $exception) {
            throw $exception;
        } catch (\Throwable) {
            // Process errors may include command paths or private model output; do not log or return them.
            throw new HttpException(503, 'TrOCR is unavailable. Choose Standard or try again later.');
        } finally {
            try {
                $disk->delete($path);
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
                @set_time_limit($previousTimeLimit);
            }
        }
    }
}
