<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, AuditLog, ClassOffering, FacultyAssignment, FacultyAvailability, Subject, User};
use App\Services\{AcademicOfferingService, AuditService};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ClassMeetingAvailabilityTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private User $faculty;
    private AcademicTerm $term;
    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-20 16:30:00','UTC')); // Monday September 21 in Philippine time.
        $this->admin = $this->user('admin','CA-ADMIN');
        $this->faculty = $this->user('faculty','CA-FACULTY');
        $this->term = AcademicTerm::create(['term_name'=>'Availability fixture term','academic_year'=>'2026-2027',
            'semester'=>'First Semester','start_date'=>'2026-06-01','end_date'=>'2026-12-31','is_active'=>true]);
        $this->subject = Subject::create(['subject_code'=>'CA101','subject_title'=>'Fictional class','units'=>3,'is_active'=>true]);
    }

    private function user(string $role, string $id): User
    {
        return User::forceCreate(['institutional_id'=>$id,'name'=>'Fictional '.$id,'email'=>strtolower($id).'@example.test',
            'password'=>'password123','role'=>$role,'account_status'=>'active','email_verified_at'=>now()]);
    }

    private function block(string $day, string $start, string $end): array
    {
        return ['day_of_week'=>$day,'start_time'=>$start,'end_time'=>$end,'room_or_link'=>'Fictional room','delivery_mode'=>'Face-to-face'];
    }

    private function teaching(): ClassOffering
    {
        $service = app(AcademicOfferingService::class);
        $offering = $service->save(new ClassOffering,['academic_term_id'=>$this->term->id,'subject_id'=>$this->subject->id,
            'edp_code'=>'CA-'.(ClassOffering::count()+1),'status'=>'active','schedule_revision'=>0,
            'meetings'=>[$this->block('Monday','09:00','10:00'),$this->block('Wednesday','11:00','12:00'),$this->block('Friday','15:00','16:00')]],$this->admin);
        return $service->assignInstructor($offering,$this->faculty->id,1,$this->admin);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace(['day_of_week'=>'Wednesday','start_time'=>'11:30','end_time'=>'12:30',
            'slot_duration_minutes'=>30,'mode'=>'Face-to-face','location_or_link'=>'Private availability room'],$overrides);
    }

    private function postWindow(array $overrides = [])
    {
        return $this->actingAs($this->faculty)->post(route('faculty.availability.store'),$this->payload($overrides));
    }

    public function test_second_and_third_teaching_blocks_prevent_availability_without_writes(): void
    {
        $this->teaching();
        $this->postWindow()->assertRedirect()->assertSessionHasErrors('start_time')
            ->assertSessionHas('_old_input.day_of_week','Wednesday')->assertSessionHas('_old_input.start_time','11:30');
        $this->postWindow(['day_of_week'=>'Friday','start_time'=>'15:30','end_time'=>'16:30'])->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('availability_slots',0);
        $this->assertSame(0,AuditLog::where('action','availability.created')->count());
    }

    public function test_adjacent_class_intervals_allow_availability_on_both_sides(): void
    {
        $this->teaching();
        $this->postWindow(['start_time'=>'10:00','end_time'=>'11:00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->postWindow(['start_time'=>'12:00','end_time'=>'13:00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('availability_slots',2);
        $this->assertSame(2,AuditLog::where('action','availability.created')->count());
    }

    public function test_json_availability_conflict_retains_422_field_validation(): void
    {
        $this->teaching();
        $this->actingAs($this->faculty)->postJson(route('faculty.availability.store'),$this->payload())
            ->assertUnprocessable()->assertJsonValidationErrors('start_time');
        $this->assertDatabaseCount('availability_slots',0);
    }

    public function test_legacy_projection_is_never_the_authoritative_conflict_source(): void
    {
        $offering = $this->teaching();
        $offering->update(['day_of_week'=>'Tuesday','start_time'=>'07:00','end_time'=>'08:00']);
        $this->postWindow(['day_of_week'=>'Tuesday','start_time'=>'07:00','end_time'=>'08:00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->postWindow()->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('availability_slots',1);
    }

    public function test_missing_meetings_fail_closed_even_on_another_day(): void
    {
        $offering = $this->teaching(); $offering->meetings()->delete();
        $this->postWindow(['day_of_week'=>'Saturday'])->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('availability_slots',0);
    }

    public function test_malformed_meeting_blocks_fail_closed_without_partial_writes(): void
    {
        $offering = $this->teaching(); $block = $offering->meetings()->firstOrFail();
        foreach ([['day_of_week'=>'MWF'],['start_time'=>'25:00'],['end_time'=>'08:00'],['position'=>0],['delivery_mode'=>'unknown']] as $bad) {
            $before = $block->only(array_keys($bad)); $block->update($bad);
            $this->postWindow(['day_of_week'=>'Saturday'])->assertSessionHasErrors('start_time');
            $block->update($before);
        }
        $offering->meetings()->create($this->block('Monday','09:30','10:30') + ['position'=>4]);
        $this->postWindow(['day_of_week'=>'Saturday'])->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('availability_slots',0);
        $this->assertSame(0,AuditLog::where('action','availability.created')->count());
    }

    public function test_active_future_term_still_blocks_recurring_availability(): void
    {
        $this->teaching();
        $this->term->update(['start_date'=>'2026-10-01']);
        $this->postWindow()->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('availability_slots',0);
    }

    public function test_term_end_is_inclusive_using_the_philippine_date(): void
    {
        $this->teaching();
        $this->term->update(['end_date'=>'2026-09-21']);
        $this->postWindow()->assertSessionHasErrors('start_time');
        $this->term->update(['end_date'=>'2026-09-20']);
        $this->postWindow()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('availability_slots',1);
    }

    public function test_inactive_term_offering_and_assignment_do_not_block_availability(): void
    {
        $offering = $this->teaching();
        $this->term->update(['is_active'=>false]);
        $this->postWindow()->assertRedirect()->assertSessionHasNoErrors();
        FacultyAvailability::query()->delete(); $this->term->update(['is_active'=>true]);
        $offering->update(['status'=>'inactive']);
        $this->postWindow()->assertRedirect()->assertSessionHasNoErrors();
        FacultyAvailability::query()->delete(); $offering->update(['status'=>'active']);
        FacultyAssignment::where('class_offering_id',$offering->id)->update(['is_active'=>false]);
        $this->postWindow()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('availability_slots',1);
    }

    public function test_duplicate_availability_is_rejected_and_mixed_precision_adjacent_windows_are_valid(): void
    {
        $this->postWindow(['start_time'=>'10:00','end_time'=>'11:00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->postWindow(['start_time'=>'10:00','end_time'=>'11:00'])->assertSessionHasErrors('start_time');
        $this->postWindow(['start_time'=>'09:00','end_time'=>'10:00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->postWindow(['start_time'=>'11:00','end_time'=>'12:00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('availability_slots',3);
        $this->assertSame(3,AuditLog::where('action','availability.created')->count());
    }

    public function test_audit_failure_rolls_back_new_availability(): void
    {
        $audit = Mockery::mock(AuditService::class);
        $audit->shouldReceive('log')->andThrow(new RuntimeException('Fictional audit failure'));
        $this->app->instance(AuditService::class,$audit);
        $this->postWindow()->assertStatus(500);
        $this->assertDatabaseCount('availability_slots',0);
    }

    public function test_success_uses_current_faculty_identity_and_keeps_private_fields_out_of_audit(): void
    {
        $this->postWindow()->assertRedirect()->assertSessionHasNoErrors();
        $window = FacultyAvailability::sole(); $log = AuditLog::where('action','availability.created')->sole();
        $this->assertSame($this->faculty->id,$window->staff_user_id);
        $this->assertSame('2026-09-21',$window->effective_from->toDateString());
        $this->assertSame($this->faculty->id,$log->actor_user_id);
        $this->assertStringNotContainsString('Private availability',$log->toJson());
    }

    public function test_existing_availability_rules_still_reject_unknown_days_and_invalid_durations(): void
    {
        $this->postWindow(['day_of_week'=>'Funday'])->assertSessionHasErrors('day_of_week');
        $this->postWindow(['slot_duration_minutes'=>5])->assertSessionHasErrors('slot_duration_minutes');
        $this->postWindow(['slot_duration_minutes'=>121])->assertSessionHasErrors('slot_duration_minutes');
        $this->assertDatabaseCount('availability_slots',0);
    }
}
