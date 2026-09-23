<?php

use App\Models\{ConsultationCase, ConsultationRequest, ClassOffering, FacultyAvailability, User};
use App\Services\{AuditService, CaseLifecycleService, SmartSchedulingService, ActionPlanService, OfficeRecordService};
use App\Support\SchoolTime;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class RecordGuardsTest extends TestCase
{
    use RefreshDatabase { migrateDatabases as private migrateBaseDatabases; }

    protected function beforeRefreshingDatabase(): void
    {
        if (!getenv('MYSQL_COMPAT_FIXTURE_MANIFEST') || DB::getDriverName() !== 'mysql'
            || !preg_match('/^consulta_test_20260921_[a-f0-9]{12}$/D', DB::connection()->getDatabaseName())) {
            throw new RuntimeException('Run only through the guarded native database fixture runner.');
        }
    }

    protected function migrateDatabases()
    {
        $this->migrateBaseDatabases();
        // Fixture-only fault injection; DDL runs before test transactions start.
        DB::unprepared("CREATE TRIGGER compatibility_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN
            IF @consulta_reject_audit = 1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Compatibility audit failure'; END IF;
        END");
        foreach (['case_events'=>'event','system_notifications'=>'notice'] as $table=>$suffix) {
            DB::unprepared("CREATE TRIGGER compatibility_{$suffix}_failure BEFORE INSERT ON {$table} FOR EACH ROW BEGIN
                IF @consulta_reject_{$suffix} = 1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Compatibility insert failure'; END IF;
            END");
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('SET @consulta_reject_audit = 0, @consulta_reject_event = 0, @consulta_reject_notice = 0');
        $this->seed(ConsultaDemoSeeder::class);
    }

    private function blocked(callable $operation, string $table): void
    {
        $before=DB::table($table)->orderBy('id')->get()->toJson();
        try { $operation(); $this->fail('A protected change succeeded.'); }
        catch (QueryException $error) {
            // Reject syntax errors as evidence: must be a guard signal or unique-key violation.
            $this->assertContains((int)($error->errorInfo[1] ?? 0), [1644,1062]);
        }
        $this->assertSame($before,DB::table($table)->orderBy('id')->get()->toJson());
    }

    private function replace(string $table, array $attributes): void
    {
        $columns=implode(',',array_map(fn($column)=>'`'.$column.'`',array_keys($attributes)));
        DB::statement('REPLACE INTO `'.$table.'` ('.$columns.') VALUES ('.implode(',',array_fill(0,count($attributes),'?')).')',array_values($attributes));
    }

    private function plan(array $changes=[]): array
    {
        return array_replace(['consultation_case_id'=>ConsultationCase::where('case_number','CASE-DEMO-001')->value('id'),
            'created_by'=>User::where('role','faculty')->value('id'),'title'=>'Fictional plan','status'=>'draft'],$changes);
    }

    public function test_fresh_schema_retains_core_tables_foreign_keys_and_thirteen_history_guards(): void
    {
        foreach (['users','student_profiles','staff_profiles','subjects','academic_terms','concern_categories','faculty_assignments',
            'class_offerings','study_loads','study_load_items','consultation_requests','availability_slots','consultation_cases',
            'routing_decisions','ai_assessments','appointments','referrals','case_notes'] as $table) $this->assertTrue(Schema::hasTable($table));
        $this->assertCount(31,Schema::getTableListing());
        $this->assertTrue(Schema::hasTable('class_offering_meetings'));
        $this->assertTrue(Schema::hasTable('student_adviser_assignments'));
        $this->assertTrue(Schema::hasTable('request_clarifications'));
        $this->assertTrue(Schema::hasTable('scheduling_policies'));
        $this->assertSame(13,DB::table('information_schema.TRIGGERS')->whereRaw('TRIGGER_SCHEMA=DATABASE()')->where('TRIGGER_NAME','not like','compatibility_%')->count());
        $this->assertGreaterThan(0,DB::table('information_schema.REFERENTIAL_CONSTRAINTS')->whereRaw('CONSTRAINT_SCHEMA=DATABASE()')
            ->where('TABLE_NAME','office_case_records')->where('DELETE_RULE','RESTRICT')->count());
    }

    private function office(array $changes=[]): array
    {
        return array_replace(['consultation_case_id'=>ConsultationCase::where('case_number','CASE-DEMO-001')->value('id'),
            'created_by'=>User::where('role','dean')->value('id'),'referral_id'=>null,'record_type'=>'dean_decision',
            'status'=>'draft','title'=>'Fictional office record','outcome'=>'approved','recorded_on'=>'2026-09-21'],$changes);
    }

    public function test_audit_rows_reject_bulk_change_delete_replace_and_duplicate_key_update(): void
    {
        $log=app(AuditService::class)->log('account.login_failed');
        $row=(array)DB::table('audit_logs')->where('id',$log->id)->first();
        $this->blocked(fn()=>DB::table('audit_logs')->update(['action'=>'account.logged_out']),'audit_logs');
        $this->blocked(fn()=>DB::table('audit_logs')->delete(),'audit_logs');
        $this->blocked(fn()=>$this->replace('audit_logs',array_replace($row,['action'=>'account.logged_out'])),'audit_logs');
        $this->blocked(fn()=>DB::statement("INSERT INTO audit_logs (id,category,action,facts,occurred_at)
            VALUES (?, 'account','account.login_failed','{}','2026-09-21 00:00:00') ON DUPLICATE KEY UPDATE action='account.logged_out'",[$log->id]),'audit_logs');
        $this->assertNotSame($log->id,app(AuditService::class)->log('account.logged_out')->id);
    }

    public function test_action_plan_uniqueness_releases_only_terminal_rows_and_replace_cannot_erase_history(): void
    {
        $attrs=$this->plan(); $id=DB::table('case_action_plans')->insertGetId($attrs);
        $this->blocked(fn()=>DB::table('case_action_plans')->insert($this->plan(['status'=>'published'])),'case_action_plans');
        $this->blocked(fn()=>$this->replace('case_action_plans',$attrs),'case_action_plans');
        $this->blocked(fn()=>$this->replace('case_action_plans',$this->plan(['id'=>$id,'status'=>'completed'])),'case_action_plans');
        $this->blocked(fn()=>DB::table('case_action_plans')->where('id',$id)->delete(),'case_action_plans');
        DB::table('case_action_plans')->where('id',$id)->update(['status'=>'published']);
        DB::table('case_action_plans')->where('id',$id)->update(['status'=>'completed']);
        $next=DB::table('case_action_plans')->insertGetId($attrs);
        $this->blocked(fn()=>DB::table('case_action_plans')->where('id',$id)->update(['status'=>'draft']),'case_action_plans');
        $this->assertNotSame($id,$next);
        $this->assertNull(DB::table('case_action_plans')->where('id',$id)->value('unfinished_case_key'));
    }

    public function test_plan_item_history_survives_sql_delete_and_primary_key_replace(): void
    {
        $plan=DB::table('case_action_plans')->insertGetId($this->plan());
        $attrs=['case_action_plan_id'=>$plan,'sort_order'=>1,'text'=>'Fictional task','due_on'=>'2026-09-22','status'=>'pending'];
        $id=DB::table('case_action_plan_items')->insertGetId($attrs);
        $this->blocked(fn()=>DB::table('case_action_plan_items')->where('id',$id)->delete(),'case_action_plan_items');
        $this->blocked(fn()=>$this->replace('case_action_plan_items',['id'=>$id,...$attrs]),'case_action_plan_items');
        DB::table('case_action_plan_items')->where('id',$id)->update(['status'=>'completed']);
        $this->assertSame('completed',DB::table('case_action_plan_items')->where('id',$id)->value('status'));
    }

    public function test_office_history_and_nullable_context_have_database_level_guards(): void
    {
        $attrs=$this->office(); $id=DB::table('office_case_records')->insertGetId($attrs);
        $this->blocked(fn()=>DB::table('office_case_records')->insert($attrs),'office_case_records');
        $this->blocked(fn()=>$this->replace('office_case_records',$attrs),'office_case_records');
        $this->blocked(fn()=>$this->replace('office_case_records',['id'=>$id,...$attrs]),'office_case_records');
        $this->blocked(fn()=>DB::table('office_case_records')->where('id',$id)->delete(),'office_case_records');
        foreach (['id'=>$id+1000,'consultation_case_id'=>$id+1000,'referral_id'=>1,'record_type'=>'guidance_intervention',
            'created_by'=>User::where('role','faculty')->value('id')] as $field=>$value) {
            $this->blocked(fn()=>DB::table('office_case_records')->where('id',$id)->update([$field=>$value]),'office_case_records');
        }
        $this->blocked(fn()=>DB::table('office_case_records')->where('id',$id)->update(['record_type'=>'DEAN_DECISION']),'office_case_records');
        DB::table('office_case_records')->where('id',$id)->update(['status'=>'published']);
        DB::table('office_case_records')->where('id',$id)->update(['status'=>'completed']);
        $next=DB::table('office_case_records')->insertGetId($attrs);
        $this->blocked(fn()=>DB::table('office_case_records')->where('id',$id)->update(['status'=>'draft']),'office_case_records');
        $this->assertNotSame($id,$next);
        $this->assertNull(DB::table('office_case_records')->where('id',$id)->value('unfinished_referral_key'));
    }

    public function test_a_database_audit_failure_rolls_back_profile_and_notification_changes(): void
    {
        $user=User::where('role','student')->firstOrFail(); $old=$user->name;
        $notices=DB::table('system_notifications')->count(); $audits=DB::table('audit_logs')->count();
        DB::statement('SET @consulta_reject_audit = 1');
        $this->actingAs($user)->put(route('profile.update'),['name'=>'Changed fictional name'])->assertStatus(500);
        DB::statement('SET @consulta_reject_audit = 0');
        $this->assertSame($old,$user->fresh()->name);
        $this->assertSame($notices,DB::table('system_notifications')->count());
        $this->assertSame($audits,DB::table('audit_logs')->count());
    }

    public function test_historical_timestamps_survive_unrelated_updates_on_legacy_mariadb_defaults(): void
    {
        $case=ConsultationCase::where('case_number','CASE-DEMO-001')->firstOrFail();
        $faculty=User::where('email','faculty@consulta.ai')->firstOrFail();
        $old='2026-09-01 01:02:03';
        foreach (['consultation_cases'=>[$case->id,'opened_at',['priority'=>'High']],
            'consultation_requests'=>[$case->consultation_request_id,'submitted_at',['concern_title'=>'Revised fictional concern']]] as $table=>[$id,$column,$changes]) {
            DB::table($table)->where('id',$id)->update([$column=>$old]);
            DB::table($table)->where('id',$id)->update($changes);
            $this->assertSame($old,DB::table($table)->where('id',$id)->value($column));
        }
        $referral=DB::table('referrals')->insertGetId(['referral_number'=>'RF-TIMESTAMP-FIXTURE','consultation_case_id'=>$case->id,
            'referred_by'=>$faculty->id,'target_role'=>'dean','reason'=>'Fictional reason','minimum_necessary_summary'=>'Fictional summary','status'=>'pending','referred_at'=>$old]);
        DB::table('referrals')->where('id',$referral)->update(['status'=>'accepted']);
        $this->assertSame($old,DB::table('referrals')->where('id',$referral)->value('referred_at'));
        $event=DB::table('case_events')->insertGetId(['consultation_case_id'=>$case->id,'actor_user_id'=>$faculty->id,'event_type'=>'fixture_event','label'=>'Fictional event','occurred_at'=>$old]);
        DB::table('case_events')->where('id',$event)->update(['label'=>'Revised fictional label']);
        $this->assertSame($old,DB::table('case_events')->where('id',$event)->value('occurred_at'));
        $notice=DB::table('system_notifications')->insertGetId(['user_id'=>$faculty->id,'recipient_role'=>'faculty','delivery_key'=>'timestamp-fixture',
            'notification_type'=>'fixture','title'=>'Fictional notice','message'=>'Fictional message','delivered_at'=>$old]);
        DB::table('system_notifications')->where('id',$notice)->update(['is_read'=>true,'read_at'=>now()]);
        $this->assertSame($old,DB::table('system_notifications')->where('id',$notice)->value('delivered_at'));
        $this->assertSame(0,DB::table('information_schema.COLUMNS')->whereRaw('TABLE_SCHEMA=DATABASE()')
            ->whereIn('COLUMN_NAME',['opened_at','submitted_at','referred_at','occurred_at','delivered_at'])->where('EXTRA','like','%on update%')->count());
    }

    private function snapshot(): string
    {
        $rows=[];
        foreach (['appointments','consultation_requests','consultation_cases','case_events','system_notifications','audit_logs',
            'case_action_plans','case_action_plan_items','office_case_records','request_clarifications'] as $table) $rows[$table]=DB::table($table)->orderBy('id')->get()->all();
        return hash('sha256',serialize($rows));
    }

    private function failsAtomically(string $fault, callable $operation): void
    {
        $before=$this->snapshot(); DB::statement('SET @consulta_reject_'.$fault.' = 1');
        try { $operation(); $this->fail('Database fault was not propagated.'); }
        catch (QueryException $error) { $this->assertSame(1644,(int)($error->errorInfo[1] ?? 0)); }
        finally { DB::statement('SET @consulta_reject_'.$fault.' = 0'); }
        $this->assertSame($before,$this->snapshot());
    }

    public function test_clarification_transitions_roll_back_real_event_audit_and_notice_failures(): void
    {
        $request=ConsultationRequest::where('request_number','CR-DEMO-001')->firstOrFail();
        $service=app(\App\Services\ClarificationService::class);
        $ask=fn()=>$service->ask($request,$request->faculty,[
            'text'=>'Which fictional requirement needs more explanation?','expected_clarification_id'=>0,'revision'=>0]);
        foreach (['event','audit','notice'] as $fault) $this->failsAtomically($fault,$ask);
        $round=$ask();
        foreach (['event','audit','notice'] as $fault) {
            $this->failsAtomically($fault,fn()=>$service->reply($request,$round,$request->student,[
                'text'=>'I need help with the fictional diagram output.','revision'=>1]));
            $this->failsAtomically($fault,fn()=>$service->cancel($request,$round,$request->faculty,[
                'reason'=>'The fictional source already provides the details.','revision'=>1]));
        }
        $this->assertSame('awaiting_response',$round->fresh()->status);
        $this->assertSame(1,$round->fresh()->revision);
        $this->assertNull(DB::table('system_notifications')->where('notification_type','clarification')->sole()->invalidated_at);
    }

    public function test_schedule_confirmation_cancellation_and_replacement_are_atomic_on_real_insert_failures(): void
    {
        $faculty=User::where('email','faculty@consulta.ai')->firstOrFail();
        $student=User::where('email','student@consulta.ai')->firstOrFail();
        $request=ConsultationRequest::where('request_number','CR-DEMO-001')->firstOrFail();
        $request->update(['request_status'=>'faculty_review','reviewed_at'=>now(),'reviewed_by'=>$faculty->id]);
        $request->consultationCase->update(['case_status'=>'in_progress']);
        FacultyAvailability::where('staff_user_id',$faculty->id)->update(['is_active'=>false]);
        ClassOffering::query()->update(['status'=>'inactive']);
        FacultyAvailability::create(['staff_user_id'=>$faculty->id,'availability_type'=>'specific_date',
            'available_date'=>SchoolTime::today()->addDay()->toDateString(),'start_time'=>'14:00:00','end_time'=>'17:00:00',
            'slot_duration_minutes'=>30,'mode'=>'Online','location_or_link'=>'Fictional room','is_active'=>true]);
        $scheduling=app(SmartSchedulingService::class); $lifecycle=app(CaseLifecycleService::class);
        $candidate=$scheduling->recommendSlots($request->fresh())->first(); $this->assertNotNull($candidate);
        $appointment=$scheduling->propose($request->fresh(),$candidate->key,$faculty,null,0,0);
        $this->failsAtomically('audit',fn()=>$lifecycle->confirm($appointment,$student,1));
        $this->failsAtomically('event',fn()=>$lifecycle->cancel($appointment->fresh(),$student,'Fictional cancellation',1));
        $lifecycle->requestReschedule($appointment->fresh(),$student,['requested_date'=>SchoolTime::today()->addDay()->toDateString(),
            'requested_time'=>'15:00','reason'=>'Fictional schedule change'],1);
        $candidate=$scheduling->recommendSlots($request->fresh())->first(); $this->assertNotNull($candidate);
        $this->failsAtomically('audit',fn()=>$scheduling->propose($request->fresh(),$candidate->key,$faculty,null,2,$appointment->id));
        $this->assertSame('reschedule_requested',$appointment->fresh()->status);
        $this->assertSame(2,$appointment->fresh()->revision);
    }

    public function test_action_plan_and_office_publication_roll_back_real_audit_and_notice_failures(): void
    {
        $case=ConsultationCase::where('case_number','CASE-DEMO-001')->firstOrFail();
        $faculty=User::where('email','faculty@consulta.ai')->firstOrFail();
        $dean=User::where('email','dean@consulta.ai')->firstOrFail();
        $plans=app(ActionPlanService::class);
        $payload=['title'=>'Fictional plan','items'=>[['text'=>'Fictional task','due_on'=>SchoolTime::today()->addDay()->toDateString()]]];
        $this->failsAtomically('audit',fn()=>$plans->createDraft($case,$faculty,$payload));
        $plan=$plans->createDraft($case,$faculty,$payload);
        $this->failsAtomically('notice',fn()=>$plans->publish($plan,$faculty,1));
        $plans->publish($plan->fresh(),$faculty,1);
        $this->failsAtomically('audit',fn()=>$plans->setTaskStatus($plan->items()->first(),$faculty,'completed','Fictional result',2));
        $records=app(OfficeRecordService::class);
        $record=$records->createDraft($case,$dean,['record_type'=>'dean_decision','title'=>'Fictional office title','outcome'=>'approved',
            'recorded_on'=>SchoolTime::today()->toDateString(),'private_details'=>'Fictional detail','student_summary'=>'Fictional shared summary']);
        $this->failsAtomically('audit',fn()=>$records->publish($record,$dean,1));
        $this->failsAtomically('notice',fn()=>$records->publish($record->fresh(),$dean,1));
        $this->assertSame('draft',$record->fresh()->status);
    }

    public function test_report_export_returns_no_workbook_when_the_database_rejects_audit(): void
    {
        $faculty=User::where('email','faculty@consulta.ai')->firstOrFail();
        DB::statement('SET @consulta_reject_audit = 1');
        $response=$this->actingAs($faculty)->get(route('faculty.reports.export',['from'=>'2026-09-01','to'=>'2026-09-21']));
        DB::statement('SET @consulta_reject_audit = 0');
        $response->assertStatus(500);
        $this->assertFalse(str_contains($response->headers->get('Content-Type',''),'spreadsheet'));
    }
}
