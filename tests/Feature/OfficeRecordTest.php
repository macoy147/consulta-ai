<?php

namespace Tests\Feature;

use App\Models\{AuditLog, CaseEvent, ConsultationCase, ConsultationRequest, OfficeCaseRecord, Referral, SystemNotification, User};
use App\Services\OfficeRecordService;
use App\Support\CaseAccess;
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OfficeRecordTest extends TestCase
{
    use RefreshDatabase;
    private User $student;
    private User $faculty;
    private User $dean;
    private User $guidance;
    private User $admin;
    private ConsultationCase $case;
    private OfficeRecordService $records;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-19 16:05:00','UTC')); // Sept 20 in Manila.
        $this->seed(ConsultaDemoSeeder::class);
        foreach (['student','faculty','dean','guidance','admin'] as $role) {
            $this->{$role}=User::where('email',$role.'@consulta.ai')->firstOrFail();
        }
        $this->case=ConsultationCase::where('case_number','CASE-DEMO-001')->firstOrFail();
        $this->approveIntakeFixture($this->case->request);
        $this->records=app(OfficeRecordService::class);
    }

    public function test_private_draft_is_encrypted_and_does_not_create_parent_office_activity_or_notices(): void
    {
        $events=CaseEvent::count(); $notices=SystemNotification::count();
        $record=$this->draft(['student_summary'=>'StudentSummaryMarker','staff_summary'=>'StaffSummaryMarker']);
        $this->assertSame('draft',$record->status);
        $raw=json_encode(DB::table('office_case_records')->first());
        foreach (['OfficeTitleMarker','OfficeDetailsMarker','StudentSummaryMarker','StaffSummaryMarker'] as $marker) $this->assertStringNotContainsString($marker,$raw);
        $this->assertSame('OfficeDetailsMarker',$record->fresh()->private_details);
        $this->assertSame($events,CaseEvent::count());
        $this->assertSame($notices,SystemNotification::count());
        foreach ([$this->student,$this->faculty,$this->admin,$this->guidance] as $viewer) {
            $this->assertSame([],$this->records->forCase($this->case,$viewer)['records']);
        }
        $private=$this->records->forCase($this->case,$this->dean)['records'][0];
        $this->assertSame('OfficeTitleMarker',$private['title']);
        $this->assertTrue($private['can_edit']);
        $this->assertTrue($this->records->hasOutstandingForCase($this->case));
        $this->assertArrayNotHasKey('private_details',$record->toArray());
        $this->assertOperationalPrivacy();
    }

    public function test_dean_publication_shares_only_separately_selected_summaries_and_remains_immutable(): void
    {
        $record=$this->draft(['student_summary'=>'StudentSummaryMarker','staff_summary'=>'StaffSummaryMarker']);
        $published=$this->records->publish($record,$this->dean,1);
        $this->assertSame('completed',$published->status);
        $this->assertSame(2,$published->revision);
        $this->assertNotNull($published->completed_at);
        $this->assertFalse($this->records->hasOutstandingForCase($this->case));
        foreach ([[$this->student,'StudentSummaryMarker'],[$this->faculty,'StaffSummaryMarker']] as [$viewer,$summary]) {
            $row=$this->records->forCase($this->case,$viewer)['records'][0];
            $this->assertSame($summary,$row['summary']);
            $this->assertFalse($row['is_private']);
            foreach (['title','outcome','private_details','private_result','private_reason','recorded_on','revision','can_edit','student_summary','staff_summary'] as $key) {
                $this->assertArrayNotHasKey($key,$row);
            }
        }
        $this->assertHttp(422,fn()=>$this->records->updateDraft($record,$this->dean,$this->payload(),2));
        $this->assertHttp(422,fn()=>$this->records->publish($record,$this->dean,2));
        $this->assertSame(2,SystemNotification::where('notification_type','office_record')->count());
        $this->assertOperationalPrivacy();
    }

    public function test_private_only_publication_and_cancellation_remain_invisible_to_other_audiences(): void
    {
        $record=$this->draft();
        $events=CaseEvent::count();
        $this->records->publish($record,$this->dean,1);
        $this->records->cancel($record,$this->dean,'CancellationReasonMarker',2);
        $this->assertSame($events,CaseEvent::count());
        $this->assertSame(0,SystemNotification::where('notification_type','office_record')->count());
        $this->assertSame([],$this->records->forCase($this->case,$this->student)['records']);
        $this->assertSame([],$this->records->forCase($this->case,$this->faculty)['records']);
        $this->assertOperationalPrivacy();
    }

    public function test_student_only_and_staff_only_publications_do_not_alert_the_other_audience(): void
    {
        $record=$this->draft(['student_summary'=>'StudentSummaryMarker']);
        $this->records->publish($record,$this->dean,1);
        $this->assertSame([],$this->records->forCase($this->case,$this->faculty)['records']);
        $this->assertSame([$this->student->id],SystemNotification::where('notification_type','office_record')->pluck('user_id')->all());
        $record=$this->draft(['staff_summary'=>'StaffSummaryMarker']);
        $this->records->publish($record,$this->dean,1);
        $this->assertCount(1,$this->records->forCase($this->case,$this->student)['records']);
        $this->assertSame([$this->student->id,$this->faculty->id],SystemNotification::where('notification_type','office_record')->orderBy('id')->pluck('user_id')->all());
        $this->assertSame(['student_visible','case_team'],CaseEvent::where('event_type','office_record_published')->orderBy('id')->pluck('visibility_scope')->all());
    }

    public function test_guidance_exact_accepted_referral_supports_private_aftercare_without_full_case_access(): void
    {
        $referral=$this->referral();
        $record=$this->guidanceDraft($referral,['student_summary'=>'StudentSummaryMarker','staff_summary'=>'StaffSummaryMarker']);
        $this->assertFalse(CaseAccess::canViewFull($this->case,$this->guidance));
        $this->records->publish($record,$this->guidance,1);
        $record->refresh();
        $this->assertSame('published',$record->status);
        $this->assertTrue($this->records->hasOutstandingForReferral($referral));
        $row=$this->records->forCase($this->case,$this->guidance)['records'][0];
        $this->assertTrue($row['is_due_today']);
        $this->assertTrue($row['can_complete']);
        $this->records->completeFollowUp($record,$this->guidance,'OfficeResultMarker',2);
        $record->refresh();
        $this->assertSame('completed',$record->status);
        $this->assertSame('OfficeResultMarker',$record->private_result);
        $this->assertFalse($this->records->hasOutstandingForReferral($referral));
        $this->assertSame('OfficeResultMarker',$this->records->forCase($this->case,$this->guidance)['records'][0]['private_result']);
        foreach ([$this->student,$this->faculty] as $viewer) {
            $this->assertStringNotContainsString('OfficeResultMarker',json_encode($this->records->forCase($this->case,$viewer)));
        }
        $this->assertStringNotContainsString('OfficeResultMarker',json_encode(DB::table('office_case_records')->first()));
        $this->assertOperationalPrivacy();
    }

    public function test_completed_record_can_be_cancelled_without_erasing_original_private_result_or_shared_history(): void
    {
        $record=$this->guidanceDraft($this->referral(),['student_summary'=>'StudentSummaryMarker']);
        $this->records->publish($record,$this->guidance,1);
        $this->records->completeFollowUp($record,$this->guidance,'OfficeResultMarker',2);
        $completed=$record->fresh()->completed_at->toIso8601String();
        $this->records->cancel($record,$this->guidance,'CancellationReasonMarker',3);
        $record->refresh();
        $this->assertSame('cancelled',$record->status);
        $this->assertSame('OfficeResultMarker',$record->private_result);
        $this->assertSame('CancellationReasonMarker',$record->private_reason);
        $this->assertSame($completed,$record->completed_at->toIso8601String());
        $shared=$this->records->forCase($this->case,$this->student)['records'][0];
        $this->assertSame('StudentSummaryMarker',$shared['summary']);
        $this->assertSame('cancelled',$shared['status']);
        $this->assertHttp(422,fn()=>$this->records->cancel($record,$this->guidance,'Repeat cancellation',4));
        $this->assertOperationalPrivacy();
    }

    public function test_draft_cancellation_keeps_private_history_and_frees_only_its_context(): void
    {
        $record=$this->draft(['student_summary'=>'StudentSummaryMarker']);
        $this->records->cancel($record,$this->dean,'CancellationReasonMarker',1);
        $this->assertSame([],$this->records->forCase($this->case,$this->student)['records']);
        $this->assertCount(1,$this->records->forCase($this->case,$this->dean)['records']);
        $this->assertTrue($this->records->forCase($this->case,$this->dean)['create']['can_create_owned']);
        $next=$this->draft();
        $this->assertNotSame($record->id,$next->id);
        $this->assertSame(2,OfficeCaseRecord::count());
    }

    public function test_only_current_matching_office_can_write_even_when_another_role_manages_the_case(): void
    {
        $record=$this->draft();
        foreach ([$this->student,$this->faculty,$this->guidance,$this->admin,User::where('email','faculty2@consulta.ai')->firstOrFail()] as $actor) {
            $this->assertHttp(403,fn()=>$this->records->createDraft($this->case,$actor,$this->payload()));
            $this->assertHttp(403,fn()=>$this->records->updateDraft($record,$actor,$this->payload(),1));
            $this->assertHttp(403,fn()=>$this->records->publish($record,$actor,1));
            $this->assertHttp(403,fn()=>$this->records->completeFollowUp($record,$actor,'Unauthorized result',1));
            $this->assertHttp(403,fn()=>$this->records->cancel($record,$actor,'Unauthorized cancellation',1));
        }
    }

    public function test_pending_unclaimed_wrong_role_and_wrong_case_referrals_never_authorize_drafts(): void
    {
        foreach (['pending','resolved','declined'] as $status) {
            $referral=$this->referral(['status'=>$status]);
            $this->assertHttp(403,fn()=>$this->guidanceDraft($referral));
        }
        $referral=$this->referral(['target_user_id'=>null]);
        $this->assertHttp(403,fn()=>$this->guidanceDraft($referral));
        $referral=$this->referral(['target_role'=>User::ROLE_DEAN,'target_user_id'=>$this->dean->id]);
        $this->assertHttp(403,fn()=>$this->guidanceDraft($referral));
        $otherCase=$this->otherCase();
        $referral=$this->referral(['consultation_case_id'=>$otherCase->id]);
        $this->assertHttp(403,fn()=>$this->guidanceDraft($referral));
        $this->assertHttp(403,fn()=>$this->records->createDraft($this->case,$this->dean,$this->payload(['referral_id'=>999999])));
        $this->assertSame(0,OfficeCaseRecord::count());
    }

    public function test_bound_referral_requires_exact_recipient_even_when_dean_has_full_case_management(): void
    {
        $other=$this->newOffice(User::ROLE_DEAN);
        $referral=$this->referral(['target_role'=>User::ROLE_DEAN,'target_user_id'=>$other->id]);
        $this->assertTrue(CaseAccess::canManage($this->case,$this->dean));
        $this->assertHttp(403,fn()=>$this->draft(['referral_id'=>$referral->id]));
        $record=$this->records->createDraft($this->case,$other,$this->payload(['referral_id'=>$referral->id]));
        $this->assertTrue($this->records->forCase($this->case,$this->dean)['records'][0]['is_private']);
        $this->assertFalse($this->records->forCase($this->case,$this->dean)['records'][0]['can_publish']);
        $this->assertHttp(403,fn()=>$this->records->publish($record,$this->dean,1));
    }

    public function test_guidance_owner_can_author_without_referral_and_dean_cannot_view_private_support_record(): void
    {
        $this->case->update(['assigned_role'=>User::ROLE_GUIDANCE_SAO,'assigned_user_id'=>$this->guidance->id]);
        $data=$this->payload(['record_type'=>'guidance_intervention','outcome'=>'support_provided']);
        $record=$this->records->createDraft($this->case,$this->guidance,$data);
        $this->records->publish($record,$this->guidance,1);
        $this->assertSame('completed',$record->fresh()->status);
        $this->assertSame([],$this->records->forCase($this->case,$this->dean)['records']);
        $this->assertSame([],$this->records->forCase($this->case,$this->faculty)['records']);
    }

    public function test_role_status_deletion_and_assignment_changes_revoke_stale_actor_permissions(): void
    {
        $record=$this->draft();
        $this->dean->update(['role'=>User::ROLE_FACULTY]);
        $this->assertHttp(403,fn()=>$this->records->publish($record,$this->dean,1));
        $this->dean->update(['role'=>User::ROLE_DEAN,'account_status'=>'inactive']);
        $this->assertHttp(403,fn()=>$this->records->publish($record,$this->dean,1));
        $this->assertSame(['records'=>[],'create'=>null],$this->records->forCase($this->case,$this->dean));
        $this->dean->update(['account_status'=>'active']);
        $this->case->update(['assigned_role'=>User::ROLE_GUIDANCE_SAO,'assigned_user_id'=>$this->guidance->id]);
        $this->assertHttp(403,fn()=>$this->records->publish($record,$this->dean,1));
        $this->assertSame([],$this->records->forCase($this->case,$this->dean)['records']);
        $this->dean->delete();
        $this->assertHttp(403,fn()=>$this->records->publish($record,$this->dean,1));
    }

    public function test_referral_reassignment_revokes_private_access_and_terminal_history_is_read_only(): void
    {
        $referral=$this->referral();
        $record=$this->guidanceDraft($referral);
        $other=$this->newOffice(User::ROLE_GUIDANCE_SAO);
        $referral->update(['target_user_id'=>$other->id]);
        $this->assertHttp(403,fn()=>$this->records->publish($record,$this->guidance,1));
        $this->assertSame([],$this->records->forCase($this->case,$this->guidance)['records']);
        $referral->update(['target_user_id'=>$this->guidance->id,'status'=>'resolved']);
        $history=$this->records->forCase($this->case,$this->guidance)['records'][0];
        $this->assertSame('OfficeDetailsMarker',$history['private_details']);
        $this->assertFalse($history['can_publish']);
        $this->assertHttp(403,fn()=>$this->records->publish($record,$this->guidance,1));
    }

    public function test_shared_feedback_follows_exact_referrer_and_not_another_referral_participant(): void
    {
        $other=$this->newOffice(User::ROLE_DEAN);
        $referral=$this->referral(['referred_by'=>$other->id]);
        $record=$this->guidanceDraft($referral,['staff_summary'=>'StaffSummaryMarker']);
        $this->referral(['target_role'=>User::ROLE_DEAN,'target_user_id'=>$this->dean->id]);
        $this->records->publish($record,$this->guidance,1);
        $this->assertCount(1,$this->records->forCase($this->case,$other)['records']);
        $this->assertCount(1,$this->records->forCase($this->case,$this->faculty)['records']);
        $this->assertSame([],$this->records->forCase($this->case,$this->dean)['records']);
        $notice=SystemNotification::where('notification_type','office_record')->where('user_id',$other->id)->firstOrFail();
        $this->assertSame($referral->id,$notice->referral_id);
        $this->assertTrue(SystemNotification::visibleTo($other)->whereKey($notice->id)->exists());
        $referral->update(['referred_by'=>$this->faculty->id]);
        $this->assertSame([],$this->records->forCase($this->case,$other)['records']);
        $this->assertFalse(SystemNotification::visibleTo($other)->whereKey($notice->id)->exists());
    }

    public function test_stale_revision_rejects_every_mutation_without_changing_published_content(): void
    {
        $record=$this->guidanceDraft($this->referral());
        $this->records->updateDraft($record,$this->guidance,$this->payload(['record_type'=>'guidance_intervention','outcome'=>'follow_up_planned','follow_up_on'=>'2026-09-20']),1);
        $this->assertValidation(fn()=>$this->records->updateDraft($record,$this->guidance,$this->payload(),1),'record_revision');
        $this->assertValidation(fn()=>$this->records->publish($record,$this->guidance,1),'record_revision');
        $this->records->publish($record,$this->guidance,2);
        $this->assertValidation(fn()=>$this->records->completeFollowUp($record,$this->guidance,'OfficeResultMarker',2),'record_revision');
        $this->assertValidation(fn()=>$this->records->cancel($record,$this->guidance,'CancellationReasonMarker',2),'record_revision');
        $this->assertSame(3,$record->fresh()->revision);
        $this->assertSame('published',$record->fresh()->status);
    }

    public function test_edit_preserves_absent_referral_context_and_rejects_attempted_type_or_context_changes(): void
    {
        $referral=$this->referral();
        $record=$this->guidanceDraft($referral);
        $data=$this->payload(['record_type'=>'guidance_intervention','outcome'=>'follow_up_planned','follow_up_on'=>'2026-09-20','title'=>'Edited title']);
        $this->records->updateDraft($record,$this->guidance,$data,1);
        $this->assertSame($referral->id,$record->fresh()->referral_id);
        $this->assertSame('Edited title',$record->fresh()->title);
        $this->assertValidation(fn()=>$this->records->updateDraft($record,$this->guidance,$data+['referral_id'=>''],2),'record_type');
        $this->assertValidation(fn()=>$this->records->updateDraft($record,$this->guidance,$this->payload(),2),'record_type');
    }

    public function test_context_specific_unfinished_records_are_unique_in_service_and_database(): void
    {
        $record=$this->draft();
        $this->assertValidation(fn()=>$this->draft(),'title');
        $referral=$this->referral(['target_role'=>User::ROLE_DEAN,'target_user_id'=>$this->dean->id]);
        $bound=$this->draft(['referral_id'=>$referral->id]);
        $this->assertNotSame($record->id,$bound->id);
        $this->assertNull($this->records->forCase($this->case,$this->dean)['create']);
        $attrs=$record->getAttributes(); unset($attrs['id']);
        try { DB::table('office_case_records')->insert($attrs); $this->fail('Duplicate unfinished record must be rejected.'); }
        catch (QueryException) { $this->assertSame(2,OfficeCaseRecord::count()); }
        $this->records->publish($record,$this->dean,1);
        $create=$this->records->forCase($this->case,$this->dean)['create'];
        $this->assertTrue($create['can_create_owned']);
        $this->assertSame([],$create['referrals']);
    }

    public function test_follow_up_dates_use_philippine_today_and_overdue_drafts_cannot_be_published(): void
    {
        $record=$this->guidanceDraft($this->referral());
        $this->travelTo(Carbon::parse('2026-09-20 16:05:00','UTC'));
        $this->assertValidation(fn()=>$this->records->publish($record,$this->guidance,1),'follow_up_on');
        $this->assertSame('draft',$record->fresh()->status);
        $this->records->updateDraft($record,$this->guidance,$this->payload(['record_type'=>'guidance_intervention','outcome'=>'follow_up_planned','follow_up_on'=>'2026-09-21']),1);
        $this->records->publish($record,$this->guidance,2);
        $this->travelTo(Carbon::parse('2026-09-21 16:05:00','UTC'));
        $row=$this->records->forCase($this->case,$this->guidance)['records'][0];
        $this->assertTrue($row['is_overdue']);
        $this->assertFalse($row['is_due_today']);
        $this->records->completeFollowUp($record,$this->guidance,'OfficeResultMarker',3);
        $this->assertFalse($this->records->forCase($this->case,$this->guidance)['records'][0]['is_overdue']);
    }

    #[DataProvider('invalidDrafts')]
    public function test_draft_validation_rejects_invalid_office_fields(array $changes, string $field): void
    {
        $this->assertValidation(fn()=>$this->draft($changes),$field);
        $this->assertSame(0,OfficeCaseRecord::count());
    }
    public static function invalidDrafts(): array
    {
        return [
            [['title'=>['array']],'title'],
            [['private_details'=>'    '],'private_details'],
            [['recorded_on'=>'2026-09-21'],'recorded_on'],
            [['recorded_on'=>'2026-02-30'],'recorded_on'],
            [['outcome'=>'support_provided'],'outcome'],
            [['follow_up_on'=>'2026-09-20'],'follow_up_on'],
            [['student_summary'=>'x'],'student_summary'],
            [['staff_summary'=>str_repeat('x',2001)],'staff_summary'],
            [['record_type'=>'guidance_intervention','outcome'=>'follow_up_planned'],'follow_up_on'],
            [['record_type'=>'guidance_intervention','outcome'=>'follow_up_planned','follow_up_on'=>'2026-09-19'],'follow_up_on'],
        ];
    }

    public function test_closed_case_retains_readable_history_but_disallows_office_mutations(): void
    {
        $record=$this->draft(['student_summary'=>'StudentSummaryMarker']);
        $this->records->publish($record,$this->dean,1);
        $this->case->update(['case_status'=>'closed','closed_at'=>now()]);
        $this->assertHttp(422,fn()=>$this->records->cancel($record,$this->dean,'CancellationReasonMarker',2));
        $this->assertHttp(422,fn()=>$this->draft());
        $this->assertCount(1,$this->records->forCase($this->case,$this->student)['records']);
        $view=$this->records->forCase($this->case,$this->dean);
        $this->assertNull($view['create']);
        $this->assertFalse($view['records'][0]['can_cancel']);
    }

    #[DataProvider('auditActions')]
    public function test_audit_failure_rolls_back_each_office_mutation(string $action): void
    {
        $record=$action==='created' ? null : $this->guidanceDraft($this->referral(),['student_summary'=>'StudentSummaryMarker']);
        if (in_array($action,['completed','cancelled'],true)) $this->records->publish($record,$this->guidance,1);
        $before=$record?->fresh()->getAttributes();
        $count=OfficeCaseRecord::count(); $events=CaseEvent::count(); $notices=SystemNotification::count();
        DB::unprepared("CREATE TRIGGER fail_office_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'office audit fixture failure'); END");
        try {
            match ($action) {
                'created'=>$this->draft(),
                'updated'=>$this->records->updateDraft($record,$this->guidance,$this->payload(['record_type'=>'guidance_intervention','outcome'=>'follow_up_planned','follow_up_on'=>'2026-09-20']),1),
                'published'=>$this->records->publish($record,$this->guidance,1),
                'completed'=>$this->records->completeFollowUp($record,$this->guidance,'OfficeResultMarker',2),
                'cancelled'=>$this->records->cancel($record,$this->guidance,'CancellationReasonMarker',2),
            };
            $this->fail('The transaction must fail when audit persistence fails.');
        } catch (QueryException) {
            $this->assertSame($count,OfficeCaseRecord::count());
            $this->assertSame($before,$record?->fresh()->getAttributes());
            $this->assertSame($events,CaseEvent::count());
            $this->assertSame($notices,SystemNotification::count());
        }
    }
    public static function auditActions(): array { return array_map(fn($action)=>[$action],['created','updated','published','completed','cancelled']); }

    public function test_notice_failure_rolls_back_publication_event_and_audit(): void
    {
        $record=$this->draft(['student_summary'=>'StudentSummaryMarker']);
        $audit=AuditLog::count(); $events=CaseEvent::count();
        DB::unprepared("CREATE TRIGGER fail_office_notice BEFORE INSERT ON system_notifications BEGIN SELECT RAISE(ABORT, 'office notice fixture failure'); END");
        try { $this->records->publish($record,$this->dean,1); $this->fail('Publication must roll back.'); }
        catch (QueryException) {
            $this->assertSame('draft',$record->fresh()->status);
            $this->assertNull($record->fresh()->published_at);
            $this->assertSame($audit,AuditLog::count());
            $this->assertSame($events,CaseEvent::count());
        }
    }

    public function test_record_history_rejects_model_delete_query_delete_and_replace(): void
    {
        $record=$this->draft();
        try { $record->delete(); $this->fail('Model deletion must fail.'); }
        catch (\LogicException) { $this->assertTrue($record->fresh()->exists); }
        try { DB::table('office_case_records')->where('id',$record->id)->delete(); $this->fail('SQL deletion must fail.'); }
        catch (QueryException) { $this->assertSame(1,OfficeCaseRecord::count()); }
        try { DB::table('office_case_records')->insertOrIgnore($record->getAttributes()); $this->fail('Replacement insert must fail.'); }
        catch (QueryException) { $this->assertSame('OfficeTitleMarker',$record->fresh()->title); }
    }

    public function test_sql_replace_cannot_erase_history_through_the_unique_unfinished_context(): void
    {
        $record=$this->draft();
        $attributes=$record->getAttributes();
        unset($attributes['id']);
        $columns=implode(',',array_keys($attributes));
        $bindings=implode(',',array_fill(0,count($attributes),'?'));
        try {
            DB::insert('INSERT OR REPLACE INTO office_case_records ('.$columns.') VALUES ('.$bindings.')',array_values($attributes));
            $this->fail('Replacement by unfinished context must fail even without an explicit id.');
        } catch (QueryException) {
            $this->assertSame(1,OfficeCaseRecord::count());
            $this->assertSame('OfficeTitleMarker',$record->fresh()->title);
        }
        $this->records->publish($record,$this->dean,1);
        $next=$this->draft();
        try {
            DB::update("UPDATE OR REPLACE office_case_records SET status='draft' WHERE id=?",[$record->id]);
            $this->fail('Replacement by updating a completed record onto an occupied context must fail.');
        } catch (QueryException) {
            $this->assertSame(2,OfficeCaseRecord::count());
            $this->assertSame('completed',$record->fresh()->status);
            $this->assertSame('draft',$next->fresh()->status);
        }
        try {
            DB::update('UPDATE OR REPLACE office_case_records SET id=? WHERE id=?',[$record->id,$next->id]);
            $this->fail('The immutable record identity must not replace existing history.');
        } catch (QueryException) {
            $this->assertSame(2,OfficeCaseRecord::count());
        }
    }

    public function test_http_mutations_require_revision_and_reject_array_private_results_without_server_error(): void
    {
        $record=$this->guidanceDraft($this->referral());
        $url=route('guidance.cases.show',$this->case);
        $this->actingAs($this->guidance)->from($url)->post(route('workflow.office-records.publish',$record),[])
            ->assertRedirect($url)->assertSessionHasErrors('record_revision');
        $this->records->publish($record,$this->guidance,1);
        $this->from($url)->post(route('workflow.office-records.complete',$record),[
            'record_revision'=>2,'private_result'=>['bad'],'form_context'=>'office-record-complete-'.$record->id,
        ])->assertRedirect($url)->assertSessionHasErrors('private_result');
        $this->get($url)->assertOk();
        $this->from($url)->post(route('workflow.office-records.cancel',$record),[
            'record_revision'=>2,'private_reason'=>['bad'],'form_context'=>'office-record-cancel-'.$record->id,
        ])->assertRedirect($url)->assertSessionHasErrors('private_reason');
        $this->get($url)->assertOk();
        $this->assertSame('published',$record->fresh()->status);
    }

    private function payload(array $changes=[]): array
    {
        return array_replace(['record_type'=>'dean_decision','title'=>'OfficeTitleMarker','outcome'=>'approved',
            'recorded_on'=>'2026-09-20','private_details'=>'OfficeDetailsMarker'],$changes);
    }
    private function draft(array $changes=[]): OfficeCaseRecord { return $this->records->createDraft($this->case,$this->dean,$this->payload($changes)); }
    private function guidanceDraft(Referral $referral,array $changes=[]): OfficeCaseRecord
    {
        return $this->records->createDraft($this->case,$this->guidance,$this->payload(array_replace([
            'record_type'=>'guidance_intervention','outcome'=>'follow_up_planned','follow_up_on'=>'2026-09-20','referral_id'=>$referral->id,
        ],$changes)));
    }
    private function referral(array $changes=[]): Referral
    {
        return Referral::create(array_replace(['referral_number'=>'OFFICE-REF-'.(Referral::count()+1),
            'consultation_case_id'=>$this->case->id,'referred_by'=>$this->faculty->id,
            'target_role'=>User::ROLE_GUIDANCE_SAO,'target_user_id'=>$this->guidance->id,
            'target_office'=>'Guidance','reason'=>'Referral fixture','minimum_necessary_summary'=>'Limited referral summary.',
            'status'=>'accepted','referred_at'=>now()],$changes));
    }
    private function newOffice(string $role): User
    {
        return User::factory()->create(['role'=>$role,'account_status'=>'active','department_name'=>'Another department']);
    }
    private function otherCase(): ConsultationCase
    {
        $request=$this->case->request->replicate(); $request->request_number='REQ-OFFICE-OTHER'; $request->save();
        $case=$this->case->replicate(); $case->consultation_request_id=$request->id; $case->case_number='CASE-OFFICE-OTHER'; $case->save();
        return $case;
    }
    private function assertHttp(int $status,callable $action): void
    {
        try { $action(); $this->fail('Unauthorized or invalid operation must fail.'); }
        catch (HttpException $error) { $this->assertSame($status,$error->getStatusCode()); }
    }
    private function assertValidation(callable $action,string $field): void
    {
        try { $action(); $this->fail('Invalid or stale data must fail.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey($field,$error->errors()); }
    }
    private function assertOperationalPrivacy(): void
    {
        $logs=AuditLog::all()->toJson().CaseEvent::all()->toJson().SystemNotification::all()->toJson();
        foreach (['OfficeTitleMarker','OfficeDetailsMarker','StudentSummaryMarker','StaffSummaryMarker','OfficeResultMarker','CancellationReasonMarker'] as $marker) {
            $this->assertStringNotContainsString($marker,$logs);
        }
    }
}
