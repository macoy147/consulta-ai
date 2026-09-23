<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm,AuditLog,IntakeRoute,StudentAdviserAssignment,User};
use App\Services\{AuditService,StudentAdviserAssignmentService};
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;
use Mockery;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class StudentAdviserAssignmentTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private User $student;
    private User $faculty;
    private AcademicTerm $term;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 00:00:00','UTC'));
        $this->admin=$this->user('admin','AD-ADMIN');$this->student=$this->user('student','00100001');$this->faculty=$this->user('faculty','AD-FACULTY');
        $this->term=AcademicTerm::create(['term_name'=>'Fictional adviser term','academic_year'=>'2026-2027','semester'=>'First Semester',
            'start_date'=>'2026-09-01','end_date'=>'2026-12-31','is_active'=>true]);
    }
    private function migration(): object{return require base_path('database/migrations/2026_09_21_000060_create_student_adviser_assignments.php');}
    private function user(string $role,string $identity): User{return User::forceCreate(['name'=>'Fictional '.$identity,'institutional_id'=>$identity,
        'email'=>strtolower($identity).'@example.test','password'=>'password123','role'=>$role,'account_status'=>'active']);}
    private function save(array $changes=[],?User $student=null,?AcademicTerm $term=null,?User $actor=null): StudentAdviserAssignment
    {
        return app(StudentAdviserAssignmentService::class)->save($student ?? $this->student,$term ?? $this->term,
            array_replace(['mode'=>'assigned','faculty_user_id'=>$this->faculty->id,'revision'=>0],$changes),$actor ?? $this->admin);
    }
    private function invalid(callable $operation,string $field): void
    {
        try{$operation();$this->fail('Expected validation for '.$field);}catch(ValidationException $e){$this->assertArrayHasKey($field,$e->errors());}
    }
    public function test_first_assignment_records_exact_identity_and_audits_bounded_facts(): void
    {
        $before=IntakeRoute::all()->map->getAttributes()->all();$assignment=$this->save();
        $this->assertSame($this->student->id,$assignment->student_user_id);$this->assertSame($this->faculty->id,$assignment->faculty_user_id);
        $this->assertSame($this->term->id,$assignment->academic_term_id);$this->assertSame(1,$assignment->revision);
        $this->assertSame('assigned',$assignment->mode);$this->assertNull($this->faculty->position_title);
        $audit=AuditLog::where('action','academic.adviser_updated')->sole();
        $expectedFacts=['student_user_id'=>$this->student->id,'academic_term_id'=>$this->term->id,'faculty_user_id'=>$this->faculty->id,
            'adviser_mode'=>'assigned','record_revision'=>1];
        $actualFacts=$audit->facts;
        // Native JSON columns may reorder object keys; values and types must remain exact.
        ksort($expectedFacts);ksort($actualFacts);
        $this->assertSame($expectedFacts,$actualFacts);
        $this->assertSame($before,IntakeRoute::all()->map->getAttributes()->all());
    }
    public function test_two_students_can_have_distinct_advisers(): void
    {
        $first=$this->save();$student=$this->user('student','00100002');$faculty=$this->user('faculty','AD-OTHER');
        $second=$this->save(['faculty_user_id'=>$faculty->id],$student);
        $this->assertNotSame($first->id,$second->id);$this->assertSame($this->faculty->id,$first->fresh()->faculty_user_id);
        $this->assertSame($faculty->id,$second->faculty_user_id);$this->assertDatabaseCount('student_adviser_assignments',2);
    }
    public function test_reassignment_and_deliberate_global_default_preserve_row_identity(): void
    {
        $assignment=$this->save();$faculty=$this->user('faculty','AD-OTHER');
        $changed=$this->save(['faculty_user_id'=>$faculty->id,'revision'=>1]);
        $this->assertSame($assignment->id,$changed->id);$this->assertSame(2,$changed->revision);
        $cleared=$this->save(['mode'=>'global_default','revision'=>2,'faculty_user_id'=>999999]);
        $this->assertSame($assignment->id,$cleared->id);$this->assertNull($cleared->faculty_user_id);$this->assertSame('global_default',$cleared->mode);
        $this->assertSame(3,$cleared->revision);$this->assertSame(3,AuditLog::where('action','academic.adviser_updated')->count());
    }
    public function test_explicit_zero_revision_is_required_and_two_first_creates_do_not_overwrite(): void
    {
        $this->invalid(fn()=>$this->save(['revision'=>null]),'revision');$this->invalid(fn()=>$this->save(['revision'=>1]),'revision');
        $this->save();$this->invalid(fn()=>$this->save(),'revision');$this->assertDatabaseCount('student_adviser_assignments',1);
        $this->assertSame(1,AuditLog::where('action','academic.adviser_updated')->count());
    }
    public function test_stale_and_missing_revisions_cannot_restore_previous_adviser(): void
    {
        $this->save();$changed=$this->save(['mode'=>'global_default','revision'=>1]);
        $this->invalid(fn()=>$this->save(['revision'=>1]),'revision');$this->invalid(fn()=>$this->save(['revision'=>null]),'revision');
        $this->assertSame('global_default',$changed->fresh()->mode);$this->assertSame(2,$changed->fresh()->revision);
    }
    public function test_actor_is_rechecked_for_active_admin_authority(): void
    {
        foreach(['student','faculty','dean','guidance_sao'] as $role){$actor=$this->user($role,'AD-ROLE-'.$role);
            try{$this->save(actor:$actor);$this->fail('Non-admin permitted.');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}}
        $this->admin->update(['account_status'=>'inactive']);
        try{$this->save();$this->fail('Inactive admin permitted.');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->assertDatabaseCount('student_adviser_assignments',0);
    }
    public function test_deleted_admin_and_invalid_student_are_rejected(): void
    {
        $this->student->update(['account_status'=>'inactive']);$this->invalid(fn()=>$this->save(),'student_user_id');
        $this->student->update(['account_status'=>'active','role'=>'faculty']);$this->invalid(fn()=>$this->save(),'student_user_id');
        $this->student->update(['role'=>'student']);$this->student->delete();$this->invalid(fn()=>$this->save(),'student_user_id');
        $this->admin->delete();try{$this->save();$this->fail('Deleted Admin permitted.');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
    }
    public function test_inactive_deleted_wrong_role_and_missing_faculty_cannot_be_assigned(): void
    {
        $this->invalid(fn()=>$this->save(['faculty_user_id'=>999999]),'faculty_user_id');
        $this->invalid(fn()=>$this->save(['faculty_user_id'=>$this->student->id]),'faculty_user_id');
        $this->faculty->update(['account_status'=>'inactive']);$this->invalid(fn()=>$this->save(),'faculty_user_id');
        $this->faculty->update(['account_status'=>'active']);$this->faculty->delete();$this->invalid(fn()=>$this->save(),'faculty_user_id');
        $this->assertDatabaseCount('student_adviser_assignments',0);
    }
    public function test_unavailable_recipient_can_be_deliberately_cleared(): void
    {
        $assignment=$this->save();$this->faculty->delete();$this->student->update(['account_status'=>'inactive']);
        $assignment=$this->save(['mode'=>'global_default','revision'=>1]);
        $this->assertSame('global_default',$assignment->mode);$this->assertNull($assignment->faculty_user_id);$this->assertSame(2,$assignment->revision);
        $this->invalid(fn()=>$this->save(['revision'=>2]),'student_user_id');
    }
    public function test_exact_current_term_required_without_inferred_rollover(): void
    {
        $assignment=$this->save();$this->term->update(['is_active'=>false]);
        $this->invalid(fn()=>$this->save(['revision'=>1]),'academic_term_id');
        $next=$this->term->replicate();$next->fill(['term_name'=>'Next fictional term','is_active'=>true])->save();
        $this->assertFalse(StudentAdviserAssignment::where('academic_term_id',$next->id)->exists());
        $current=$this->save(term:$next);$this->assertNotSame($assignment->id,$current->id);
        $this->assertSame(1,$assignment->fresh()->revision);
    }
    public function test_philippine_term_edges_and_ambiguous_active_terms(): void
    {
        $this->term->update(['start_date'=>'2026-09-21','end_date'=>'2026-09-21']);$this->travelTo(Carbon::parse('2026-09-20 16:00:00','UTC'));
        $this->assertSame(1,$this->save()->revision);$this->travelTo(Carbon::parse('2026-09-21 16:00:00','UTC'));
        $this->invalid(fn()=>$this->save(['revision'=>1]),'academic_term_id');
        $this->travelTo(Carbon::parse('2026-09-21 00:00:00','UTC'));$second=$this->term->replicate();$second->term_name='Overlapping current term';$second->save();
        $this->invalid(fn()=>$this->save(['revision'=>1]),'academic_term_id');
    }
    public function test_client_cannot_replace_server_selected_identity_or_audit_actor(): void
    {
        foreach(['student_user_id','academic_term_id','updated_by'] as $field)$this->invalid(fn()=>$this->save([$field=>999999]),$field);
        $this->invalid(fn()=>$this->save(['mode'=>'disabled']),'mode');$this->assertDatabaseCount('student_adviser_assignments',0);
    }
    public function test_failed_audit_rolls_back_new_assignment(): void
    {
        $audit=Mockery::mock(AuditService::class);$audit->shouldReceive('log')->once()->andThrow(new RuntimeException('Fictional audit outage'));
        $this->app->instance(AuditService::class,$audit);
        try{$this->save();$this->fail('Expected failure.');}catch(RuntimeException $e){$this->assertSame('Fictional audit outage',$e->getMessage());}
        $this->assertDatabaseCount('student_adviser_assignments',0);$this->assertDatabaseCount('audit_logs',0);
    }
    public function test_failed_audit_keeps_prior_assignment_and_revision(): void
    {
        $assignment=$this->save();$before=$assignment->getAttributes();$audit=Mockery::mock(AuditService::class);
        $audit->shouldReceive('log')->once()->andThrow(new RuntimeException('Fictional audit outage'));$this->app->instance(AuditService::class,$audit);
        try{$this->save(['mode'=>'global_default','revision'=>1]);$this->fail('Expected failure.');}catch(RuntimeException $e){$this->assertSame('Fictional audit outage',$e->getMessage());}
        $this->assertSame($before,$assignment->fresh()->getAttributes());$this->assertSame(1,AuditLog::count());
    }
    public function test_account_delete_guard_requires_resolving_current_explicit_assignment(): void
    {
        $this->save();$service=app(StudentAdviserAssignmentService::class);
        $this->invalid(fn()=>$service->assertCanDelete($this->student),'account');$this->invalid(fn()=>$service->assertCanDelete($this->faculty),'account');
        $this->save(['mode'=>'global_default','revision'=>1]);$service->assertCanDelete($this->student);$service->assertCanDelete($this->faculty);
        $this->assertDatabaseCount('student_adviser_assignments',1);
    }
    public function test_delete_guard_ignores_historical_or_future_term_assignment(): void
    {
        $this->save();$service=app(StudentAdviserAssignmentService::class);$this->term->update(['end_date'=>'2026-09-20']);$service->assertCanDelete($this->faculty);
        $this->term->update(['start_date'=>'2026-09-22','end_date'=>'2026-12-31']);$service->assertCanDelete($this->student);
        $this->assertDatabaseCount('student_adviser_assignments',1);
    }
    public function test_faculty_hard_delete_cannot_implicitly_restore_global_default(): void
    {
        $assignment=$this->save();$this->faculty->forceDelete();$assignment=$assignment->fresh();
        $this->assertNull($assignment->faculty_user_id);$this->assertSame('assigned',$assignment->mode);$this->assertSame(1,$assignment->revision);
        $this->assertSame('global_default',$this->save(['mode'=>'global_default','revision'=>1])->mode);
    }
    public function test_database_positive_revision_and_unique_student_term_constraints(): void
    {
        $assignment=$this->save();$rejected=false;
        try{DB::table('student_adviser_assignments')->where('id',$assignment->id)->update(['revision'=>0]);}catch(QueryException){$rejected=true;}
        $this->assertTrue($rejected);$this->assertSame(1,$assignment->fresh()->revision);
        $duplicate=$assignment->getAttributes();unset($duplicate['id']);$rejected=false;
        try{DB::table('student_adviser_assignments')->insert($duplicate);}catch(QueryException){$rejected=true;}
        $this->assertTrue($rejected);$this->assertDatabaseCount('student_adviser_assignments',1);
    }
    public function test_additive_migration_is_empty_and_rollback_refuses_assignment_history(): void
    {
        if(DB::getDriverName()!=='sqlite')$this->markTestSkipped('Native DDL uses the standalone populated probe.');
        $before=DB::table('users')->get()->map(fn($row)=>(array)$row)->all();$routes=DB::table('intake_routes')->get()->map(fn($row)=>(array)$row)->all();
        $this->migration()->down();$this->assertFalse(Schema::hasTable('student_adviser_assignments'));$this->migration()->up();
        $this->assertDatabaseCount('student_adviser_assignments',0);$this->assertSame($before,DB::table('users')->get()->map(fn($row)=>(array)$row)->all());
        $this->assertSame($routes,DB::table('intake_routes')->get()->map(fn($row)=>(array)$row)->all());
        $assignment=$this->save();try{$this->migration()->down();$this->fail('History discarded.');}catch(RuntimeException $e){$this->assertStringContainsString('history cannot be discarded',$e->getMessage());}
        $this->assertSame(1,$assignment->fresh()->revision);
    }
}
