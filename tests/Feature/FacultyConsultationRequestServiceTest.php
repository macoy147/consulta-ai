<?php
namespace Tests\Feature;

use App\Models\{AcademicTerm,AuditLog,CaseEvent,ConsultationRequest,FacultyAssignment,IntakeRoute,StudentAdviserAssignment,SystemNotification,User};
use App\Services\{AuditService,ConcernModelReader,ConcernReviewService,ConsultationRequestService,FacultyConsultationRequestService,NotificationService};
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FacultyConsultationRequestServiceTest extends TestCase
{
    use RefreshDatabase;
    private ConsultationRequest $original;
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
        $this->original=ConsultationRequest::where('request_number','CR-DEMO-001')->sole();
    }
    private function service(): FacultyConsultationRequestService { return app(FacultyConsultationRequestService::class); }
    private function faculty(): User { return $this->original->faculty; }
    private function student(): User { return $this->original->student; }
    private function actor(string $prefix): User { return User::where('email',$prefix.'@consulta.ai')->sole(); }
    private function payload(string $context='class',?User $actor=null): array
    {
        $actor??=$this->faculty();$item=$context==='class'?$this->original->study_load_item_id:null;
        $selection=$this->service()->selection($actor,$this->student()->id,$context,$item);
        return ['student_id'=>$this->student()->id,'context'=>$context,'study_load_item_id'=>$item,'context_version'=>$selection['context_version'],
            'concern_title'=>'Fictional academic consultation','concern_description'=>'Please review the fictional course learning requirements together.',
            'student_visibility_acknowledgment'=>true];
    }
    private function counts(): array {return collect(['consultation_requests','consultation_cases','routing_decisions','ai_assessments','case_events','system_notifications','audit_logs'])
        ->mapWithKeys(fn($table)=>[$table=>DB::table($table)->count()])->all();}
    private function forbidden(callable $op): void {$before=$this->counts();try{$op();$this->fail('Expected forbidden.');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}$this->assertSame($before,$this->counts());}
    private function invalid(callable $op,string $field): void {$before=$this->counts();try{$op();$this->fail('Expected validation.');}catch(ValidationException $e){$this->assertArrayHasKey($field,$e->errors());}$this->assertSame($before,$this->counts());}
    private function adviser(?User $faculty=null): StudentAdviserAssignment {return StudentAdviserAssignment::create(['student_user_id'=>$this->student()->id,
        'academic_term_id'=>$this->original->academic_term_id,'mode'=>'assigned','faculty_user_id'=>($faculty??$this->faculty())->id,'revision'=>1]);}

    public function test_current_teacher_creates_a_self_owned_faculty_origin_without_student_consent_or_automatic_review(): void
    {
        $before=$this->original->getRawOriginal();$input=$this->payload();$record=$this->service()->submit($this->faculty(),$input);
        $this->assertSame('faculty',$record->initiation_source);$this->assertSame($this->faculty()->id,$record->initiated_by);
        $this->assertSame($this->student()->id,$record->student_id);$this->assertSame($this->faculty()->id,$record->assigned_faculty_id);
        $this->assertSame('subject',$record->request_type);$this->assertSame('submitted',$record->request_status);$this->assertNull($record->reviewed_at);
        $this->assertSame('open',$record->consultationCase->case_status);$this->assertSame(0,$record->appointments()->count());
        $this->assertStringEndsWith('-'.str_pad((string)$record->id,4,'0',STR_PAD_LEFT),$record->request_number);
        $this->assertSame($input['concern_description'],$record->concern_description);$this->assertSame($before,$this->original->fresh()->getRawOriginal());
        $log=AuditLog::where('action','request.created')->latest('id')->firstOrFail();
        $this->assertSame($this->faculty()->id,$log->actor_user_id);$this->assertSame('faculty',$log->facts['initiation_source']);
        $this->assertSame($this->faculty()->id,$log->facts['initiated_by']);
        $this->assertSame('Consultation initiated',SystemNotification::where('consultation_case_id',$record->consultationCase->id)->where('user_id',$this->student()->id)->sole()->title);
        $event=CaseEvent::where('consultation_case_id',$record->consultationCase->id)->sole();$this->assertSame('student_visible',$event->visibility_scope);
        foreach(['audit_logs','case_events','system_notifications'] as $table)$this->assertStringNotContainsString($input['concern_description'],DB::table($table)->get()->toJson());
    }

    public function test_explicit_advisee_context_routes_only_to_the_actual_adviser_and_keeps_model_category_separate(): void
    {
        $adviser=$this->actor('faculty2');$this->adviser($adviser);
        $input=$this->payload('advising',$adviser);$input['concern_description']='We should discuss a fictional project requirement and learning plan.';
        $record=$this->service()->submit($adviser,$input);
        $this->assertSame($adviser->id,$record->assigned_faculty_id);$this->assertNull($record->study_load_item_id);
        $this->assertSame('advising',$record->request_type);$this->assertSame('subject_consultation',$record->triageLog->suggestedCategory->category_code);
        $this->assertStringContainsString('Category and priority were suggested from the Faculty concern.', $record->triageLog->explanation);
        $this->assertStringContainsString('Request type follows the selected academic context.', $record->triageLog->explanation);
        $this->assertStringContainsString('Matched terms: project, requirement.', $record->triageLog->explanation);
        $this->assertNull($record->reviewed_at);$this->assertSame($adviser->id,$record->initiated_by);
    }

    public function test_global_default_or_title_alone_never_grants_proactive_access_and_global_disabled_gates_advisees(): void
    {
        $this->forbidden(fn()=>$this->service()->selection($this->faculty(),$this->student()->id,'advising',null));
        $row=$this->adviser();$input=$this->payload('advising');
        $row->update(['mode'=>'global_default','faculty_user_id'=>null,'revision'=>2]);
        $this->forbidden(fn()=>$this->service()->submit($this->faculty(),$input));
        $row->update(['mode'=>'assigned','faculty_user_id'=>$this->faculty()->id,'revision'=>3]);$input=$this->payload('advising');
        IntakeRoute::where('route_code','faculty_adviser')->update(['mode'=>'disabled']);
        $this->invalid(fn()=>$this->service()->submit($this->faculty(),$input),'concern_description');
    }

    public function test_current_class_remains_independent_of_global_faculty_intake_and_a_global_missing_recipient_does_not_override_explicit_adviser(): void
    {
        $input=$this->payload();IntakeRoute::where('route_code','faculty_adviser')->update(['mode'=>'disabled']);
        $record=$this->service()->submit($this->faculty(),$input);$this->assertSame($this->faculty()->id,$record->assigned_faculty_id);
        $this->adviser();IntakeRoute::where('route_code','faculty_adviser')->update(['mode'=>'assigned','recipient_user_id'=>null]);
        $record=$this->service()->submit($this->faculty(),$this->payload('advising'));$this->assertSame('advising',$record->request_type);
    }

    public function test_student_lookup_and_selection_expose_only_current_related_identities(): void
    {
        $outsider=User::create(['name'=>'Outside Student','email'=>'outside@example.test','institutional_id'=>'OUTSIDE','password'=>'password123',
            'role'=>User::ROLE_STUDENT,'account_status'=>'active']);
        $offering=$this->original->studyLoadItem->class_offering_id;
        $page=$this->service()->students($this->faculty(),'class',$offering);
        $this->assertContains($this->student()->id,$page->pluck('id')->all());$this->assertNotContains($outsider->id,$page->pluck('id')->all());
        $row=$page->getCollection()->firstWhere('id',$this->student()->id);$this->assertSame($this->original->study_load_item_id,$row->study_load_item_id);
        $this->assertEqualsCanonicalizing(['id','name','institutional_id','study_load_item_id'],array_keys($row->getAttributes()));
        $this->forbidden(fn()=>$this->service()->students($this->actor('faculty2'),'class',$offering));
        $this->adviser();$page=$this->service()->students($this->faculty(),'advising',null);$this->assertSame([$this->student()->id],$page->pluck('id')->all());
        $contexts=$this->service()->contexts($this->faculty());$this->assertTrue($contexts['advising_available']);$this->assertNotEmpty($contexts['classes']);
    }

    public function test_student_lookup_rechecks_teaching_authority_in_the_actual_identity_query(): void
    {
        $offering=$this->original->studyLoadItem->class_offering_id;$replacement=$this->actor('faculty2')->id;$armed=true;
        DB::connection()->beforeExecuting(function(string $sql)use(&$armed,$offering,$replacement):void{
            if($armed && str_contains($sql,'institutional_id') && str_starts_with(strtolower($sql),'select')){
                $armed=false;FacultyAssignment::where('class_offering_id',$offering)->where('is_active',true)->update(['faculty_user_id'=>$replacement]);
            }
        });
        $page=$this->service()->students($this->faculty(),'class',$offering);
        $this->assertFalse($armed);$this->assertCount(0,$page->items());
        $this->assertSame($replacement,FacultyAssignment::where('class_offering_id',$offering)->where('is_active',true)->value('faculty_user_id'));
    }

    public static function wrongRoles(): array {return [['student'],['admin'],['dean'],['guidance'],['faculty2']];}
    #[DataProvider('wrongRoles')]
    public function test_unrelated_or_nonfaculty_actors_cannot_submit(string $actor): void
    {
        $input=$this->payload();$this->forbidden(fn()=>$this->service()->submit($this->actor($actor),$input));
    }

    public static function academicChanges(): array {return [['unverified'],['withdrawn'],['dropped'],['inactive_offering'],['inactive_subject'],['term'],['load_revision'],['offering_revision']];}
    #[DataProvider('academicChanges')]
    public function test_current_academic_authority_and_versions_are_rechecked(string $change): void
    {
        $input=$this->payload();$item=$this->original->studyLoadItem;$load=$item->studyLoad;$offering=$item->classOffering;
        match($change){
            'unverified'=>$load->update(['verified_at'=>null]),'withdrawn'=>$load->update(['enrollment_status'=>'withdrawn']),
            'dropped'=>$item->update(['enrollment_status'=>'dropped']),'inactive_offering'=>$offering->update(['status'=>'inactive']),
            'inactive_subject'=>$offering->subject->update(['is_active'=>false]),'term'=>AcademicTerm::whereKey($this->original->academic_term_id)->update(['is_active'=>false]),
            'load_revision'=>$load->update(['enrollment_revision'=>$load->enrollment_revision+1]),
            'offering_revision'=>$offering->update(['schedule_revision'=>$offering->schedule_revision+1]),
        };
        $this->invalid(fn()=>$this->service()->submit($this->faculty(),$input),in_array($change,['load_revision','offering_revision'],true)?'context_version':'context');
    }

    public function test_duplicate_or_replaced_instructor_and_wrong_student_item_fail_closed(): void
    {
        $input=$this->payload();$item=$this->original->studyLoadItem;
        $assignment=FacultyAssignment::where('class_offering_id',$item->class_offering_id)->where('is_active',true)->sole();
        $assignment->update(['faculty_user_id'=>$this->actor('faculty2')->id]);
        $this->forbidden(fn()=>$this->service()->submit($this->faculty(),$input));
        $assignment->update(['faculty_user_id'=>$this->faculty()->id]);
        $duplicate=$assignment->replicate();$duplicate->faculty_user_id=$this->actor('faculty2')->id;$duplicate->save();$this->forbidden(fn()=>$this->service()->submit($this->faculty(),$input));
        $duplicate->delete();$input['student_id']=$this->actor('student2')->id;
        $this->forbidden(fn()=>$this->service()->submit($this->faculty(),$input));
    }

    public function test_stale_adviser_or_global_generation_is_rejected_without_fallback(): void
    {
        $row=$this->adviser();$input=$this->payload('advising');$row->update(['revision'=>2]);
        $this->invalid(fn()=>$this->service()->submit($this->faculty(),$input),'context_version');
        $input=$this->payload('advising');IntakeRoute::where('route_code','faculty_adviser')->increment('revision');
        $this->invalid(fn()=>$this->service()->submit($this->faculty(),$input),'context_version');
    }

    public function test_stale_actor_at_transaction_boundary_and_enrollment_change_cannot_commit(): void
    {
        $input=$this->payload();$faculty=$this->faculty();$armed=true;
        DB::connection()->beforeStartingTransaction(function()use(&$armed,$faculty):void{if($armed){$armed=false;User::whereKey($faculty->id)->update(['account_status'=>'inactive']);}});
        $this->forbidden(fn()=>$this->service()->submit($faculty,$input));$faculty->refresh()->update(['account_status'=>'active']);
        $load=$this->original->studyLoadItem->studyLoad;$second=true;
        DB::connection()->beforeStartingTransaction(function()use(&$second,$load):void{if($second){$second=false;$load->increment('enrollment_revision');}});
        $this->invalid(fn()=>$this->service()->submit($faculty,$input),'context_version');
    }

    public function test_forged_identity_privacy_status_and_omitted_visibility_attestation_are_rejected(): void
    {
        $input=$this->payload();
        foreach(['initiation_source','initiated_by','assigned_faculty_id','privacy_acknowledgment','case_id','priority','request_status'] as $field)
            $this->invalid(fn()=>$this->service()->submit($this->faculty(),$input+[$field=>'forged']),'consultation');
        $input['student_visibility_acknowledgment']=false;
        $this->invalid(fn()=>$this->service()->submit($this->faculty(),$input),'student_visibility_acknowledgment');
    }

    public static function officeText(): array {return [['A mental health welfare concern needs confidential review.'],['A policy exception requires a formal waiver.'],['This fictional concern describes immediate danger.']];}
    #[DataProvider('officeText')]
    public function test_welfare_policy_and_explicit_risk_do_not_create_a_faculty_or_office_case(string $text): void
    {
        $input=$this->payload();$input['concern_description']=$text;
        $this->invalid(fn()=>$this->service()->submit($this->faculty(),$input),'concern_description');
    }

    public static function failedEffects(): array {return [['audit'],['notice']];}
    #[DataProvider('failedEffects')]
    public function test_failed_side_effect_rolls_back_new_origin_and_all_case_records(string $dependency): void
    {
        $input=$this->payload();$before=$this->counts();
        if($dependency==='audit')$this->mock(AuditService::class)->shouldReceive('log')->andThrow(new \RuntimeException('Draft outage.'));
        else $this->mock(NotificationService::class)->shouldReceive('requestSubmitted')->andThrow(new \RuntimeException('Draft outage.'));
        try{$this->service()->submit($this->faculty(),$input);$this->fail();}catch(\RuntimeException $e){$this->assertSame('Draft outage.',$e->getMessage());}
        $this->assertSame($before,$this->counts());
    }

    public function test_student_submission_stamps_real_student_source_without_changing_existing_routing(): void
    {
        $input=['concern_title'=>'A fictional general consultation','concern_description'=>'I would like general academic support from my adviser.',
            'preferred_mode'=>'Either','privacy_acknowledgment'=>true];
        $record=app(ConsultationRequestService::class)->submit($this->student(),$input);
        $this->assertSame('student',$record->initiation_source);$this->assertSame($this->student()->id,$record->initiated_by);
        $this->assertSame($this->faculty()->id,$record->assigned_faculty_id);$this->assertNull($this->original->fresh()->initiation_source);
        $this->invalid(fn()=>app(ConsultationRequestService::class)->submit($this->student(),$input+['initiated_by'=>$this->faculty()->id]),'initiation_source');
    }

    public function test_faculty_authored_sentiment_is_neither_exposed_nor_added_to_student_priority(): void
    {
        $record=$this->service()->submit($this->faculty(),$this->payload());
        $result=['classification'=>['category_code'=>'subject_consultation','score'=>0.9,'scores'=>['subject_consultation'=>0.9,'academic_advising'=>0.1]],
            'sentiment'=>['label'=>'negative','score'=>0.99],'truncated'=>false,'models'=>ConcernModelReader::MODELS];
        $this->mock(ConcernModelReader::class)->shouldReceive('analyze')->twice()->andReturn($result);
        $service=app(ConcernReviewService::class);$facultyPreview=$service->analyze($record,$this->faculty());
        $this->assertSame('faculty',$facultyPreview['input_source']);$this->assertNull($facultyPreview['sentiment']);
        $this->assertStringNotContainsString('Negative sentiment',implode(' ',$facultyPreview['priority']['factors']));
        $legacyPreview=$service->analyze($this->original,$this->faculty());
        $this->assertSame('unrecorded',$legacyPreview['input_source']);$this->assertSame('negative',$legacyPreview['sentiment']['label']);
        $this->assertStringContainsString('Negative sentiment',implode(' ',$legacyPreview['priority']['factors']));
    }
}
