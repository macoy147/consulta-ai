<?php

namespace App\Http\Controllers;

use App\Models\ConsultationCase;
use App\Services\SessionTranscriptionAccess;
use App\Services\SessionTranscriptionReader;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SessionTranscriptionController extends Controller
{
    public function __invoke(Request $request, ConsultationCase $consultationCase, SessionTranscriptionAccess $access, SessionTranscriptionReader $reader)
    {
        try {
            abort_unless($request->user()->isFaculty(), 403, 'Transcription is unavailable for this case.');
            abort_if(array_diff(array_keys($request->except('_token')), ['audio', 'appointment_id', 'appointment_revision', 'recording_permission']),
                422, 'The transcription request contains unsupported fields.');
            $data = $request->validate([
                'audio' => ['required', 'file', 'max:8192', 'extensions:wav'],
                'appointment_id' => ['required', 'integer', 'min:1'],
                'appointment_revision' => ['required', 'integer', 'min:1'],
                'recording_permission' => ['required', 'accepted'],
            ]);
            $before = $access->snapshot($consultationCase, $request->user(), (int) $data['appointment_id'], (int) $data['appointment_revision']);
            $result = $reader->read($data['audio']);
            $access->assertUnchanged($consultationCase, $request->user(), $before);
            return response()->json($result + ['appointment_id' => $before['appointment_id'],
                'appointment_revision' => $before['appointment_revision'], 'review_required' => true])
                ->header('Cache-Control', 'no-store, private');
        } catch (ValidationException $exception) {
            return response()->json(['message' => 'Check the recording, meeting and permission confirmation.', 'errors' => $exception->errors()], 422)
                ->header('Cache-Control', 'no-store, private');
        } catch (HttpException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->getStatusCode(), $exception->getHeaders())
                ->header('Cache-Control', 'no-store, private');
        }
    }
}
