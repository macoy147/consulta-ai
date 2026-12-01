<?php

namespace Tests\Feature;

use App\Models\{AuditLog, CaseEvent, ConsultationCase, ConsultationRequest, RequestClarification, SystemNotification, User};
use App\Services\{AuditService, ClarificationNotificationService, ClarificationService};
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ClarificationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
    }
    private function requestRecord(): ConsultationRequest { return ConsultationRequest::firstOrFail(); }
    private function actor(string $email): User { return User::where('email', $email)->firstOrFail(); }
    private function service(): ClarificationService { return app(ClarificationService::class); }
    private function ask(array $changes = [], ?User $actor = null): RequestClarification
    {
        $request = $this->requestRecord();
        return $this->service()->ask($request, $actor ?? $request->faculty,
            array_replace(['text' => 'Which project requirement needs further explanation?', 'expected_clarification_id' => 0, 'revision' => 0], $changes));
    }
    private function answer(RequestClarification $round, array $changes = [], ?User $actor = null): RequestClarification
    {
        $request = $this->requestRecord();
        return $this->service()->reply($request, $round, $actor ?? $request->student,
            array_replace(['text' => 'I need help interpreting the fictional output format.', 'revision' => 1], $changes));
    }
    private function cancel(RequestClarification $round, array $changes = []): RequestClarification
    {
        $request = $this->requestRecord();
        return $this->service()->cancel($request, $round, $request->faculty, array_replace(['reason' => 'The original concern already supplies the required details.', 'revision' => 1], $changes));
    }
    private function counts(): array
    {
        return collect(['request_clarifications', 'consultation_requests', 'consultation_cases', 'case_events', 'audit_logs', 'system_notifications'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
    }
    private function invalid(callable $callback, string $field): void
    {
        $before = $this->counts();
        try { $callback(); $this->fail('Expected rejection.'); } catch (ValidationException $e) { $this->assertArrayHasKey($field, $e->errors()); }
        $this->assertSame($before, $this->counts());
    }
    private function forbidden(callable $callback): void
    {
        $before = $this->counts();
        try { $callback(); $this->fail('Expected forbidden.'); } catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        $this->assertSame($before, $this->counts());
    }

    public function test_real_encrypted_question_and_response_preserve_all_parent_records_and_create_private_effects(): void
    {
        $request = $this->requestRecord(); $case = $request->consultationCase;
        $beforeRequest = $request->getRawOriginal(); $beforeCase = $case->getRawOriginal();
        $question = $this->ask();
        $this->assertSame('awaiting_response', $question->status);
        $this->assertTrue($this->service()->hasPending($request));
        $this->assertSame($question->question, Crypt::decryptString(DB::table('request_clarifications')->value('question')));
        $this->assertStringNotContainsString($question->question, $question->getRawOriginal('question'));
        $this->assertArrayNotHasKey('question', $question->toArray());
        $answered = $this->answer($question);
        $this->assertSame('answered', $answered->status); $this->assertSame(2, $answered->revision);
        $this->assertSame($request->student_id, $answered->replied_by);
        $this->assertSame($answered->response, Crypt::decryptString($answered->getRawOriginal('response')));
        $this->assertFalse($this->service()->hasPending($request));
        $this->assertSame($beforeRequest, $request->fresh()->getRawOriginal()); $this->assertSame($beforeCase, $case->fresh()->getRawOriginal());
        $this->assertSame(2, CaseEvent::where('event_type', 'like', 'clarification_%')->count());
        $logs = AuditLog::where('action', 'like', 'request.clarification_%')->get();
        $this->assertSame(['request.clarification_requested', 'request.clarification_responded'], $logs->pluck('action')->all());
        $this->assertSame($question->id, $logs->first()->facts['clarification_id']);
        $notices = SystemNotification::where('notification_type', 'clarification')->orderBy('id')->get();
        $this->assertSame([$request->student_id, $request->assigned_faculty_id], $notices->pluck('user_id')->all());
        $this->assertNotNull($notices->first()->invalidated_at); $this->assertNull($notices->last()->invalidated_at);
        foreach (['case_events', 'audit_logs', 'system_notifications'] as $table) {
            $raw = DB::table($table)->get()->toJson();
            $this->assertStringNotContainsString($question->question, $raw); $this->assertStringNotContainsString($answered->response, $raw);
        }
        foreach ([$request->student, $request->faculty] as $actor) {
            $visible = $this->service()->forRequest($request, $actor)->sole();
            $this->assertSame($question->question, $visible['question']); $this->assertSame($answered->response, $visible['response']);
        }
    }

    public function test_cancel_preserves_encrypted_reason_and_can_begin_a_new_round_only_with_current_head(): void
    {
        $first = $this->ask(); $cancelled = $this->cancel($first);
        $this->assertSame('cancelled', $cancelled->status); $this->assertSame(2, $cancelled->revision);
        $this->assertSame($cancelled->cancellation_reason, Crypt::decryptString($cancelled->getRawOriginal('cancellation_reason')));
        $this->invalid(fn () => $this->ask(), 'revision');
        $second = $this->ask(['expected_clarification_id' => $first->id, 'revision' => 2, 'text' => 'Please identify the second fictional task.']);
        $this->assertNotSame($first->id, $second->id); $this->assertSame(2, RequestClarification::count());
        $this->assertSame($cancelled->getRawOriginal(), $first->fresh()->getRawOriginal());
    }

    public function test_duplicate_stale_or_cross_round_responses_create_no_partial_effects(): void
    {
        $first = $this->ask();
        $this->invalid(fn () => $this->ask(), 'revision');
        $this->invalid(fn () => $this->ask(['expected_clarification_id' => $first->id, 'revision' => 1]), 'clarification');
        $this->invalid(fn () => $this->answer($first, ['revision' => 0]), 'revision');
        $this->invalid(fn () => $this->answer($first, ['revision' => 8]), 'revision');
        $this->answer($first);
        $this->invalid(fn () => $this->answer($first), 'revision');
        $this->invalid(fn () => $this->cancel($first), 'revision');
        $second = $this->ask(['expected_clarification_id' => $first->id, 'revision' => 2]);
        $this->cancel($second);
        $this->invalid(fn () => $this->answer($second), 'revision');
    }

    public static function wrongActors(): array { return [['student2@consulta.ai'], ['faculty2@consulta.ai'], ['dean@consulta.ai'], ['guidance@consulta.ai'], ['admin@consulta.ai']]; }
    #[DataProvider('wrongActors')]
    public function test_unrelated_staff_students_and_offices_cannot_read_or_mutate(string $email): void
    {
        $round = $this->ask(); $actor = $this->actor($email); $request = $this->requestRecord();
        $this->forbidden(fn () => $this->service()->forRequest($request, $actor));
        $this->forbidden(fn () => $this->answer($round, actor: $actor));
        $this->forbidden(fn () => $this->service()->cancel($request, $round, $actor, ['reason' => 'Forged cancellation attempt.', 'revision' => 1]));
    }

    public function test_student_cannot_ask_and_faculty_cannot_answer_for_the_student(): void
    {
        $this->forbidden(fn () => $this->ask(actor: $this->requestRecord()->student));
        $round = $this->ask(); $this->forbidden(fn () => $this->answer($round, actor: $this->requestRecord()->faculty));
    }

    public function test_roster_membership_and_old_auth_objects_cannot_create_access(): void
    {
        $round = $this->ask(); $request = $this->requestRecord(); $new = $this->actor('faculty2@consulta.ai');
        \App\Models\StudentAdviserAssignment::create(['student_user_id' => $request->student_id, 'academic_term_id' => $request->academic_term_id,
            'mode' => 'assigned', 'faculty_user_id' => $new->id, 'revision' => 1]);
        $this->forbidden(fn () => $this->service()->forRequest($request, $new));
        $oldStudent = $request->student;
        User::whereKey($oldStudent->id)->update(['account_status' => 'inactive']);
        $this->forbidden(fn () => $this->service()->forRequest($request, $oldStudent));
        $this->forbidden(fn () => $this->answer($round, actor: $oldStudent));
    }

    public static function ineligibleStates(): array { return [['reviewed'], ['faculty_review'], ['case_closed'], ['case_awaiting'], ['history']]; }
    #[DataProvider('ineligibleStates')]
    public function test_new_question_rejects_post_review_or_scheduled_or_closed_records(string $state): void
    {
        $request = $this->requestRecord();
        match ($state) {
            'reviewed' => $request->update(['reviewed_at' => now(), 'reviewed_by' => $request->assigned_faculty_id]),
            'faculty_review' => $request->update(['request_status' => 'faculty_review']),
            'case_closed' => $request->consultationCase->update(['case_status' => 'closed']),
            'case_awaiting' => $request->consultationCase->update(['case_status' => 'awaiting_student']),
            'history' => $this->addCancelledMeeting($request),
        };
        $this->invalid(fn () => $this->ask(), 'clarification');
    }

    private function addCancelledMeeting(ConsultationRequest $request): void
    {
        $case = $request->consultationCase;
        $meeting = \App\Models\AppointmentSchedule::create(['consultation_case_id' => $case->id, 'student_id' => $request->student_id,
            'provider_user_id' => $request->assigned_faculty_id, 'meeting_number' => 1, 'revision' => 1,
            'scheduled_start' => now()->addDay(), 'scheduled_end' => now()->addDay()->addMinutes(30), 'mode' => 'Online',
            'status' => 'cancelled', 'proposed_by' => $request->assigned_faculty_id, 'cancelled_at' => now()]);
        $case->update(['current_appointment_id' => $meeting->id]);
    }

    public static function officeStates(): array { return [['welfare_type'], ['policy_type'], ['welfare_category'], ['office_owner'], ['inconsistent_owner']]; }
    #[DataProvider('officeStates')]
    public function test_restricted_and_inconsistent_legacy_contexts_fail_closed(string $state): void
    {
        $request = $this->requestRecord(); $faculty = $request->faculty;
        match ($state) {
            'welfare_type' => $request->update(['request_type' => 'welfare']),
            'policy_type' => $request->update(['request_type' => 'policy']),
            'welfare_category' => $request->update(['concern_category_id' => \App\Models\ConcernCategory::where('category_code', 'student_welfare')->value('id')]),
            'office_owner' => $request->consultationCase->update(['assigned_role' => User::ROLE_GUIDANCE_SAO]),
            'inconsistent_owner' => $request->consultationCase->update(['assigned_user_id' => $this->actor('faculty2@consulta.ai')->id]),
        };
        $this->forbidden(fn () => $this->ask(actor: $faculty));
        $this->forbidden(fn () => $this->service()->forRequest($request, $faculty));
    }

    public function test_validation_rejects_whitespace_oversize_and_forged_author_or_status(): void
    {
        foreach ([['text' => '   '], ['text' => str_repeat('a', 2001)]] as $input) $this->invalid(fn () => $this->ask($input), 'text');
        foreach (['asked_by', 'student_id', 'status', 'visibility_scope', 'consultation_request_id'] as $field)
            $this->invalid(fn () => $this->ask([$field => 'forged']), 'clarification');
        $round = $this->ask(); $this->invalid(fn () => $this->answer($round, ['text' => str_repeat('a', 3001)]), 'text');
        $this->invalid(fn () => $this->cancel($round, ['reason' => '  ']), 'reason');
    }

    public function test_cross_request_round_binding_is_forbidden(): void
    {
        $round = $this->ask(); $other = $this->requestRecord()->replicate();
        $other->fill(['request_number' => 'CR-OTHER-DRAFT'])->save();
        $case = $this->requestRecord()->consultationCase->replicate();
        $case->fill(['consultation_request_id' => $other->id, 'case_number' => 'CASE-OTHER-DRAFT'])->save();
        $this->forbidden(fn () => $this->service()->reply($other, $round, $other->student, ['text' => 'Wrong request binding attempt.', 'revision' => 1]));
    }

    public function test_gate_reports_pending_but_leaves_existing_statuses_untouched(): void
    {
        $request = $this->requestRecord(); $this->service()->assertNoPending($request);
        $round = $this->ask(); $this->invalid(fn () => $this->service()->assertNoPending($request), 'clarification');
        $this->assertSame('submitted', $request->fresh()->request_status); $this->assertSame('open', $request->consultationCase->fresh()->case_status);
        $this->cancel($round); $this->service()->assertNoPending($request); $this->assertFalse($this->service()->hasPending($request));
    }

    public function test_presentation_helpers_hide_office_contexts_and_allow_only_current_participant_actions(): void
    {
        $request = $this->requestRecord();
        foreach (['dean@consulta.ai', 'guidance@consulta.ai', 'admin@consulta.ai', 'faculty2@consulta.ai', 'student2@consulta.ai'] as $email) {
            $actor = $this->actor($email); $this->assertFalse($this->service()->canRead($request, $actor));
            $state = $this->service()->presentation($request, $actor);
            $this->assertFalse($state['can_read']); $this->assertSame(0, $state['latest_id']); $this->assertNull($state['pending_id']);
        }
        $this->assertTrue($this->service()->canAsk($request, $request->faculty));
        $this->assertFalse($this->service()->canAsk($request, $request->student));
        $round = $this->ask();
        $student = $this->service()->presentation($request, $request->student); $faculty = $this->service()->presentation($request, $request->faculty);
        $this->assertTrue($student['can_reply']); $this->assertFalse($student['can_cancel']);
        $this->assertTrue($faculty['can_cancel']); $this->assertFalse($faculty['can_reply']); $this->assertFalse($faculty['can_ask']);
        $this->assertSame($round->id, $student['pending_id']);
        $this->answer($round); $this->assertTrue($this->service()->canAsk($request, $request->faculty));
        $request->update(['request_type' => 'welfare']);
        $this->assertFalse($this->service()->canRead($request, $request->student));
        $this->assertFalse($this->service()->presentation($request, $request->faculty)['can_read']);
    }

    public function test_reasoned_cancel_can_clear_pending_gate_after_other_case_work_without_rewriting_parent_state(): void
    {
        $request = $this->requestRecord(); $round = $this->ask(); $case = $request->consultationCase;
        $referral = \App\Models\Referral::create(['referral_number' => 'REF-CLARIFICATION-DRAFT', 'consultation_case_id' => $case->id,
            'referred_by' => $request->assigned_faculty_id, 'target_role' => User::ROLE_DEAN,
            'target_user_id' => $this->actor('dean@consulta.ai')->id, 'reason' => 'Review a separate academic matter.',
            'minimum_necessary_summary' => 'Fictional academic review.',
            'status' => 'pending', 'referred_at' => now()]);
        $case->update(['case_status' => 'referred']);
        $requestBefore = $request->fresh()->getRawOriginal(); $caseBefore = $case->fresh()->getRawOriginal();
        $referralBefore = $referral->fresh()->getRawOriginal();
        $this->assertTrue($this->service()->presentation($request, $request->faculty)['can_cancel']);
        $this->invalid(fn () => $this->answer($round), 'clarification');
        $cancelled = $this->cancel($round); $this->assertSame('cancelled', $cancelled->status);
        $this->assertFalse($this->service()->hasPending($request));
        $this->assertSame($requestBefore, $request->fresh()->getRawOriginal()); $this->assertSame($caseBefore, $case->fresh()->getRawOriginal());
        $this->assertSame($referralBefore, $referral->fresh()->getRawOriginal());
        $this->assertSame($round->question, $round->fresh()->question);
    }

    public function test_actor_deactivation_at_transaction_start_and_changed_ownership_fail_closed(): void
    {
        $faculty = $this->requestRecord()->faculty; $disableArmed = true;
        DB::connection()->beforeStartingTransaction(function () use (&$disableArmed, $faculty) {
            if ($disableArmed) { $disableArmed = false; User::whereKey($faculty->id)->update(['account_status' => 'inactive']); }
        });
        $this->forbidden(fn () => $this->ask(actor: $faculty));
        $faculty->update(['account_status' => 'active']);
        $request = $this->requestRecord(); $replacement = $this->actor('faculty2@consulta.ai'); $ownershipArmed = true;
        DB::connection()->beforeStartingTransaction(function () use (&$ownershipArmed, $request, $replacement) {
            if ($ownershipArmed) {
                $ownershipArmed = false;
                $request->update(['assigned_faculty_id' => $replacement->id]);
                $request->consultationCase->update(['assigned_user_id' => $replacement->id]);
            }
        });
        $this->forbidden(fn () => $this->ask(actor: $faculty));
        $this->assertSame(0, RequestClarification::count());
        $this->assertSame($replacement->id, $request->fresh()->assigned_faculty_id);
    }

    public function test_review_head_rejects_missing_and_stale_history_tokens_even_after_a_round_finishes(): void
    {
        $request = $this->requestRecord();
        $this->assertSame(['id' => 0, 'revision' => 0], $this->service()->headState($request));
        $this->service()->assertHead($request, 0, 0);
        $round = $this->ask();
        $this->invalid(fn () => $this->service()->assertHead($request, 0, 0), 'revision');
        $this->invalid(fn () => $this->service()->assertHead($request, $round->id, 1), 'clarification');
        $before = $this->service()->headState($request);
        $this->answer($round);
        $this->assertNotSame($before, $this->service()->headState($request));
        $this->invalid(fn () => $this->service()->assertHead($request, 0, 0), 'revision');
        $this->invalid(fn () => $this->service()->assertHead($request, $round->id, 1), 'revision');
        $this->service()->assertHead($request, $round->id, 2);
        $this->assertSame(['id' => $round->id, 'revision' => 2], $this->service()->headState($request));
    }

    public static function failureStages(): array { return [['ask', 'audit'], ['ask', 'notice'], ['reply', 'audit'], ['reply', 'notice'], ['cancel', 'audit'], ['cancel', 'notice']]; }
    #[DataProvider('failureStages')]
    public function test_dependency_failure_rolls_back_all_encrypted_state_and_effects(string $action, string $dependency): void
    {
        $round = $action === 'ask' ? null : $this->ask(); $before = $this->counts();
        if ($dependency === 'audit') $this->mock(AuditService::class)->shouldReceive('log')->andThrow(new \RuntimeException('Draft failure.'));
        else $this->mock(ClarificationNotificationService::class)->shouldReceive('changed')->andThrow(new \RuntimeException('Draft failure.'));
        try { match ($action) { 'ask' => $this->ask(), 'reply' => $this->answer($round), 'cancel' => $this->cancel($round) }; $this->fail(); }
        catch (\RuntimeException $e) { $this->assertSame('Draft failure.', $e->getMessage()); }
        $this->assertSame($before, $this->counts());
        if ($round) { $this->assertSame('awaiting_response', $round->fresh()->status); $this->assertSame(1, $round->fresh()->revision); }
    }

    public function test_database_guards_refuse_overwrite_delete_replace_and_second_pending_question(): void
    {
        $round = $this->ask(); $id = $round->id;
        $writes = [
            fn () => DB::table('request_clarifications')->where('id', $id)->delete(),
            fn () => DB::table('request_clarifications')->where('id', $id)->update(['question' => Crypt::encryptString('Changed immutable question.')]),
            fn () => DB::table('request_clarifications')->where('id', $id)->update(['revision' => 0]),
            fn () => RequestClarification::create(['consultation_request_id' => $round->consultation_request_id, 'asked_by' => $round->asked_by,
                'question' => 'Second pending question.', 'asked_at' => now()]),
        ];
        foreach ($writes as $write) { try { $write(); $this->fail('Expected database rejection.'); } catch (QueryException $e) { $this->assertGuard($e); } }
        if (DB::getDriverName() === 'sqlite') {
            $attrs = $round->getRawOriginal(); unset($attrs['id'], $attrs['pending_request_id']);
            $sql = 'INSERT OR REPLACE INTO request_clarifications ('.implode(',', array_keys($attrs)).') VALUES ('.implode(',', array_fill(0, count($attrs), '?')).')';
            try { DB::statement($sql, array_values($attrs)); $this->fail(); } catch (QueryException $e) { $this->assertGuard($e); }
        }
        $this->assertSame(1, RequestClarification::count()); $this->assertSame($round->getRawOriginal(), $round->fresh()->getRawOriginal());
        $this->answer($round);
        try { DB::table('request_clarifications')->where('id', $id)->update(['response' => Crypt::encryptString('Rewritten terminal response.')]); $this->fail(); }
        catch (QueryException $e) { $this->assertGuard($e); }
    }

    private function assertGuard(QueryException $e): void
    {
        $this->assertContains((int) ($e->errorInfo[1] ?? 0), DB::getDriverName() === 'mysql' ? [1644, 1062] : [19]);
    }

    public function test_notification_links_only_open_the_current_authorized_participants_request(): void
    {
        $request = $this->requestRecord(); $round = $this->ask();
        $asked = SystemNotification::where('notification_type', 'clarification')->sole();
        $this->actingAs($request->student);
        $this->assertSame(route('student.requests.show', $request, false).'#request-clarifications', $asked->actionPath());
        $this->actingAs($this->actor('student2@consulta.ai')); $this->assertNull($asked->actionPath());
        $this->actingAs($this->actor('dean@consulta.ai')); $this->assertNull($asked->actionPath());
        $this->answer($round);
        $answered = SystemNotification::where('notification_type', 'clarification')->latest('id')->firstOrFail();
        $this->actingAs($request->faculty);
        $this->assertSame(route('faculty.requests.show', $request, false).'#request-clarifications', $answered->actionPath());
        $this->actingAs($request->student); $this->assertNull($asked->fresh()->actionPath());
        $this->actingAs($request->faculty); $request->update(['request_type' => 'welfare']);
        $this->assertNull($answered->actionPath());
    }

    public function test_pending_round_blocks_every_generic_case_status_until_cancelled(): void
    {
        $request = $this->requestRecord(); $case = $request->consultationCase;
        $round = $this->ask(); $before = $case->getRawOriginal();
        foreach (['open', 'in_progress', 'awaiting_student', 'resolved', 'closed', 'rejected'] as $status) {
            $this->invalid(fn () => app(\App\Services\CaseLifecycleService::class)->updateCase(
                $case, $request->faculty, $status, 'Fictional status change reason.', 0, 0), 'clarification');
            $this->assertSame($before, $case->fresh()->getRawOriginal());
        }
        $this->cancel($round);
        $this->approveIntakeFixture($request);
        app(\App\Services\CaseLifecycleService::class)->updateCase(
            $case, $request->faculty, 'in_progress', 'Fictional progress after cancellation.', 0, 0);
        $this->assertSame('in_progress', $case->fresh()->case_status);
    }

    public function test_policy_category_alone_does_not_hide_history_or_permit_a_new_question(): void
    {
        $request = $this->requestRecord(); $round = $this->ask(); $this->answer($round);
        $request->update(['concern_category_id' => \App\Models\ConcernCategory::where('category_code', 'policy_exception')->value('id')]);
        foreach ([$request->student, $request->faculty] as $actor) {
            $this->assertTrue($this->service()->canRead($request, $actor));
            $this->assertSame($round->question, $this->service()->forRequest($request, $actor)->sole()['question']);
            $this->assertFalse($this->service()->canAsk($request, $actor));
        }
        $this->forbidden(fn () => $this->ask(['expected_clarification_id' => $round->id, 'revision' => 2]));
        $request->consultationCase->update(['assigned_role' => User::ROLE_DEAN]);
        $this->forbidden(fn () => $this->service()->forRequest($request, $request->student));
        $this->forbidden(fn () => $this->service()->forRequest($request, $request->faculty));
    }

}
