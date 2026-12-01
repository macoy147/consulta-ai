<?php
namespace Tests\Feature;
use App\Models\AppointmentSchedule;
use App\Models\ConcernCategory;
use App\Models\ConsultationRequest;
use App\Models\FacultyAvailability;
use App\Models\StudyLoadItem;
use App\Models\User;
use App\Services\SmartSchedulingService;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FullWorkflowTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(ConsultaDemoSeeder::class); }

    public function test_all_demo_pages_render_without_errors(): void
    {
        $student=User::where('email','student@consulta.ai')->first(); $faculty=User::where('email','faculty@consulta.ai')->first();
        $request=ConsultationRequest::where('request_number','CR-DEMO-001')->first();
        foreach(['student.dashboard','student.study-load','student.requests.index','student.requests.create','student.appointments.index','student.notifications.index','profile.edit'] as $route) $this->actingAs($student)->get(route($route))->assertOk();
        foreach(['faculty.dashboard','faculty.queue.index','faculty.availability.index','faculty.appointments.index','faculty.notifications.index','profile.edit'] as $route) $this->actingAs($faculty)->get(route($route))->assertOk();
        $this->actingAs($student)->get(route('student.requests.show',$request))->assertOk();
        $this->actingAs($faculty)->get(route('faculty.requests.show',$request))->assertOk();
        foreach(['dean'=>'dean.dashboard','guidance'=>'guidance.dashboard','admin'=>'admin.dashboard'] as $email=>$route) $this->actingAs(User::where('email',$email.'@consulta.ai')->first())->get(route($route))->assertOk();
        $admin=User::where('email','admin@consulta.ai')->first();
        foreach(['admin.users.index','admin.academic.index','admin.reports.index','admin.audit.index','admin.settings','admin.notifications.index'] as $route) $this->actingAs($admin)->get(route($route))->assertOk();
        $dean=User::where('email','dean@consulta.ai')->first();
        foreach(['dean.cases.index','dean.referrals.index','dean.reports.index','dean.notifications.index'] as $route) $this->actingAs($dean)->get(route($route))->assertOk();
        $guidance=User::where('email','guidance@consulta.ai')->first();
        foreach(['guidance.cases.index','guidance.referrals.index','guidance.reports.index','guidance.notifications.index'] as $route) $this->actingAs($guidance)->get(route($route))->assertOk();
    }

    public function test_demo_has_five_fully_prepared_student_and_faculty_accounts(): void
    {
        $this->assertSame(5,User::where('role',User::ROLE_STUDENT)->count());
        $this->assertSame(5,User::where('role',User::ROLE_FACULTY)->count());
        foreach(User::where('role',User::ROLE_STUDENT)->get() as $student){$this->assertMatchesRegularExpression('/^\d{8}$/',$student->institutional_id);$this->assertNotNull($student->activeStudyLoad()->first());$this->assertDatabaseHas('student_profiles',['user_id'=>$student->id,'program_code'=>'BSIT','section_code'=>'3B']);}
        foreach(User::where('role',User::ROLE_FACULTY)->get() as $faculty) $this->assertGreaterThanOrEqual(2,FacultyAvailability::where('staff_user_id',$faculty->id)->count());
    }

    public function test_admin_can_create_deactivate_activate_and_soft_delete_student_and_faculty_accounts(): void
    {
        $admin=User::where('email','admin@consulta.ai')->first();
        $this->actingAs($admin)->post(route('admin.users.store'),[
            'role'=>'student','name'=>'Demo Student Six','institutional_id'=>'19106522','email'=>'student6@consulta.ai',
            'program_code'=>'BSIT','year_level'=>'Third Year','section_code'=>'3F',
            'password'=>'password123','password_confirmation'=>'password123',
        ])->assertSessionHasNoErrors();
        $student=User::where('email','student6@consulta.ai')->firstOrFail();
        $this->assertDatabaseHas('student_profiles',['user_id'=>$student->id,'program_code'=>'BSIT']);

        $this->actingAs($admin)->post(route('admin.users.store'),[
            'role'=>'faculty','name'=>'Demo Faculty Six','institutional_id'=>'FAC-TEST-006','email'=>'faculty6@consulta.ai',
            'department_name'=>'Computing Studies','position_title'=>'Faculty Member',
            'password'=>'password123','password_confirmation'=>'password123',
        ])->assertSessionHasNoErrors();
        $faculty=User::where('email','faculty6@consulta.ai')->firstOrFail();
        $this->assertDatabaseHas('staff_profiles',['user_id'=>$faculty->id,'can_accept_consultations'=>true]);

        $this->actingAs($admin)->post(route('admin.users.toggle',$student),['account_revision'=>app(\App\Services\ManagedAccountService::class)->revision($student->fresh())])->assertSessionHasNoErrors();
        $this->assertSame('inactive',$student->fresh()->account_status);
        $this->actingAs($admin)->post(route('admin.users.toggle',$student),['account_revision'=>app(\App\Services\ManagedAccountService::class)->revision($student->fresh())])->assertSessionHasNoErrors();
        $this->assertSame('active',$student->fresh()->account_status);

        $this->actingAs($admin)->delete(route('admin.users.destroy',$faculty),['account_revision'=>app(\App\Services\ManagedAccountService::class)->revision($faculty->fresh())])->assertSessionHasNoErrors();
        $this->assertSoftDeleted('users',['id'=>$faculty->id]);
    }

    public function test_admin_cannot_deactivate_their_own_administrator_account(): void
    {
        $admin=User::where('email','admin@consulta.ai')->first();
        $this->actingAs($admin)->post(route('admin.users.toggle',$admin))->assertForbidden();
        $this->assertSame('active',$admin->fresh()->account_status);
    }

    public function test_student_id_requires_exactly_eight_digits_but_faculty_id_remains_flexible(): void
    {
        $admin=User::where('email','admin@consulta.ai')->first();
        $this->actingAs($admin)->post(route('admin.users.store'),[
            'role'=>'student','name'=>'Invalid Student','institutional_id'=>'STU-123','email'=>'invalid-student@consulta.ai',
            'program_code'=>'BSIT','year_level'=>'Third Year','password'=>'password123','password_confirmation'=>'password123',
        ])->assertSessionHasErrors('institutional_id');
        $this->actingAs($admin)->post(route('admin.users.store'),[
            'role'=>'faculty','name'=>'Flexible Faculty','institutional_id'=>'FAC-TEST-007','email'=>'flexible-faculty@consulta.ai',
            'department_name'=>'Computing Studies','password'=>'password123','password_confirmation'=>'password123',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users',['email'=>'flexible-faculty@consulta.ai','institutional_id'=>'FAC-TEST-007']);
    }

    public function test_submission_automatically_generates_category_priority_and_verified_route(): void
    {
        $student=User::where('email','student@consulta.ai')->first();
        $item=StudyLoadItem::whereHas('studyLoad',fn($query)=>$query->where('student_user_id',$student->id))->first();
        $this->actingAs($student)->post(route('student.requests.store'),[
            'study_load_item_id'=>$item->id,
            'concern_title'=>'Need clarification about the required project output',
            'concern_description'=>'I need the assigned faculty member to clarify the expected format and scope of the upcoming project output.',
            'preferred_date'=>today()->addDays(7)->toDateString(),'preferred_time'=>'13:00','preferred_mode'=>'Face-to-face','privacy_acknowledgment'=>'1',
        ])->assertSessionHasNoErrors();
        $request=ConsultationRequest::where('concern_title','Need clarification about the required project output')->firstOrFail();
        $this->assertNull($request->priority);
        $this->assertSame('Normal',$request->triageLog->suggested_priority);
        $this->assertSame('Subject Consultation',$request->triageLog->suggestedCategory->category_name);
        $this->assertSame($item->classOffering->activeFacultyAssignment->faculty_user_id,$request->assigned_faculty_id);
        $this->assertStringContainsString('verified study load',$request->routingDecisions->first()->routing_reason);
    }

    public function test_request_type_and_high_priority_are_generated_from_concern_text(): void
    {
        $student=User::where('email','student2@consulta.ai')->first();
        $this->actingAs($student)->get(route('student.requests.create'))->assertOk()->assertDontSee('name="request_type"', false)->assertSee('name="concern_title"', false)->assertSee('name="concern_description"', false);
        $this->actingAs($student)->post(route('student.requests.store'),[
            'concern_title'=>'Urgent personal support request',
            'concern_description'=>'I feel threatened, overwhelmed, and need personal support regarding bullying that is affecting my studies.',
            'preferred_mode'=>'Either','privacy_acknowledgment'=>'1',
        ])->assertSessionHasNoErrors();
        $request=ConsultationRequest::where('student_id',$student->id)->where('concern_title','Urgent personal support request')->firstOrFail();
        $this->assertSame('welfare',$request->request_type);
        $this->assertNull($request->priority);
        $this->assertSame('Student Welfare',$request->triageLog->suggestedCategory->category_name);
        $this->assertSame('High',$request->triageLog->suggested_priority);
    }

    public function test_complete_smart_appointment_accept_reschedule_and_confirmation_transaction(): void
    {
        $student=User::where('email','student@consulta.ai')->first(); $faculty=User::where('email','faculty@consulta.ai')->first();
        $request=ConsultationRequest::where('request_number','CR-DEMO-001')->first(); $category=ConcernCategory::where('category_code','subject_consultation')->first();
        $this->actingAs($faculty)->post(route('faculty.requests.accept',$request), ['assessment_revision' => $this->assessmentRevision($request)])->assertSessionHasNoErrors();
        $first=app(SmartSchedulingService::class)->recommendSlots($request->fresh(),50)->first(); $this->assertNotNull($first);
        $this->actingAs($faculty)->post(route('faculty.requests.propose',$request), ['current_appointment_id' => $request->fresh()->consultationCase?->current_appointment_id ?? 0, 'appointment_revision' => $request->fresh()->appointmentSchedule?->revision ?? 0, 'candidate_key'=>$first->key,'faculty_note'=>'Bring the current project outline.'])->assertSessionHasNoErrors()->assertRedirect(route('faculty.appointments.index'));
        $appointment=$request->fresh()->appointmentSchedule; $this->assertSame('pending_student_confirmation',$appointment->status);

        $this->actingAs($student)->post(route('student.appointments.reschedule',$appointment), ['appointment_revision' => $appointment->fresh()->revision, 'requested_date'=>today()->addDays(10)->toDateString(),'requested_time'=>'14:00','reason'=>'I have a required academic activity at the original time.'])->assertSessionHasNoErrors();
        $this->assertSame('reschedule_requested',$appointment->fresh()->status);
        $replacement=app(SmartSchedulingService::class)->recommendSlots($request->fresh(),50)->first(); $this->assertNotNull($replacement); $this->assertNotSame($first->key,$replacement->key);
        $this->actingAs($faculty)->post(route('faculty.requests.propose',$request), ['current_appointment_id' => $request->fresh()->consultationCase?->current_appointment_id ?? 0, 'appointment_revision' => $request->fresh()->appointmentSchedule?->revision ?? 0, 'candidate_key'=>$replacement->key,'faculty_note'=>'Reschedule accepted; alternate slot proposed.'])->assertSessionHasNoErrors();
        $this->assertSame('pending_student_confirmation',$appointment->fresh()->status);
        $this->actingAs($student)->post(route('student.appointments.confirm',$appointment), ['appointment_revision' => $appointment->fresh()->revision])->assertSessionHasNoErrors();
        $this->assertSame('confirmed',$appointment->fresh()->status); $this->assertSame('appointment_confirmed',$request->fresh()->request_status);
    }

    public function test_faculty_can_reject_a_request_with_a_reason(): void
    {
        $faculty=User::where('email','faculty@consulta.ai')->first(); $request=ConsultationRequest::where('request_number','CR-DEMO-001')->first();
        $this->actingAs($faculty)->post(route('faculty.requests.reject',$request), ['assessment_revision' => $this->assessmentRevision($request), 'reason'=>'The request needs a valid subject concern before scheduling.'])->assertSessionHasNoErrors();
        $this->assertSame('rejected',$request->fresh()->request_status); $this->assertNotNull($request->consultationCase->fresh()->closed_at);
    }

    public function test_faculty_can_decline_a_reschedule_and_keep_the_original_proposal(): void
    {
        $student=User::where('email','student@consulta.ai')->first(); $faculty=User::where('email','faculty@consulta.ai')->first();
        $request=ConsultationRequest::where('request_number','CR-DEMO-001')->first(); $category=ConcernCategory::where('category_code','subject_consultation')->first();
        $this->actingAs($faculty)->post(route('faculty.requests.accept',$request), ['assessment_revision' => $this->assessmentRevision($request)])->assertSessionHasNoErrors();
        $slot=app(SmartSchedulingService::class)->recommendSlots($request->fresh(),20)->first();
        $this->actingAs($faculty)->post(route('faculty.requests.propose',$request), ['current_appointment_id' => $request->fresh()->consultationCase?->current_appointment_id ?? 0, 'appointment_revision' => $request->fresh()->appointmentSchedule?->revision ?? 0, 'candidate_key'=>$slot->key]);
        $appointment=$request->fresh()->appointmentSchedule;
        $this->actingAs($student)->post(route('student.appointments.reschedule',$appointment), ['appointment_revision' => $appointment->fresh()->revision, 'requested_date'=>today()->addDays(12)->toDateString(),'reason'=>'I would prefer another date because of a required activity.']);
        $this->actingAs($faculty)->post(route('faculty.appointments.reject-reschedule',$appointment), ['appointment_revision' => $appointment->fresh()->revision, 'reason'=>'The original slot is the only conflict-free schedule this week.'])->assertSessionHasNoErrors();
        $appointment->refresh(); $this->assertSame('pending_student_confirmation',$appointment->status); $this->assertNotNull($appointment->reschedule_decision_note);
        $this->actingAs($student)->post(route('student.appointments.confirm',$appointment), ['appointment_revision' => $appointment->fresh()->revision])->assertSessionHasNoErrors();
        $this->assertSame('confirmed',$appointment->fresh()->status);
    }

    public function test_smart_scheduler_excludes_student_and_faculty_class_conflicts(): void
    {
        $faculty=User::where('email','faculty@consulta.ai')->first(); $request=ConsultationRequest::where('request_number','CR-DEMO-001')->first();
        FacultyAvailability::create(['staff_user_id'=>$faculty->id,'availability_type'=>'recurring','day_of_week'=>'Monday','start_time'=>'09:00','end_time'=>'10:30','slot_duration_minutes'=>30,'mode'=>'Face-to-face','location_or_link'=>'Conflict Room','effective_from'=>today(),'is_active'=>true]);
        $slots=app(SmartSchedulingService::class)->recommendSlots($request,200);
        $this->assertFalse($slots->contains(fn($slot)=>$slot->start->format('l')==='Monday' && $slot->start->format('H:i')>='09:00' && $slot->start->format('H:i')<'10:30'));
    }

    public function test_schema_preserves_the_18_core_tables_and_adds_history_and_notifications(): void
    {
        $expected=['users','subjects','academic_terms','study_loads','staff_profiles','student_profiles','class_offerings','faculty_assignments','concern_categories','study_load_items','consultation_requests','availability_slots','consultation_cases','routing_decisions','ai_assessments','referrals','appointments','case_notes'];
        foreach($expected as $table) $this->assertTrue(\Schema::hasTable($table),"Missing {$table}");
        $actual=collect(DB::select("select name from sqlite_master where type='table'"))->pluck('name')->reject(fn($name)=>in_array($name,['migrations','sqlite_sequence'],true))->values();
        $this->assertCount(32,$actual); $this->assertEqualsCanonicalizing([...$expected, 'case_events', 'system_notifications', 'audit_logs', 'case_action_plans', 'case_action_plan_items', 'office_case_records', 'intake_routes', 'password_reset_tokens', 'class_offering_meetings', 'student_adviser_assignments', 'request_clarifications', 'scheduling_policies', 'email_verification_challenges', 'hitl_records'],$actual->all());
    }
}
