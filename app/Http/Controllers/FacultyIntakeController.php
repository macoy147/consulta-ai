<?php

namespace App\Http\Controllers;

use App\Services\FacultyConsultationRequestService;
use Illuminate\Http\{RedirectResponse, Request, Response};
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\{Rule, ValidationException};

class FacultyIntakeController extends Controller
{
    public function create(Request $request, FacultyConsultationRequestService $intake): Response
    {
        $data = $request->validate([
            'context' => ['nullable', Rule::in(['class', 'advising'])],
            'class_offering_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        $contexts = $intake->contexts($request->user());
        $context = $data['context'] ?? 'class';
        $classId = isset($data['class_offering_id']) ? (int) $data['class_offering_id'] : null;
        // Switching to advising never carries a class choice into its authority check.
        if ($context === 'advising') $classId = null;
        $search = trim($data['search'] ?? '');
        $students = ($context === 'advising' || $classId !== null)
            ? $intake->students($request->user(), $context, $classId, $search, (int) ($data['page'] ?? 1)) : null;
        $students?->appends(['context' => $context, 'class_offering_id' => $classId, 'search' => $search]);
        return response()->view('faculty-intake.create', compact('contexts', 'context', 'classId', 'search', 'students'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function selection(Request $request, FacultyConsultationRequestService $intake): Response
    {
        $data = Validator::make($request->query(), $this->selectionRules())->validate();
        $selection = $intake->selection($request->user(), (int) $data['student_id'], $data['context'],
            isset($data['study_load_item_id']) ? (int) $data['study_load_item_id'] : null);
        $inputScope = $this->inputScope($request, $selection);
        return response()->view('faculty-intake.selection', compact('selection', 'inputScope'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, FacultyConsultationRequestService $intake): RedirectResponse
    {
        // Resolve the displayed identity before retaining any failed-form text in the session.
        $identity = Validator::make($request->only(array_keys($this->selectionRules())), $this->selectionRules());
        if ($identity->fails()) return redirect()->route('faculty.requests.create')->withErrors($identity)->header('Cache-Control', 'no-store, private');
        $identity = $identity->validated();
        try {
            $selection = $intake->selection($request->user(), (int) $identity['student_id'], $identity['context'],
                isset($identity['study_load_item_id']) ? (int) $identity['study_load_item_id'] : null);
        } catch (ValidationException $exception) {
            return redirect()->route('faculty.requests.create')->withErrors($exception->errors())->header('Cache-Control', 'no-store, private');
        }
        try {
            $record = $intake->submit($request->user(), $request->except('_token'));
        } catch (ValidationException $exception) {
            $old = ['_faculty_intake_scope' => $this->inputScope($request, $selection)];
            foreach (['concern_title' => 180, 'concern_description' => 3000] as $field => $limit) {
                $value = $request->input($field);
                $old[$field] = is_string($value) ? mb_substr($value, 0, $limit) : '';
            }
            $old['student_visibility_acknowledgment'] = in_array($request->input('student_visibility_acknowledgment'), [true, 1, '1', 'yes', 'on', 'true'], true);
            return redirect()->route('faculty.requests.selection', $identity)->withErrors($exception->errors())->withInput($old)
                ->header('Cache-Control', 'no-store, private');
        }
        return redirect()->route('faculty.requests.show', $record)->with('success', 'Consultation initiated.')
            ->header('Cache-Control', 'no-store, private');
    }

    private function selectionRules(): array
    {
        return ['student_id' => ['required', 'integer', 'min:1'], 'context' => ['required', Rule::in(['class', 'advising'])],
            'study_load_item_id' => ['nullable', 'required_if:context,class', 'prohibited_if:context,advising', 'integer', 'min:1']];
    }

    private function inputScope(Request $request, array $selection): string
    {
        return hash('sha256', implode(':', [$request->user()->id, $selection['student_id'], $selection['context'], $selection['study_load_item_id'] ?? 0]));
    }
}
