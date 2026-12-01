<?php

namespace Tests\Feature;

use App\Models\{AppointmentSchedule, ClassOffering, ConsultationRequest, FacultyAssignment, FacultyAvailability, StudyLoadItem, User};
use App\Services\{CaseLifecycleService, SmartSchedulingService};
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ClassMeetingSchedulingTest extends TestCase
{
    use RefreshDatabase;

    private ConsultationRequest $requestRecord;
    private ClassOffering $offering;
    private User $student;
    private User $faculty;
    private SmartSchedulingService $scheduler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 00:00:00', 'UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        ClassOffering::query()->update(['status'=>'inactive']);
        FacultyAvailability::query()->update(['is_active'=>false]);
        $this->requestRecord = ConsultationRequest::where('request_number','CR-DEMO-001')->sole();
        $this->approveIntakeFixture($this->requestRecord);
        $this->requestRecord->update(['request_status'=>'faculty_review','reviewed_at'=>now(),'reviewed_by'=>$this->requestRecord->assigned_faculty_id]);
        $this->student = $this->requestRecord->student;
        $this->faculty = $this->requestRecord->faculty;
        $this->offering = $this->requestRecord->studyLoadItem->classOffering;
        $this->scheduler = app(SmartSchedulingService::class);
        $this->window('2026-09-22');
        $this->blocks([['Monday','09:00','10:00'],['Tuesday','14:00','14:30']]);
    }

    private function window(string $date, string $start='13:00', string $end='16:00'): void
    {
        FacultyAvailability::create(['staff_user_id'=>$this->faculty->id,'availability_type'=>'specific_date','available_date'=>$date,
            'start_time'=>$start,'end_time'=>$end,'slot_duration_minutes'=>30,'mode'=>'Face-to-face','location_or_link'=>'Fictional meeting room','is_active'=>true]);
    }

    private function blocks(array $blocks): void
    {
        $this->offering->meetings()->delete();
        foreach ($blocks as $index=>[$day,$start,$end]) {
            $this->offering->meetings()->create(['position'=>$index+1,'day_of_week'=>$day,'start_time'=>$start.':00','end_time'=>$end.':00',
                'room_or_link'=>'Fictional room '.($index+1),'delivery_mode'=>'Face-to-face']);
        }
        if ($blocks) $this->offering->update(['status'=>'active','day_of_week'=>$blocks[0][0],'start_time'=>$blocks[0][1].':00','end_time'=>$blocks[0][2].':00']);
    }

    private function slots(): \Illuminate\Support\Collection
    {
        return $this->scheduler->recommendSlots($this->requestRecord->fresh(),250);
    }

    private function hasTime(string $time, ?string $date='2026-09-22'): bool
    {
        return $this->slots()->contains(fn($slot)=>$slot->start->format('H:i')===$time && ($date===null || $slot->start->toDateString()===$date));
    }

    private function studentOnly(): void
    {
        FacultyAssignment::where('class_offering_id',$this->offering->id)->update(['is_active'=>false]);
    }

    private function facultyOnly(): void
    {
        StudyLoadItem::whereHas('studyLoad',fn($query)=>$query->where('student_user_id',$this->student->id))
            ->where('class_offering_id',$this->offering->id)->update(['enrollment_status'=>'dropped']);
    }

    private function snapshot(): array
    {
        $result=[];
        foreach (['appointments','consultation_cases','consultation_requests','case_events','system_notifications','audit_logs'] as $table) {
            $result[$table]=DB::table($table)->orderBy('id')->get()->map(fn($row)=>(array)$row)->all();
        }
        return $result;
    }

    private function rejectUnchanged(callable $action): void
    {
        $before=$this->snapshot();
        try { $action(); $this->fail('A class-conflicting candidate must be rejected.'); }
        catch (HttpException $error) { $this->assertSame(422,$error->getStatusCode()); }
        $this->assertSame($before,$this->snapshot());
    }

    public function test_student_second_day_blocks_slots_outside_the_legacy_projection(): void
    {
        $this->studentOnly();
        $this->assertSame('Monday',$this->offering->fresh()->day_of_week);
        $this->assertFalse($this->hasTime('14:00'));
        $this->assertTrue($this->hasTime('13:30'));
        $this->assertTrue($this->hasTime('14:30'));
    }

    public function test_faculty_second_day_blocks_recommendations_and_availability_preview(): void
    {
        $this->facultyOnly();
        $this->assertFalse($this->hasTime('14:00'));
        $preview=$this->scheduler->previewFacultySlots($this->faculty->id,100);
        $this->assertFalse($preview->contains('start_time','14:00:00'));
        $this->assertTrue($preview->contains('start_time','14:30:00'));
    }

    public function test_every_mwf_block_is_checked_without_collapsing_days(): void
    {
        $this->blocks([['Monday','14:00','14:30'],['Wednesday','14:00','14:30'],['Friday','14:00','14:30']]);
        foreach (['2026-09-21','2026-09-23','2026-09-25'] as $date) {
            $this->window($date);
            $this->assertFalse($this->hasTime('14:00',$date));
            $this->assertTrue($this->hasTime('14:30',$date));
        }
        $this->assertTrue($this->hasTime('14:00'));
    }

    public function test_separate_same_day_blocks_preserve_the_gap_and_adjacent_boundaries(): void
    {
        $this->blocks([['Tuesday','13:00','13:30'],['Tuesday','14:00','14:30'],['Tuesday','15:00','15:30']]);
        foreach (['13:00','14:00','15:00'] as $time) $this->assertFalse($this->hasTime($time));
        foreach (['13:30','14:30','15:30'] as $time) $this->assertTrue($this->hasTime($time));
    }

    public function test_legacy_projection_fields_are_not_a_second_schedule_authority(): void
    {
        $this->blocks([['Monday','09:00','10:00']]);
        DB::table('class_offerings')->where('id',$this->offering->id)->update(['day_of_week'=>'Tuesday','start_time'=>'13:00:00','end_time'=>'16:00:00']);
        $this->assertTrue($this->hasTime('14:00'));
        $this->assertSame(6,$this->slots()->count());
    }

    public function test_missing_normalized_blocks_fail_closed_for_relevant_active_classes(): void
    {
        $this->blocks([]);
        $this->assertCount(0,$this->slots());
        $this->assertCount(0,$this->scheduler->previewFacultySlots($this->faculty->id,100));
        $this->offering->update(['status'=>'inactive']);
        $this->assertSame(6,$this->slots()->count());
    }

    public function test_inactive_offering_blocks_and_inactive_or_out_of_date_terms_are_excluded(): void
    {
        $this->offering->update(['status'=>'inactive']);
        $this->assertTrue($this->hasTime('14:00'));
        $this->offering->update(['status'=>'active']);
        $term=$this->offering->term;
        $term->update(['is_active'=>false]);
        $this->assertTrue($this->hasTime('14:00'));
        $term->update(['is_active'=>true,'start_date'=>'2026-09-23','end_date'=>'2026-12-30']);
        $this->assertTrue($this->hasTime('14:00'));
        $term->update(['start_date'=>'2026-08-01','end_date'=>'2026-09-21']);
        $this->assertTrue($this->hasTime('14:00'));
    }

    public function test_malformed_additional_blocks_cannot_make_a_participant_appear_free(): void
    {
        $block=$this->offering->meetings()->where('position',2)->firstOrFail();
        $original=$block->getRawOriginal();
        foreach ([['day_of_week'=>'Unknown'],['start_time'=>'25:00:00'],['end_time'=>'14:00:00'],['end_time'=>'13:00:00'],['position'=>0]] as $invalid) {
            DB::table('class_offering_meetings')->where('id',$block->id)->update($invalid);
            $this->assertCount(0,$this->slots());
            $this->assertCount(0,$this->scheduler->previewFacultySlots($this->faculty->id,100));
            DB::table('class_offering_meetings')->where('id',$block->id)->update($original);
        }
    }

    public function test_term_day_edges_are_inclusive_for_all_blocks(): void
    {
        $term=$this->offering->term;
        $term->update(['start_date'=>'2026-09-22','end_date'=>'2026-09-22']);
        $this->assertFalse($this->hasTime('14:00'));
        $this->assertTrue($this->hasTime('14:30'));
    }

    public function test_dropped_or_unverified_student_enrollment_does_not_block_slots(): void
    {
        $this->studentOnly();
        $item=$this->requestRecord->studyLoadItem;
        $item->update(['enrollment_status'=>'dropped']);
        $this->assertTrue($this->hasTime('14:00'));
        $item->update(['enrollment_status'=>'enrolled']);
        $load=$item->studyLoad;
        $load->update(['verified_at'=>null]);
        $this->assertTrue($this->hasTime('14:00'));
        $load->update(['verified_at'=>now(),'enrollment_status'=>'unverified']);
        $this->assertTrue($this->hasTime('14:00'));
        $load->update(['enrollment_status'=>'officially_enrolled']);
        $this->assertFalse($this->hasTime('14:00'));
    }

    public function test_inactive_or_another_faculty_assignment_does_not_block_the_provider(): void
    {
        $this->facultyOnly();
        $this->studentOnly();
        $this->assertTrue($this->hasTime('14:00'));
        FacultyAssignment::create(['class_offering_id'=>$this->offering->id,'faculty_user_id'=>User::where('email','faculty2@consulta.ai')->sole()->id,
            'assignment_type'=>'instructor','is_active'=>true]);
        $this->assertTrue($this->hasTime('14:00'));
    }

    public function test_new_second_block_invalidates_a_first_proposal_without_partial_writes(): void
    {
        $this->blocks([['Monday','09:00','10:00']]);
        $slot=$this->slots()->firstOrFail();
        $this->offering->meetings()->create(['position'=>2,'day_of_week'=>'Tuesday','start_time'=>'13:00:00','end_time'=>'13:30:00',
            'room_or_link'=>'Fictional lab','delivery_mode'=>'Face-to-face']);
        $this->rejectUnchanged(fn()=>$this->scheduler->propose($this->requestRecord->fresh(),$slot->key,$this->faculty,'First meeting.',0,0));
        $this->assertSame(0,AppointmentSchedule::count());
    }

    public function test_new_second_block_invalidates_follow_up_without_changing_prior_attendance(): void
    {
        $this->blocks([['Monday','09:00','10:00']]);
        $first=$this->scheduler->propose($this->requestRecord->fresh(),$this->slots()->firstOrFail()->key,$this->faculty,'First meeting.',0,0);
        app(CaseLifecycleService::class)->confirm($first,$this->student,$first->revision);
        $first->refresh(); $this->travelTo($first->scheduled_end->copy()->addMinute());
        app(CaseLifecycleService::class)->attendance($first,$this->faculty,'completed','Fictional session completed.',$first->revision);
        $first->refresh(); $before=$first->getRawOriginal();
        $slot=$this->scheduler->recommendFollowUpSlots($this->requestRecord->fresh(),250)->firstOrFail();
        $this->offering->meetings()->create(['position'=>2,'day_of_week'=>'Tuesday','start_time'=>$slot->start->format('H:i:s'),
            'end_time'=>$slot->end->format('H:i:s'),'room_or_link'=>'Fictional lab','delivery_mode'=>'Face-to-face']);
        $this->rejectUnchanged(fn()=>$this->scheduler->proposeFollowUp($this->requestRecord->fresh()->consultationCase,$slot->key,$this->faculty,
            'Review progress in another meeting.',$first->revision,$first->id));
        $this->assertSame($before,$first->fresh()->getRawOriginal());
    }

    public function test_rescheduling_checks_added_blocks_without_replacing_the_current_meeting(): void
    {
        $this->blocks([['Monday','09:00','10:00']]);
        $first=$this->scheduler->propose($this->requestRecord->fresh(),$this->slots()->firstOrFail()->key,$this->faculty,'First meeting.',0,0);
        app(CaseLifecycleService::class)->requestReschedule($first,$this->student,['reason'=>'Another time is needed.','requested_date'=>'2026-09-22','requested_time'=>'14:00'],$first->revision);
        $first->refresh();
        $slot=$this->slots()->firstOrFail();
        $this->assertSame('14:00',$slot->start->format('H:i'));
        $this->offering->meetings()->create(['position'=>2,'day_of_week'=>'Tuesday','start_time'=>'14:00:00','end_time'=>'14:30:00',
            'room_or_link'=>'Fictional lab','delivery_mode'=>'Face-to-face']);
        $this->rejectUnchanged(fn()=>$this->scheduler->propose($this->requestRecord->fresh(),$slot->key,$this->faculty,'Revised meeting.',$first->revision,$first->id));
    }

    public function test_second_block_uses_philippine_day_near_utc_midnight(): void
    {
        $this->travelTo(Carbon::parse('2026-09-23 16:15:00','UTC'));
        FacultyAvailability::query()->update(['is_active'=>false]);
        $this->window('2026-09-24','00:30','02:00');
        $this->blocks([['Monday','09:00','10:00'],['Thursday','00:30','01:00']]);
        $this->assertFalse($this->hasTime('00:30','2026-09-24'));
        $slot=$this->slots()->firstOrFail();
        $this->assertSame('2026-09-24 01:00',$slot->start->format('Y-m-d H:i'));
        $this->assertSame('2026-09-23 17:00',$slot->start->copy()->utc()->format('Y-m-d H:i'));
    }
}
