<?php
namespace Tests\Feature;
use App\Models\AcademicTerm;
use App\Models\AuditLog;
use App\Models\CaseNote;
use App\Models\ClassOffering;
use App\Models\ConsultationCase;
use App\Models\FacultyAssignment;
use App\Models\StudyLoad;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class AuditAcademicTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(ConsultaDemoSeeder::class); }
    private function admin(): User { return User::where('role','admin')->firstOrFail(); }
    private function failAuditWrites(): void { DB::unprepared("CREATE TRIGGER fail_audit_insert BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'test audit failure'); END"); }
    private function enrollment(User $student): array
    {
        return ['enrollment_revision'=>0,'student_user_id'=>$student->id,'academic_term_id'=>AcademicTerm::firstOrFail()->id,
            'program_code'=>'BSIT','program_name'=>'Bachelor of Science in Information Technology','year_level'=>'3','section_code'=>'3A',
            'source_reference'=>'Private institutional verification marker','verified'=>'1','class_offering_ids'=>ClassOffering::orderBy('id')->take(2)->pluck('id')->all()];
    }
    private function newStudent(): User { return User::create(['name'=>'Private audit enrollment','email'=>'audit.enrollment@example.test','institutional_id'=>'29999876','password'=>'password123','role'=>'student','account_status'=>'active']); }
    public function test_term_activation_records_both_term_changes_with_no_names(): void
    {
        $old=AcademicTerm::firstOrFail();
        $this->actingAs($this->admin())->post(route('admin.academic.terms.store'),[
            'term_name'=>'Private term title','academic_year'=>'2026-2027','semester'=>'Second Semester','start_date'=>'2027-01-05','end_date'=>'2027-05-28','is_active'=>1,
        ])->assertSessionHasNoErrors();
        $new=AcademicTerm::where('semester','Second Semester')->firstOrFail();
        $this->assertDatabaseHas('audit_logs',['action'=>'academic.term_updated','subject_id'=>$old->id]);
        $this->assertDatabaseHas('audit_logs',['action'=>'academic.term_created','subject_id'=>$new->id]);
        $this->assertSame(['is_active'=>false],AuditLog::where('subject_id',$old->id)->sole()->facts);
        $this->assertSame(['is_active'=>true],AuditLog::where('subject_id',$new->id)->sole()->facts);
        $this->assertStringNotContainsString('Private term title',AuditLog::all()->toJson());
    }
    public function test_subject_write_rolls_back_when_audit_is_unavailable(): void
    {
        $this->failAuditWrites();
        $this->actingAs($this->admin())->post(route('admin.academic.subjects.store'),['subject_code'=>'AUDIT101','subject_title'=>'Private subject title','units'=>3,'is_active'=>1])->assertStatus(500);
        $this->assertDatabaseMissing('subjects',['subject_code'=>'AUDIT101']);
    }
    public function test_assignment_audit_records_cleared_instructor_and_rollback_keeps_old_assignment(): void
    {
        $offering=ClassOffering::firstOrFail();
        $old=FacultyAssignment::where('class_offering_id',$offering->id)->where('is_active',true)->firstOrFail();
        $this->actingAs($this->admin())->put(route('admin.academic.offerings.instructor',$offering),['faculty_user_id'=>null,'schedule_revision'=>$offering->fresh()->schedule_revision])->assertSessionHasNoErrors();
        $this->assertSame(['faculty_user_id'=>null,'record_revision'=>2,'source_kind'=>'authorized_manual_entry'],AuditLog::where('action','academic.instructor_assigned')->sole()->facts);
        $this->put(route('admin.academic.offerings.instructor',$offering),['faculty_user_id'=>$old->faculty_user_id,'schedule_revision'=>$offering->fresh()->schedule_revision])->assertSessionHasNoErrors();
        $this->failAuditWrites();
        $this->put(route('admin.academic.offerings.instructor',$offering),['faculty_user_id'=>null,'schedule_revision'=>$offering->fresh()->schedule_revision])->assertStatus(500);
        $this->assertTrue($old->fresh()->is_active);
        $this->assertSame(2,AuditLog::count());
    }
    public function test_verified_enrollment_logs_counts_without_personal_details_or_source_text(): void
    {
        $student=$this->newStudent();
        $payload=$this->enrollment($student);
        $this->actingAs($this->admin())->post(route('admin.academic.enrollments.store'),$payload)->assertSessionHasNoErrors();
        $load=StudyLoad::where('student_user_id',$student->id)->sole();
        $log=AuditLog::where('action','academic.enrollment_verified')->sole();
        $this->assertSame($load->id,$log->subject_id);
        $this->assertSame(['academic_term_id'=>$payload['academic_term_id'],'item_count'=>2,'dropped_count'=>0,'record_revision'=>1,'source_kind'=>'authorized_manual_entry'],$log->facts);
        $this->assertStringNotContainsString('Private',$log->toJson());
    }
    public function test_enrollment_profile_and_items_roll_back_when_audit_fails(): void
    {
        $student=$this->newStudent();
        $this->failAuditWrites();
        $this->actingAs($this->admin())->post(route('admin.academic.enrollments.store'),$this->enrollment($student))->assertStatus(500);
        $this->assertDatabaseMissing('study_loads',['student_user_id'=>$student->id]);
        $this->assertDatabaseMissing('student_profiles',['user_id'=>$student->id]);
        $this->assertDatabaseCount('study_load_items',25);
    }
    public function test_note_audit_records_only_visibility_and_rolls_back_failed_audit(): void
    {
        $case=ConsultationCase::where('case_number','CASE-DEMO-001')->firstOrFail();
        $faculty=User::where('email','faculty@consulta.ai')->firstOrFail();
        $data=['note_type'=>'consultation','visibility_scope'=>'restricted','title'=>'Secret counselling title','content'=>'Secret counselling content fixture'];
        $this->actingAs($faculty)->post(route('workflow.cases.notes.store',$case),$data)->assertSessionHasNoErrors();
        $log=AuditLog::where('action','note.created')->sole();
        $this->assertSame(['visibility_scope'=>'restricted'],$log->facts);
        $this->assertStringNotContainsString('Secret',$log->toJson());
        $count=CaseNote::count();
        $this->failAuditWrites();
        $this->post(route('workflow.cases.notes.store',$case),$data)->assertStatus(500);
        $this->assertSame($count,CaseNote::count());
        $this->assertSame(1,AuditLog::count());
    }
}
