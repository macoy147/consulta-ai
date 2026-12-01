<?php

namespace Tests\Feature;

use App\Models\{AppointmentSchedule, AuditLog, CaseActionPlan, CaseActionPlanItem, CaseEvent, ConcernCategory, ConsultationCase, ConsultationRequest, Referral, User};
use App\Services\ActionPlanService;
use App\Support\SchoolTime;
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ActionPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $student;
    private User $faculty;
    private User $dean;
    private User $guidance;
    private User $admin;
    private ConsultationCase $case;
    private ActionPlanService $plans;

    protected function setUp(): void
    {
        parent::setUp();
        // September 19, 00:05 in Manila; the UTC calendar still says September 18.
        $this->travelTo(Carbon::parse('2026-09-18 16:05:00', 'UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        foreach (['student', 'faculty', 'dean', 'guidance', 'admin'] as $role) {
            $this->{$role} = User::where('email', $role.'@consulta.ai')->firstOrFail();
        }
        $this->case = ConsultationCase::where('case_number', 'CASE-DEMO-001')->firstOrFail();
        $this->approveIntakeFixture($this->case->request);
        $this->plans = app(ActionPlanService::class);
    }

    public function test_a_draft_keeps_content_encrypted_and_is_visible_only_to_authorized_case_staff(): void
    {
        $plan = $this->draft();
        $this->assertSame('draft', $plan->status);
        $this->assertSame(1, $plan->revision);
        $this->assertCount(2, $plan->items);
        $this->assertSame('PrivatePlanTitleFixture', $plan->fresh()->title);
        $this->assertStringNotContainsString('PrivatePlanTitleFixture', json_encode(DB::table($plan->getTable())->where('id', $plan->id)->first()));
        $this->assertStringNotContainsString('PrivateTaskTextFixture', json_encode(DB::table((new CaseActionPlanItem)->getTable())->get()));
        $this->assertStringContainsString('PrivatePlanTitleFixture', json_encode($this->plans->forCase($this->case, $this->faculty)));
        $this->assertStringContainsString('PrivatePlanTitleFixture', json_encode($this->plans->forCase($this->case, $this->dean)));
        $this->assertSame([], $this->plans->forCase($this->case, $this->student));
        $this->assertSame([], $this->plans->forCase($this->case, $this->admin));
    }

    public function test_publishing_shares_the_plan_and_acknowledgment_tracks_the_published_content_revision(): void
    {
        $plan = $this->draft();
        $this->plans->publish($plan, $this->faculty, 1);
        $plan->refresh();
        $this->assertSame('published', $plan->status);
        $this->assertSame(2, $plan->revision);
        $this->assertSame(2, $plan->published_revision);
        $this->assertStringContainsString('PrivateTaskTextFixture', json_encode($this->plans->forCase($this->case, $this->student)));

        $this->plans->acknowledge($plan, $this->student, 2);
        $plan->refresh();
        $acknowledgedAt = $plan->acknowledged_at->toDateTimeString();
        $this->assertSame(3, $plan->revision);
        $this->assertSame(2, $plan->acknowledged_revision);
        $this->plans->setTaskStatus($plan->items->first(), $this->faculty, 'completed', 'PrivateTaskResultFixture', 3);
        $plan->refresh();
        $this->assertSame(4, $plan->revision);
        $this->assertSame(2, $plan->published_revision);
        $this->assertSame(2, $plan->acknowledged_revision);
        $this->assertSame($acknowledgedAt, $plan->acknowledged_at->toDateTimeString());
        $this->assertSame('published', $plan->status);
    }

    public function test_private_task_results_are_encrypted_and_omitted_from_student_output_and_event_metadata(): void
    {
        $plan = $this->published();
        $item = $plan->items->first();
        $this->plans->setTaskStatus($item, $this->faculty, 'completed', 'PrivateTaskResultFixture', $plan->revision);
        $this->assertSame('PrivateTaskResultFixture', $item->fresh()->private_result);
        $this->assertStringNotContainsString('PrivateTaskResultFixture', json_encode(DB::table($item->getTable())->where('id', $item->id)->first()));
        $this->assertStringContainsString('PrivateTaskResultFixture', json_encode($this->plans->forCase($this->case, $this->faculty)));
        $studentPlans = $this->plans->forCase($this->case, $this->student);
        $studentItem = collect($studentPlans[0]['items'])->firstWhere('id', $item->id);
        $this->assertArrayNotHasKey('private_result', $studentItem);
        $this->assertStringNotContainsString('PrivateTaskResultFixture', json_encode($studentPlans));
        $this->assertNoPlanContentInOperationalLogs();
    }

    public function test_stale_plan_writes_cannot_acknowledge_or_change_tasks_or_retire_current_progress(): void
    {
        $plan = $this->published();
        $oldRevision = $plan->revision;
        $items = $plan->items;
        $this->plans->setTaskStatus($items[0], $this->faculty, 'completed', 'First item verified.', $oldRevision);
        $this->assertValidation(fn () => $this->plans->acknowledge($plan, $this->student, $oldRevision), 'plan_revision');
        $this->assertValidation(fn () => $this->plans->setTaskStatus($items[1], $this->faculty, 'cancelled', 'An outdated change.', $oldRevision), 'plan_revision');
        $this->assertValidation(fn () => $this->plans->retire($plan, $this->faculty, 'An outdated retirement.', $oldRevision), 'plan_revision');
        $this->assertSame('published', $plan->fresh()->status);
        $this->assertNull($plan->fresh()->acknowledged_at);
        $this->assertSame('pending', $items[1]->fresh()->status);
    }

    public function test_acknowledgment_cannot_be_repeated_or_submitted_for_a_private_draft(): void
    {
        $plan = $this->draft();
        $this->assertHttpStatus(403, fn () => $this->plans->acknowledge($plan, $this->student, $plan->revision));
        $this->plans->publish($plan, $this->faculty, $plan->revision);
        $this->plans->acknowledge($plan, $this->student, $plan->fresh()->revision);
        $before = $plan->fresh()->getAttributes();
        $this->assertHttpStatus(422, fn () => $this->plans->acknowledge($plan, $this->student, $plan->fresh()->revision));
        $this->assertSame($before, $plan->fresh()->getAttributes());
    }

    public function test_student_and_unrelated_staff_cannot_manage_or_acknowledge_another_students_plan(): void
    {
        $plan = $this->published();
        $otherStudent = User::where('email', 'student2@consulta.ai')->firstOrFail();
        $otherFaculty = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        foreach ([$this->student, $otherStudent, $otherFaculty, $this->admin, $this->guidance] as $actor) {
            $this->assertHttpStatus(403, fn () => $this->plans->createDraft($this->case, $actor, $this->payload()));
            $this->assertHttpStatus(403, fn () => $this->plans->setTaskStatus($plan->items->first(), $actor, 'completed', 'Unauthorized action.', $plan->revision));
            $this->assertHttpStatus(403, fn () => $this->plans->retire($plan, $actor, 'Unauthorized retirement.', $plan->revision));
        }
        foreach ([$otherStudent, $this->faculty, $this->dean, $this->admin] as $actor) {
            $this->assertHttpStatus(403, fn () => $this->plans->acknowledge($plan, $actor, $plan->revision));
        }
        $this->assertSame([], $this->plans->forCase($this->case, $otherStudent));
        $this->assertSame([], $this->plans->forCase($this->case, $otherFaculty));
        $this->assertNull($plan->fresh()->acknowledged_at);
    }

    public function test_an_accepted_limited_referral_does_not_grant_action_plan_access(): void
    {
        $plan = $this->published();
        Referral::create(['referral_number'=>'RF-PLAN-LIMITED','consultation_case_id'=>$this->case->id,
            'referred_by'=>$this->faculty->id,'target_role'=>$this->guidance->role,'target_user_id'=>$this->guidance->id,
            'reason'=>'Private referral fixture','minimum_necessary_summary'=>'Limited context fixture',
            'status'=>'accepted','referred_at'=>now(),'accepted_at'=>now()]);
        $this->assertSame([], $this->plans->forCase($this->case, $this->guidance));
        $this->assertHttpStatus(403, fn () => $this->plans->createDraft($this->case, $this->guidance, $this->payload()));
        $this->assertHttpStatus(403, fn () => $this->plans->setTaskStatus($plan->items->first(), $this->guidance, 'completed', 'Limited context is insufficient.', $plan->revision));
    }

    public function test_reassigned_case_and_inactive_actor_are_rechecked_even_with_old_model_instances(): void
    {
        $plan = $this->draft();
        $otherFaculty = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        ConsultationCase::whereKey($this->case->id)->update(['assigned_user_id'=>$otherFaculty->id]);
        ConsultationRequest::whereKey($this->case->consultation_request_id)->update(['assigned_faculty_id'=>$otherFaculty->id]);
        $this->assertHttpStatus(403, fn () => $this->plans->publish($plan, $this->faculty, $plan->revision));
        User::whereKey($otherFaculty->id)->update(['account_status'=>'inactive']);
        $this->assertHttpStatus(403, fn () => $this->plans->publish($plan, $otherFaculty, $plan->revision));
        $this->assertSame('draft', $plan->fresh()->status);
    }

    public function test_only_one_active_plan_can_exist_and_retirement_preserves_tasks_and_allows_a_new_draft(): void
    {
        $plan = $this->draft();
        $this->assertValidation(fn () => $this->draft());
        $this->plans->publish($plan, $this->faculty, $plan->revision);
        $this->assertValidation(fn () => $this->draft());
        $item = $plan->items->first();
        $this->plans->setTaskStatus($item, $this->faculty, 'completed', 'PrivateTaskResultFixture', $plan->fresh()->revision);
        $completedBefore = $item->fresh()->getAttributes();
        $this->plans->retire($plan, $this->faculty, 'PrivateRetirementReasonFixture', $plan->fresh()->revision);
        $this->assertSame('retired', $plan->fresh()->status);
        $this->assertSame($completedBefore, $item->fresh()->getAttributes());
        $this->assertCount(2, $plan->fresh()->items);
        $studentHistory=$this->plans->forCase($this->case,$this->student);
        $this->assertCount(1,$studentHistory);
        $this->assertSame('retired',$studentHistory[0]['status']);
        $this->assertSame('cancelled',$studentHistory[0]['items'][1]['status']);
        $this->assertArrayNotHasKey('private_reason',$studentHistory[0]);
        $this->assertStringNotContainsString('PrivateRetirementReasonFixture',json_encode($studentHistory));
        $next = $this->draft();
        $this->assertNotSame($plan->id, $next->id);
        $this->assertSame(2, CaseActionPlan::count());
        $this->assertNoPlanContentInOperationalLogs();
    }

    public function test_completion_requires_all_tasks_terminal_and_does_not_close_the_case(): void
    {
        $plan = $this->published();
        $items = $plan->items;
        $this->plans->setTaskStatus($items[0], $this->faculty, 'completed', 'The task was verified.', $plan->revision);
        $this->assertSame('published', $plan->fresh()->status);
        $this->plans->setTaskStatus($items[1], $this->faculty, 'cancelled', 'This task no longer applies.', $plan->fresh()->revision);
        $this->assertSame('completed', $plan->fresh()->status);
        $this->assertSame('open', $this->case->fresh()->case_status);
        $this->assertNull($this->case->fresh()->closed_at);
        $this->assertNotNull($plan->fresh()->completed_at);
        $this->assertHttpStatus(422, fn () => $this->plans->setTaskStatus($items[0], $this->faculty, 'cancelled', 'Do not overwrite completed evidence.', $plan->fresh()->revision));
    }

    public function test_due_dates_use_the_philippine_calendar_and_completed_tasks_are_not_overdue(): void
    {
        $this->assertSame('2026-09-19', SchoolTime::today()->toDateString());
        $plan = $this->published();
        $first = $this->plans->forCase($this->case, $this->faculty)[0]['items'][0];
        $this->assertSame('2026-09-19', $first['due_on']);
        $this->assertTrue($first['is_due_today']);
        $this->assertFalse($first['is_overdue']);
        $this->travelTo(Carbon::parse('2026-09-19 16:00:00', 'UTC'));
        $first = $this->plans->forCase($this->case, $this->faculty)[0]['items'][0];
        $this->assertFalse($first['is_due_today']);
        $this->assertTrue($first['is_overdue']);
        $this->plans->setTaskStatus($plan->items->first(), $this->faculty, 'completed', 'Completed after the due date.', $plan->revision);
        $first = $this->plans->forCase($this->case, $this->faculty)[0]['items'][0];
        $this->assertFalse($first['is_overdue']);
    }

    #[DataProvider('invalidDrafts')]
    public function test_invalid_draft_fields_cannot_create_partial_records(array $changes, string $errorKey): void
    {
        $this->assertValidation(fn () => $this->plans->createDraft($this->case, $this->faculty, array_replace($this->payload(), $changes)), $errorKey);
        $this->assertSame(0, CaseActionPlan::count());
        $this->assertSame(0, CaseActionPlanItem::count());
    }

    public static function invalidDrafts(): array
    {
        return [
            'empty title'=>[['title'=>''], 'title'],
            'no tasks'=>[['items'=>[]], 'items'],
            'empty task'=>[['items'=>[['text'=>'','due_on'=>'2026-09-19']]], 'items.0.text'],
            'local yesterday'=>[['items'=>[['text'=>'Sample task','due_on'=>'2026-09-18']]], 'items.0.due_on'],
            'invalid calendar date'=>[['items'=>[['text'=>'Sample task','due_on'=>'2026-09-31']]], 'items.0.due_on'],
        ];
    }

    public function test_audit_failure_rolls_back_a_new_draft_and_its_tasks(): void
    {
        $this->failAuditWrites();
        try {
            $this->draft();
            $this->fail('The isolated audit failure must abort draft creation.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('plan audit fixture failure', $error->getMessage());
        }
        $this->assertSame(0, CaseActionPlan::count());
        $this->assertSame(0, CaseActionPlanItem::count());
        $this->assertSame(0, CaseEvent::count());
    }

    public function test_audit_failure_rolls_back_task_progress_and_plan_revision(): void
    {
        $plan = $this->published();
        $item = $plan->items->first();
        $planBefore = $plan->getAttributes();
        $itemBefore = $item->getAttributes();
        $eventsBefore = CaseEvent::count();
        $this->failAuditWrites();
        try {
            $this->plans->setTaskStatus($item, $this->faculty, 'completed', 'PrivateTaskResultFixture', $plan->revision);
            $this->fail('The isolated audit failure must abort progress changes.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('plan audit fixture failure', $error->getMessage());
        }
        $this->assertSame($planBefore, $plan->fresh()->getAttributes());
        $this->assertSame($itemBefore, $item->fresh()->getAttributes());
        $this->assertSame($eventsBefore, CaseEvent::count());
    }

    public function test_draft_corrections_keep_task_ids_and_remain_private_until_published(): void
    {
        $plan=$this->draft();
        $ids=$plan->items->pluck('id')->all();
        $data=['title'=>'CorrectedPrivatePlanTitle','items'=>$plan->items->map(fn($item)=>['id'=>$item->id,'text'=>'Corrected private task '.$item->id,'due_on'=>'2026-09-21'])->all()];
        $this->plans->updateDraft($plan,$this->faculty,$data,1);
        $this->assertSame(2,$plan->fresh()->revision);
        $this->assertSame($ids,$plan->fresh()->items->pluck('id')->all());
        $this->assertSame('CorrectedPrivatePlanTitle',$plan->fresh()->title);
        $this->assertSame([],$this->plans->forCase($this->case,$this->student));
        $this->assertSame(0,DB::table('system_notifications')->where('notification_type','action_plan')->count());
        $this->assertValidation(fn()=>$this->plans->updateDraft($plan,$this->faculty,$data,1),'plan_revision');
        $forged=$data;
        $forged['items'][0]['id']=999999;
        $this->assertValidation(fn()=>$this->plans->updateDraft($plan,$this->faculty,$forged,2),'items');
        $missing=$data;
        array_pop($missing['items']);
        $this->assertValidation(fn()=>$this->plans->updateDraft($plan,$this->faculty,$missing,2),'items');
        $this->plans->publish($plan,$this->faculty,2);
        $this->assertSame(3,$plan->fresh()->published_revision);
        $this->assertHttpStatus(422,fn()=>$this->plans->updateDraft($plan,$this->faculty,$data,3));
        $this->assertSame('CorrectedPrivatePlanTitle',$plan->fresh()->title);
        $this->assertStringNotContainsString('CorrectedPrivatePlanTitle',DB::table('case_action_plans')->where('id',$plan->id)->value('title'));
    }

    public function test_completed_published_plan_can_be_acknowledged_after_case_closure(): void
    {
        $plan=$this->published();
        foreach($plan->items as $item) $this->plans->setTaskStatus($item,$this->faculty,'completed','The task outcome was verified.',$plan->fresh()->revision);
        $this->case->update(['case_status'=>'closed','closed_at'=>now()]);
        $this->assertTrue($this->plans->forCase($this->case,$this->student)[0]['can_acknowledge']);
        $this->plans->acknowledge($plan,$this->student,$plan->fresh()->revision);
        $this->assertSame(2,$plan->fresh()->acknowledged_revision);
        $this->assertSame('closed',$this->case->fresh()->case_status);
        $this->assertFalse($this->plans->forCase($this->case,$this->student)[0]['can_acknowledge']);
    }

    public function test_retired_unpublished_draft_remains_hidden_and_published_retirement_preserves_history(): void
    {
        $draft=$this->draft();
        $this->plans->retire($draft,$this->faculty,'PrivateRetirementReasonFixture',1);
        $this->assertSame([],$this->plans->forCase($this->case,$this->student));
        $this->assertSame(2,$draft->fresh()->items()->where('status','cancelled')->count());
        $this->assertSame(0,DB::table('system_notifications')->where('notification_type','action_plan')->count());
        $published=$this->published();
        $this->plans->retire($published,$this->faculty,'PrivateRetirementReasonFixture',$published->revision);
        $this->assertCount(1,$this->plans->forCase($this->case,$this->student));
        $this->assertHttpStatus(422,fn()=>$this->plans->acknowledge($published,$this->student,$published->fresh()->revision));
        $this->assertSame(4,CaseActionPlanItem::count());
        $this->assertNoPlanContentInOperationalLogs();
    }

    public function test_closed_case_rejects_staff_mutations_without_partial_plan_changes(): void
    {
        $plan=$this->draft();
        $before=$plan->fresh()->getAttributes();
        $this->case->update(['case_status'=>'closed','closed_at'=>now()]);
        $this->assertHttpStatus(422,fn()=>$this->plans->publish($plan,$this->faculty,1));
        $this->assertHttpStatus(422,fn()=>$this->plans->retire($plan,$this->faculty,'Closed case change.',1));
        $this->assertHttpStatus(422,fn()=>$this->plans->createDraft($this->case,$this->faculty,$this->payload()));
        $this->assertSame($before,$plan->fresh()->getAttributes());
        $this->assertFalse($this->plans->forCase($this->case,$this->faculty)[0]['can_publish']);
    }

    public function test_generic_plan_notifications_reach_student_and_current_eligible_staff_only(): void
    {
        $plan=$this->plans->createDraft($this->case,$this->dean,$this->payload());
        $this->assertSame(0,DB::table('system_notifications')->where('notification_type','action_plan')->count());
        $this->plans->publish($plan,$this->dean,1);
        $recipients=DB::table('system_notifications')->where('notification_type','action_plan')->pluck('user_id')->sort()->values()->all();
        $expected=collect([$this->student->id,$this->faculty->id])->sort()->values()->all();
        $this->assertSame($expected,$recipients);
        $this->plans->acknowledge($plan,$this->student,2);
        $acks=DB::table('system_notifications')->where('notification_type','action_plan')->where('title','Action plan acknowledged')->pluck('user_id')->sort()->values()->all();
        $this->assertSame(collect([$this->faculty->id,$this->dean->id])->sort()->values()->all(),$acks);
        $this->plans->setTaskStatus($plan->fresh()->items->first(),$this->faculty,'completed','PrivateTaskResultFixture',3);
        $this->assertStringNotContainsString('Private',json_encode(DB::table('system_notifications')->where('notification_type','action_plan')->get()));
        $this->assertNoPlanContentInOperationalLogs();
    }

    public function test_notification_failure_rolls_back_publication_revision_and_audit(): void
    {
        $plan=$this->draft();
        $before=$plan->fresh()->getAttributes();
        $events=CaseEvent::count();
        $audits=AuditLog::count();
        DB::unprepared("CREATE TRIGGER fail_plan_notification BEFORE INSERT ON system_notifications BEGIN SELECT RAISE(ABORT, 'plan notification fixture failure'); END");
        try { $this->plans->publish($plan,$this->faculty,1); $this->fail('Publication must roll back on failed notification.'); }
        catch(QueryException $error) { $this->assertStringContainsString('plan notification fixture failure',$error->getMessage()); }
        $this->assertSame($before,$plan->fresh()->getAttributes());
        $this->assertSame($events,CaseEvent::count());
        $this->assertSame($audits,AuditLog::count());
        $this->assertSame([],$this->plans->forCase($this->case,$this->student));
    }

    public function test_database_enforces_one_unfinished_plan_and_preserves_rows_against_deletion(): void
    {
        $plan=$this->draft();
        try { CaseActionPlan::create(['consultation_case_id'=>$this->case->id,'created_by'=>$this->faculty->id,'title'=>'Second unfinished plan']); $this->fail('Duplicate unfinished plan accepted.'); }
        catch(QueryException $error) { $this->assertSame('23000',$error->errorInfo[0]); }
        foreach([fn()=>$plan->delete(),fn()=>$plan->items->first()->delete()] as $delete) {
            try { $delete(); $this->fail('Plan history was deleted.'); }
            catch(\LogicException $error) { $this->assertStringContainsString('cannot be deleted',$error->getMessage()); }
        }
        foreach(['case_action_plan_items','case_action_plans'] as $table) {
            try { DB::table($table)->delete(); $this->fail('Plan history was deleted through SQL.'); }
            catch(QueryException $error) { $this->assertStringContainsString('cannot be deleted',$error->getMessage()); }
        }
        $this->assertSame(1,CaseActionPlan::count());
        $this->assertSame(2,CaseActionPlanItem::count());
    }

    public function test_draft_edit_rolls_back_all_encrypted_changes_when_audit_fails(): void
    {
        $plan=$this->draft();
        $planBefore=$plan->fresh()->getAttributes();
        $itemsBefore=$plan->items->map->getAttributes()->all();
        $data=['title'=>'Changed draft fixture','items'=>$plan->items->map(fn($item)=>['id'=>$item->id,'text'=>'Changed private task fixture','due_on'=>'2026-09-21'])->all()];
        $this->failAuditWrites();
        try { $this->plans->updateDraft($plan,$this->faculty,$data,1); $this->fail('Draft edit should roll back.'); }
        catch(QueryException $error) { $this->assertStringContainsString('plan audit fixture failure',$error->getMessage()); }
        $this->assertSame($planBefore,$plan->fresh()->getAttributes());
        $this->assertSame($itemsBefore,$plan->fresh()->items->map->getAttributes()->all());
    }

    public function test_guidance_can_manage_only_its_own_support_case_plan(): void
    {
        $request=ConsultationRequest::firstOrFail()->replicate();
        $request->forceFill(['request_number'=>'CR-SUPPORT-PLAN','assigned_faculty_id'=>$this->guidance->id,
            'concern_category_id'=>ConcernCategory::where('category_code','student_welfare')->value('id')])->save();
        $case=ConsultationCase::create(['case_number'=>'CASE-SUPPORT-PLAN','consultation_request_id'=>$request->id,'student_id'=>$this->student->id,
            'assigned_user_id'=>$this->guidance->id,'assigned_role'=>$this->guidance->role,'case_status'=>'open','priority'=>'Normal','opened_at'=>now()]);
        $plan=$this->plans->createDraft($case,$this->guidance,$this->payload());
        $this->plans->publish($plan,$this->guidance,1);
        $this->assertCount(1,$this->plans->forCase($case,$this->student));
        foreach([$this->faculty,$this->dean,$this->admin] as $actor) {
            $this->assertSame([],$this->plans->forCase($case,$actor));
            $this->assertHttpStatus(403,fn()=>$this->plans->setTaskStatus($plan->fresh()->items->first(),$actor,'completed','Unauthorized support access.',2));
        }
    }

    public function test_draft_that_becomes_overdue_requires_correction_before_publication(): void
    {
        $plan=$this->draft();
        $this->travelTo(Carbon::parse('2026-09-19 16:00:00','UTC'));
        $before=$plan->fresh()->getAttributes();
        $this->assertValidation(fn()=>$this->plans->publish($plan,$this->faculty,1),'items');
        $this->assertSame($before,$plan->fresh()->getAttributes());
        $data=['title'=>$plan->title,'items'=>$plan->items->map(fn($item)=>['id'=>$item->id,'text'=>$item->text,'due_on'=>'2026-09-20'])->all()];
        $this->plans->updateDraft($plan,$this->faculty,$data,1);
        $this->plans->publish($plan,$this->faculty,2);
        $this->assertSame('published',$plan->fresh()->status);
        $this->assertSame(3,$plan->fresh()->published_revision);
    }

    public function test_http_flow_shares_only_published_content_and_requires_fresh_tokens(): void
    {
        $this->actingAs($this->faculty)->post(route('workflow.action-plans.store',$this->case),$this->payload())->assertRedirect()->assertSessionHasNoErrors();
        $plan=CaseActionPlan::sole();
        $this->actingAs($this->student)->get(route('student.cases.show',$this->case))->assertOk()->assertDontSee('PrivatePlanTitleFixture')->assertDontSee('PrivateTaskTextFixture');
        $this->actingAs($this->faculty)->get(route('faculty.cases.show',$this->case))->assertOk()->assertSee('PrivatePlanTitleFixture');
        $data=['title'=>'ReviewedPrivatePlanTitle','items'=>$plan->items->map(fn($item)=>['id'=>$item->id,'text'=>$item->text,'due_on'=>$item->due_on->toDateString()])->all()];
        $this->patch(route('workflow.action-plans.update',$plan),$data)->assertSessionHasErrors('plan_revision');
        $this->patch(route('workflow.action-plans.update',$plan),$data+['plan_revision'=>1])->assertSessionHasNoErrors();
        $this->post(route('workflow.action-plans.publish',$plan),['plan_revision'=>1])->assertSessionHasErrors('plan_revision');
        $this->post(route('workflow.action-plans.publish',$plan),['plan_revision'=>2])->assertSessionHasNoErrors();
        $this->actingAs($this->student)->get(route('student.cases.show',$this->case))->assertOk()->assertSee('ReviewedPrivatePlanTitle')->assertSee('PrivateTaskTextFixture one');
        $this->post(route('workflow.action-plans.acknowledge',$plan),[])->assertSessionHasErrors('plan_revision');
        $this->post(route('workflow.action-plans.acknowledge',$plan),['plan_revision'=>3])->assertSessionHasNoErrors();
        $task=$plan->items->first();
        $this->actingAs($this->faculty)->patch(route('workflow.action-plan-items.update',$task),['status'=>'completed','private_result'=>'PrivateStaffPlanResult','plan_revision'=>4])->assertSessionHasNoErrors();
        $this->actingAs($this->student)->get(route('student.cases.show',$this->case))->assertOk()->assertDontSee('PrivateStaffPlanResult')->assertDontSee('name="private_result"',false);
        $this->actingAs($this->faculty)->post(route('workflow.action-plans.retire',$plan),['private_reason'=>'PrivateStaffRetirementReason','plan_revision'=>4])->assertSessionHasErrors('plan_revision');
        $this->post(route('workflow.action-plans.retire',$plan),['private_reason'=>'PrivateStaffRetirementReason','plan_revision'=>5])->assertSessionHasNoErrors();
        $this->actingAs($this->student)->get(route('student.cases.show',$this->case))->assertOk()->assertSee('ReviewedPrivatePlanTitle')->assertDontSee('PrivateStaffRetirementReason');
        $this->assertSame('retired',$plan->fresh()->status);
    }

    public function test_http_guests_students_and_unrelated_staff_cannot_change_plan_records(): void
    {
        $this->post(route('workflow.action-plans.store',$this->case),$this->payload())->assertRedirect(route('login'));
        $plan=$this->published();
        $task=$plan->items->first();
        $otherStudent=User::where('email','student2@consulta.ai')->firstOrFail();
        $otherFaculty=User::where('email','faculty2@consulta.ai')->firstOrFail();
        foreach([$this->student,$otherStudent,$otherFaculty,$this->guidance,$this->admin] as $actor) {
            $this->actingAs($actor)->post(route('workflow.action-plans.store',$this->case),$this->payload())->assertForbidden();
            $this->post(route('workflow.action-plans.publish',$plan),['plan_revision'=>2])->assertForbidden();
            $this->patch(route('workflow.action-plan-items.update',$task),['status'=>'completed','private_result'=>'Unauthorized record change.','plan_revision'=>2])->assertForbidden();
            $this->post(route('workflow.action-plans.retire',$plan),['private_reason'=>'Unauthorized retirement.','plan_revision'=>2])->assertForbidden();
        }
        $this->actingAs($otherStudent)->post(route('workflow.action-plans.acknowledge',$plan),['plan_revision'=>2])->assertForbidden();
        $this->assertSame('published',$plan->fresh()->status);
        $this->assertNull($plan->fresh()->acknowledged_at);
        $this->assertSame('pending',$task->fresh()->status);
    }

    public function test_manual_case_closure_waits_for_draft_or_published_plan_resolution(): void
    {
        $this->case->referrals()->update(['status'=>'resolved','resolved_at'=>now()]);
        $plan=$this->draft();
        $data=['case_status'=>'closed','resolution_summary'=>'Case work is finished.','appointment_revision'=>0,'current_appointment_id'=>0];
        $this->actingAs($this->faculty)->patch(route('workflow.cases.update',$this->case),$data)
            ->assertSessionHasErrors(['case_status'=>'Complete or cancel outstanding action plans before closing this case.']);
        $this->plans->publish($plan,$this->faculty,1);
        $this->patch(route('workflow.cases.update',$this->case),$data)->assertSessionHasErrors('case_status');
        foreach($plan->fresh()->items as $task) $this->plans->setTaskStatus($task,$this->faculty,'completed','Task completion was verified.',$plan->fresh()->revision);
        $this->patch(route('workflow.cases.update',$this->case),$data)->assertSessionHasNoErrors();
        $this->assertSame('closed',$this->case->fresh()->case_status);
        $this->actingAs($this->student)->post(route('workflow.action-plans.acknowledge',$plan),['plan_revision'=>$plan->fresh()->revision])->assertSessionHasNoErrors();
        $this->assertSame(2,$plan->fresh()->acknowledged_revision);
    }

    #[DataProvider('unfinishedPlanStatuses')]
    public function test_student_appointment_cancellation_keeps_unfinished_plan_case_open(string $status): void
    {
        $this->case->referrals()->update(['status'=>'resolved','resolved_at'=>now()]);
        $plan=$status==='published' ? $this->published() : $this->draft();
        $this->case->update(['case_status'=>'appointment_confirmed']);
        $this->case->request->update(['request_status'=>'appointment_confirmed']);
        $appointment=AppointmentSchedule::create(['consultation_case_id'=>$this->case->id,'meeting_number'=>1,'student_id'=>$this->student->id,
            'provider_user_id'=>$this->faculty->id,'proposed_by'=>$this->faculty->id,'scheduled_start'=>now()->addHours(2),
            'scheduled_end'=>now()->addHours(3),'mode'=>'Online','status'=>'confirmed','student_confirmed_at'=>now()]);
        $this->case->update(['current_appointment_id'=>$appointment->id]);
        $this->actingAs($this->student)->post(route('student.appointments.cancel',$appointment),['appointment_revision'=>1,'reason'=>'The meeting is no longer needed.'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled',$appointment->fresh()->status);
        $this->assertSame('in_progress',$this->case->fresh()->case_status);
        $this->assertNull($this->case->fresh()->closed_at);
        $this->assertSame($status,$plan->fresh()->status);
        $this->assertSame(2,$plan->fresh()->items()->where('status','pending')->count());
    }

    public static function unfinishedPlanStatuses(): array { return [['draft'],['published']]; }

    public function test_malformed_create_input_redisplays_safely_with_associative_tasks(): void
    {
        $url=route('faculty.cases.show',$this->case);
        $kept='Keep this task <script id="plan-input-marker">alert(1)</script>';
        $this->actingAs($this->faculty)->from($url)->post(route('workflow.action-plans.store',$this->case),[
            'form_context'=>'action-plan-create','title'=>['bad'=>'Array title'],
            'items'=>[
                'broken'=>['text'=>['bad'=>'Array text'],'due_on'=>['bad'=>'Array date']],
                'retained'=>['text'=>$kept,'due_on'=>'2026-09-20'],
                'scalar'=>'not a task record',
            ],
        ])->assertRedirect($url)->assertSessionHasErrors(['title','items.broken.text','items.broken.due_on']);
        $response=$this->get($url)->assertOk();
        $html=$this->planXPath($response->getContent());
        $this->assertSame(1,$html->query('//*[@id="action-plan-title"]')->length);
        $this->assertSame('',$html->evaluate('string(//*[@id="action-plan-title"]/@value)'));
        $this->assertSame('',$html->evaluate('string(//*[@id="new-plan-task-0"])'));
        $this->assertSame('',$html->evaluate('string(//*[@id="new-plan-due-0"]/@value)'));
        $this->assertSame($kept,$html->evaluate('string(//*[@id="new-plan-task-1"])'));
        $this->assertSame('2026-09-20',$html->evaluate('string(//*[@id="new-plan-due-1"]/@value)'));
        $this->assertSame(0,$html->query('//script[@id="plan-input-marker"]')->length);
        $this->assertSame(0,CaseActionPlan::count());
    }

    public function test_malformed_draft_edit_values_redisplay_without_populating_the_note_form(): void
    {
        $plan=$this->draft();
        $tasks=$plan->items;
        $url=route('faculty.cases.show',$this->case);
        $before=$plan->fresh()->getAttributes();
        $this->actingAs($this->faculty)->from($url)->patch(route('workflow.action-plans.update',$plan),[
            'form_context'=>'action-plan-update-'.$plan->id,'plan_revision'=>1,'title'=>['malformed'],
            'items'=>[
                ['id'=>$tasks[0]->id,'text'=>['malformed'],'due_on'=>['malformed']],
                ['id'=>$tasks[1]->id,'text'=>'Retained draft task correction','due_on'=>'2026-09-21'],
            ],
        ])->assertRedirect($url)->assertSessionHasErrors(['title','items.0.text','items.0.due_on']);
        $html=$this->planXPath($this->get($url)->assertOk()->getContent());
        $this->assertSame('',$html->evaluate('string(//*[@id="plan-title-'.$plan->id.'"]/@value)'));
        $this->assertSame('',$html->evaluate('string(//*[@id="edit-task-'.$tasks[0]->id.'"])'));
        $this->assertSame('',$html->evaluate('string(//*[@id="edit-due-'.$tasks[0]->id.'"]/@value)'));
        $this->assertSame('Retained draft task correction',$html->evaluate('string(//*[@id="edit-task-'.$tasks[1]->id.'"])'));
        $this->assertSame('2026-09-21',$html->evaluate('string(//*[@id="edit-due-'.$tasks[1]->id.'"]/@value)'));
        $this->assertSame('',$html->evaluate('string(//*[@id="note-title"]/@value)'));
        $this->assertSame($before,$plan->fresh()->getAttributes());
    }

    public function test_stale_task_outcome_preserves_selected_cancellation_and_private_result_only_in_its_form(): void
    {
        $plan=$this->published();
        $tasks=$plan->items;
        $this->plans->acknowledge($plan,$this->student,2); // Another tab changed the revision to 3.
        $url=route('faculty.cases.show',$this->case);
        $result='Keep the staff outcome <script id="stale-task-marker">alert(1)</script>';
        $this->actingAs($this->faculty)->from($url)->patch(route('workflow.action-plan-items.update',$tasks[0]),[
            'form_context'=>'action-plan-item-'.$tasks[0]->id,'plan_revision'=>2,'status'=>'cancelled','private_result'=>$result,
        ])->assertRedirect($url)->assertSessionHasErrors('plan_revision');
        $html=$this->planXPath($this->get($url)->assertOk()->getContent());
        $this->assertSame('cancelled',$html->evaluate('string(//*[@id="task-status-'.$tasks[0]->id.'"]/option[@selected]/@value)'));
        $this->assertSame($result,$html->evaluate('string(//*[@id="task-result-'.$tasks[0]->id.'"])'));
        $this->assertSame('',$html->evaluate('string(//*[@id="task-result-'.$tasks[1]->id.'"])'));
        $this->assertSame('',$html->evaluate('string(//*[@id="retire-reason-'.$plan->id.'"])'));
        $this->assertSame('3',$html->evaluate('string(//*[@id="task-result-'.$tasks[0]->id.'"]/ancestor::form/input[@name="plan_revision"]/@value)'));
        $this->assertSame(1,$html->query('//*[@id="task-result-'.$tasks[0]->id.'"]/ancestor::details[@open]')->length);
        $this->assertSame(0,$html->query('//script[@id="stale-task-marker"]')->length);
        $this->assertSame('pending',$tasks[0]->fresh()->status);
        $this->assertNull($tasks[0]->fresh()->private_result);
    }

    public function test_stale_plan_cancellation_preserves_private_reason_with_the_refreshed_revision(): void
    {
        $plan=$this->published();
        $this->plans->acknowledge($plan,$this->student,2);
        $url=route('faculty.cases.show',$this->case);
        $reason='Keep this cancellation reason <script id="stale-cancel-marker">alert(1)</script>';
        $this->actingAs($this->faculty)->from($url)->post(route('workflow.action-plans.retire',$plan),[
            'form_context'=>'action-plan-retire-'.$plan->id,'plan_revision'=>2,'private_reason'=>$reason,
        ])->assertRedirect($url)->assertSessionHasErrors('plan_revision');
        $html=$this->planXPath($this->get($url)->assertOk()->getContent());
        $this->assertSame($reason,$html->evaluate('string(//*[@id="retire-reason-'.$plan->id.'"])'));
        $this->assertSame('3',$html->evaluate('string(//*[@id="retire-reason-'.$plan->id.'"]/ancestor::form/input[@name="plan_revision"]/@value)'));
        $this->assertSame(1,$html->query('//*[@id="retire-reason-'.$plan->id.'"]/ancestor::details[@open]')->length);
        foreach($plan->items as $task) $this->assertSame('',$html->evaluate('string(//*[@id="task-result-'.$task->id.'"])'));
        $this->assertSame(0,$html->query('//script[@id="stale-cancel-marker"]')->length);
        $this->assertSame('published',$plan->fresh()->status);
        $this->assertNull($plan->fresh()->private_reason);
    }

    public function test_array_outcome_and_cancellation_values_do_not_break_error_redisplay(): void
    {
        $plan=$this->published();
        $task=$plan->items->first();
        $url=route('faculty.cases.show',$this->case);
        $this->actingAs($this->faculty)->from($url)->patch(route('workflow.action-plan-items.update',$task),[
            'form_context'=>'action-plan-item-'.$task->id,'plan_revision'=>2,'status'=>['cancelled'],'private_result'=>['bad'=>'array result'],
        ])->assertRedirect($url)->assertSessionHasErrors(['status','private_result']);
        $html=$this->planXPath($this->get($url)->assertOk()->getContent());
        $this->assertSame('',$html->evaluate('string(//*[@id="task-result-'.$task->id.'"])'));
        $this->assertSame(0,$html->query('//*[@id="task-status-'.$task->id.'"]/option[@selected]')->length);
        $this->from($url)->post(route('workflow.action-plans.retire',$plan),[
            'form_context'=>'action-plan-retire-'.$plan->id,'plan_revision'=>2,'private_reason'=>['bad'=>'array reason'],
        ])->assertRedirect($url)->assertSessionHasErrors('private_reason');
        $html=$this->planXPath($this->get($url)->assertOk()->getContent());
        $this->assertSame('',$html->evaluate('string(//*[@id="retire-reason-'.$plan->id.'"])'));
        $this->assertSame(2,$plan->fresh()->revision);
    }

    private function planXPath(string $html): \DOMXPath
    {
        $previous=libxml_use_internal_errors(true);
        try {
            $document=new \DOMDocument();
            $this->assertTrue($document->loadHTML($html));
            return new \DOMXPath($document);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function payload(): array
    {
        return ['title'=>'PrivatePlanTitleFixture', 'items'=>[
            ['text'=>'PrivateTaskTextFixture one', 'due_on'=>'2026-09-19'],
            ['text'=>'PrivateTaskTextFixture two', 'due_on'=>'2026-09-20'],
        ]];
    }

    private function draft(): CaseActionPlan
    {
        return $this->plans->createDraft($this->case, $this->faculty, $this->payload());
    }

    private function published(): CaseActionPlan
    {
        $plan = $this->draft();
        $this->plans->publish($plan, $this->faculty, $plan->revision);
        return $plan->fresh();
    }

    private function assertHttpStatus(int $status, callable $action): void
    {
        try {
            $action();
            $this->fail('The unauthorized or invalid action must be rejected.');
        } catch (HttpException $error) {
            $this->assertSame($status, $error->getStatusCode());
        }
    }

    private function assertValidation(callable $action, ?string $key = null): void
    {
        try {
            $action();
            $this->fail('The invalid or outdated action must be rejected.');
        } catch (ValidationException $error) {
            $this->assertNotEmpty($error->errors());
            if ($key !== null) {
                $this->assertArrayHasKey($key, $error->errors());
            }
        }
    }

    private function assertNoPlanContentInOperationalLogs(): void
    {
        $operational = AuditLog::all()->toJson().CaseEvent::all()->toJson();
        foreach (['PrivatePlanTitleFixture', 'PrivateTaskTextFixture', 'PrivateTaskResultFixture', 'PrivateRetirementReasonFixture'] as $marker) {
            $this->assertStringNotContainsString($marker, $operational);
        }
    }

    private function failAuditWrites(): void
    {
        DB::unprepared("CREATE TRIGGER fail_plan_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'plan audit fixture failure'); END");
    }
}
