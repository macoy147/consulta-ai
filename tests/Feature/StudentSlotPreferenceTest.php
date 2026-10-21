<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, AppointmentSchedule, ClassOffering, ClassOfferingMeeting, ConsultationRequest, FacultyAssignment, FacultyAvailability, SchedulingPolicy, StudyLoad, StudyLoadItem, User};
use App\Services\{ConsultationRequestService, StudentSlotPreferenceService};
use App\Support\SchoolTime;
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentSlotPreferenceTest extends TestCase
{
    use RefreshDatabase;
    private User $student;
    private User $faculty;
    private StudyLoadItem $item;
    private FacultyAvailability $window;
    private string $day = '2026-10-08';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-28 00:00:00','UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        $this->student=User::where('email','student@consulta.ai')->sole();
        $this->item=StudyLoadItem::whereHas('studyLoad',fn ($query)=>$query->where('student_user_id',$this->student->id))->firstOrFail();
        $this->faculty=$this->item->classOffering->activeFacultyAssignment->faculty;
        ClassOfferingMeeting::query()->update(['day_of_week'=>'Sunday','start_time'=>'07:00:00','end_time'=>'08:00:00']);
        FacultyAvailability::query()->update(['is_active'=>false]);
        $this->window=FacultyAvailability::create(['staff_user_id'=>$this->faculty->id,'availability_type'=>'specific_date',
            'available_date'=>$this->day,'start_time'=>'09:00:00','end_time'=>'11:00:00','slot_duration_minutes'=>30,
            'mode'=>'Online','location_or_link'=>'https://private.example.test/meeting','is_active'=>true]);
    }

    private function preview(?string $date=null, string $mode='Either'): array
    {
        return app(StudentSlotPreferenceService::class)->preview($this->student,$this->item->id,$date??$this->day,$mode);
    }

    private function payload(?array $slot=null): array
    {
        $data=['study_load_item_id'=>$this->item->id,'concern_title'=>'Review our project outline',
            'concern_description'=>'Please help review the outline for our academic project.', 'preferred_mode'=>'Either','privacy_acknowledgment'=>'1'];
        if ($slot) $data+=['preferred_slot_selection'=>$slot['selection'],'preferred_date'=>substr($slot['start'],0,10),'preferred_time'=>substr($slot['start'],11,5)];
        if ($slot) $data['preferred_mode']=$slot['mode'];
        return $data;
    }

    private function counts(): array
    {
        return collect(['consultation_requests','consultation_cases','routing_decisions','ai_assessments','system_notifications','audit_logs','appointments','availability_slots'])
            ->mapWithKeys(fn ($table)=>[$table=>DB::table($table)->count()])->all();
    }

    private function refuses(callable $operation, string $field='preferred_slot_selection'): void
    {
        $before=$this->counts();
        try { $operation(); $this->fail('Invalid selected preference accepted.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey($field,$error->errors()); }
        $this->assertSame($before,$this->counts());
    }

    public function test_open_preview_is_private_read_only_and_selected_submission_is_only_a_preference(): void
    {
        $before=$this->counts();$result=$this->preview();
        $this->assertSame($before,$this->counts());$this->assertCount(4,$result['slots']);$this->assertFalse($result['truncated']);
        $this->assertSame(['selection','start','end','mode'],array_keys($result['slots'][0]));
        $this->assertStringNotContainsString('private.example.test',json_encode($result));
        $saved=app(ConsultationRequestService::class)->submit($this->student,$this->payload($result['slots'][0]));
        $this->assertSame($this->faculty->id,$saved->assigned_faculty_id);
        $this->assertSame($this->day,$saved->preferred_date->toDateString());
        $this->assertSame('09:00',substr($saved->preferred_time,0,5));$this->assertSame('Online',$saved->preferred_mode);
        $this->assertSame('submitted',$saved->request_status);$this->assertSame($this->item->id,$saved->study_load_item_id);
        $after=$this->counts();$this->assertSame($before['appointments'],$after['appointments']);$this->assertSame($before['availability_slots'],$after['availability_slots']);
        $this->assertSame($before['consultation_cases']+1,$after['consultation_cases']);
        $this->assertStringNotContainsString($result['slots'][0]['selection'],DB::table('audit_logs')->orderByDesc('id')->first()->facts);
    }

    public static function staleChanges(): array { return array_map(fn ($value)=>[$value],['policy','window_mode','window_duration','window_deleted','load_revision','offering_revision','teacher','dropped','tamper','expired','wrong_mode','wrong_time','cross_student','cross_instance','old_key']); }

    #[DataProvider('staleChanges')]
    public function test_changed_or_forged_selection_is_refused_atomically(string $change): void
    {
        $slot=$this->preview()['slots'][0];$data=$this->payload($slot);
        switch ($change) {
            case 'policy': SchedulingPolicy::whereKey(1)->increment('revision');break;
            case 'window_mode':$this->window->update(['mode'=>'Face-to-face']);break;
            case 'window_duration':$this->window->update(['slot_duration_minutes'=>20]);break;
            case 'window_deleted':$this->window->delete();break;
            case 'load_revision':$this->item->studyLoad->increment('enrollment_revision');break;
            case 'offering_revision':$this->item->classOffering->increment('schedule_revision');break;
            case 'teacher':$this->item->classOffering->activeFacultyAssignment->update(['faculty_user_id'=>User::where('email','faculty2@consulta.ai')->value('id')]);break;
            case 'dropped':$this->item->update(['enrollment_status'=>'dropped']);break;
            case 'tamper':$data['preferred_slot_selection'][50]=$data['preferred_slot_selection'][50]==='A'?'B':'A';break;
            case 'expired':$this->travel(15)->minutes();break;
            case 'wrong_mode':$data['preferred_mode']='Either';break;
            case 'wrong_time':$data['preferred_time']='09:30';break;
            case 'cross_student':$this->student=User::where('email','student2@consulta.ai')->sole();break;
            case 'cross_instance':config(['session.cookie'=>'other_app_cookie']);break;
            case 'old_key':config(['app.previous_keys'=>[config('app.key')],'app.key'=>'base64:'.base64_encode(str_repeat('k',32))]);break;
        }
        $this->refuses(fn()=>app(ConsultationRequestService::class)->submit($this->student,$data));
    }

    public function test_office_override_rejects_selection_but_explicit_manual_submission_keeps_routing(): void
    {
        $data=$this->payload($this->preview()['slots'][0]);$data['concern_title']='Personal support request';
        $data['concern_description']='I need personal support with a family problem affecting my studies.';
        $this->refuses(fn()=>app(ConsultationRequestService::class)->submit($this->student,$data));
        unset($data['preferred_slot_selection']);$saved=app(ConsultationRequestService::class)->submit($this->student,$data);
        $this->assertSame(User::ROLE_GUIDANCE_SAO,$saved->faculty->role);
    }

    public function test_every_student_and_faculty_meeting_block_is_used_and_missing_blocks_fail_closed(): void
    {
        $offering=$this->item->classOffering;
        $offering->meetings()->create(['position'=>2,'day_of_week'=>'Thursday','start_time'=>'09:30','end_time'=>'10:00','delivery_mode'=>'Face-to-face']);
        $this->assertSame(['09:00','10:00','10:30'],array_map(fn ($slot)=>substr($slot['start'],11),$this->preview()['slots']));
        $offering->meetings()->delete();$this->assertSame([],$this->preview()['slots']);
    }

    public function test_actual_booking_overlap_is_checked_again_before_selected_submission(): void
    {
        $slot=$this->preview()['slots'][0];
        $case=ConsultationRequest::where('student_id',$this->student->id)->firstOrFail()->consultationCase;
        AppointmentSchedule::create(['consultation_case_id'=>$case->id,'meeting_number'=>7,'student_id'=>$this->student->id,
            'provider_user_id'=>$this->faculty->id,'proposed_by'=>$this->faculty->id,'scheduled_start'=>SchoolTime::utc(SchoolTime::at($this->day,'09:15')),
            'scheduled_end'=>SchoolTime::utc(SchoolTime::at($this->day,'09:45')),'status'=>'confirmed','mode'=>'Online']);
        $this->assertSame(['10:00','10:30'],array_map(fn ($slot)=>substr($slot['start'],11),$this->preview()['slots']));
        $this->refuses(fn()=>app(ConsultationRequestService::class)->submit($this->student,$this->payload($slot)));
    }

    public static function malformedWindows(): array { return [[0,'09:00','11:00'],[20,'09:00:01','11:00'],[30,'12:00','11:00'],[30,'broken','11:00']]; }
    #[DataProvider('malformedWindows')]
    public function test_malformed_windows_do_not_loop_or_round(int $duration,string $start,string $end): void
    {
        $this->window->update(['slot_duration_minutes'=>$duration,'start_time'=>$start,'end_time'=>$end]);
        $this->assertSame([],$this->preview()['slots']);
    }

    public function test_twenty_minute_windows_and_saved_duration_ignore_default_menu(): void
    {
        $this->window->update(['slot_duration_minutes'=>20]);$result=$this->preview();$this->assertCount(6,$result['slots']);
        $this->assertSame('09:20',substr($result['slots'][0]['end'],11));
        $saved=app(ConsultationRequestService::class)->submit($this->student,$this->payload($result['slots'][0]));$this->assertSame('submitted',$saved->request_status);
    }

    public static function rawWindowFailures(): array
    {
        return [['slot_duration_minutes',20.5],['slot_duration_minutes','20bad'],['available_date','2026-02-30'],
            ['effective_from','not-a-date'],['effective_until','2026-13-01'],['available_date','2026-10-08 00:00:01']];
    }

    #[DataProvider('rawWindowFailures')]
    public function test_malformed_raw_legacy_values_are_excluded_without_casting_or_exceptions(string $field,mixed $value): void
    {
        DB::table('availability_slots')->where('id',$this->window->id)->update([$field=>$value]);
        $this->assertSame([],$this->preview()['slots']);
    }

    public function test_expiry_clock_is_rechecked_after_category_read_wait(): void
    {
        $data=$this->payload($this->preview()['slots'][0]);$changed=false;
        DB::listen(function ($query) use (&$changed) { if (!$changed && str_contains($query->sql,'concern_categories') && str_contains($query->sql,'category_code')) { $changed=true;$this->travel(16)->minutes(); } });
        $this->refuses(fn()=>app(ConsultationRequestService::class)->submit($this->student,$data));$this->assertTrue($changed);
    }

    public function test_slot_has_no_reservation_and_same_time_can_be_preferred_twice(): void
    {
        $slot=$this->preview()['slots'][0];$before=AppointmentSchedule::count();
        $first=app(ConsultationRequestService::class)->submit($this->student,$this->payload($slot));
        $second=app(ConsultationRequestService::class)->submit($this->student,$this->payload($slot));
        $this->assertNotSame($first->id,$second->id);$this->assertSame($first->preferred_time,$second->preferred_time);
        $this->assertSame($before,AppointmentSchedule::count());
    }

    public static function futureConflictOwners(): array { return [['student'],['faculty']]; }
    #[DataProvider('futureConflictOwners')]
    public function test_conflicts_include_other_terms_covering_proposed_day(string $owner): void
    {
        $current=$this->item->studyLoad->term;$current->update(['end_date'=>'2026-09-30']);
        $future=AcademicTerm::create(['term_name'=>'Future fictional term','academic_year'=>'2026-2027','semester'=>'Second',
            'start_date'=>'2026-10-01','end_date'=>'2026-11-30','is_active'=>true]);
        $offering=$this->item->classOffering->replicate();$offering->fill(['academic_term_id'=>$future->id,'edp_code'=>'NEXT991'])->save();
        $offering->meetings()->create(['position'=>1,'day_of_week'=>'Thursday','start_time'=>'09:00','end_time'=>'09:30','delivery_mode'=>'Face-to-face']);
        if ($owner==='student') {
            $load=$this->item->studyLoad->replicate();$load->academic_term_id=$future->id;$load->save();
            StudyLoadItem::create(['study_load_id'=>$load->id,'class_offering_id'=>$offering->id,'enrollment_status'=>'enrolled']);
        } else {
            FacultyAssignment::create(['class_offering_id'=>$offering->id,'faculty_user_id'=>$this->faculty->id,'assignment_type'=>'instructor','is_active'=>true]);
        }
        $this->assertSame(['09:30','10:00','10:30'],array_map(fn ($slot)=>substr($slot['start'],11),$this->preview()['slots']));
    }

    public function test_proposal_horizon_and_exact_day_precede_recommendation_cap(): void
    {
        for ($offset=1;$offset<=5;$offset++) FacultyAvailability::create(['staff_user_id'=>$this->faculty->id,'availability_type'=>'specific_date',
            'available_date'=>SchoolTime::today()->addDays($offset)->toDateString(),'start_time'=>'08:00','end_time'=>'23:00',
            'slot_duration_minutes'=>15,'mode'=>'Online','is_active'=>true]);
        $request=ConsultationRequest::where('student_id',$this->student->id)->where('assigned_faculty_id',$this->faculty->id)->firstOrFail();
        $this->assertGreaterThan(250,app(\App\Services\SmartSchedulingService::class)->recommendSlots($request,1000)->count());
        $result=$this->preview();$this->assertCount(4,$result['slots']);
        $saved=app(ConsultationRequestService::class)->submit($this->student,$this->payload($result['slots'][0]));
        $this->assertSame($this->day,$saved->preferred_date->toDateString());
        $last=SchoolTime::today()->addDays(28)->toDateString();$this->window->update(['available_date'=>$last]);
        $this->assertCount(4,$this->preview($last)['slots']);
        $this->refuses(fn()=>$this->preview(SchoolTime::today()->addDays(29)->toDateString()),'date');
    }

    public function test_current_time_is_rechecked_after_last_preview_lock_read_and_uses_philippine_today(): void
    {
        $this->travelTo(Carbon::parse('2026-09-27 16:00:00','UTC'));
        $this->day='2026-09-28';$this->window->update(['available_date'=>$this->day,'start_time'=>'00:15','end_time'=>'00:45']);
        $this->assertCount(1,$this->preview()['slots']);$changed=false;
        DB::listen(function ($query) use (&$changed) { if (!$changed && str_contains($query->sql,'appointments') && str_contains($query->sql,'scheduled_start')
            && str_contains($query->sql,'order by')) { $changed=true;$this->travel(16)->minutes(); } });
        $this->assertSame([],$this->preview()['slots']);$this->assertTrue($changed);
    }

    public function test_read_context_has_no_academic_writes_and_enumeration_has_no_sql(): void
    {
        DB::transaction(function () {
            $users=User::whereKey([$this->student->id,$this->faculty->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $terms=AcademicTerm::orderBy('id')->sharedLock()->get();
            $context=app(StudentSlotPreferenceService::class)->contextLocked($this->student,$this->item->id,$users,$terms,$this->day);
            DB::enableQueryLog();DB::flushQueryLog();
            $slots=app(\App\Services\SmartSchedulingService::class)->availablePreferenceSlots($context,SchoolTime::now());
            $queries=DB::getQueryLog();DB::disableQueryLog();$this->assertCount(4,$slots);$this->assertSame([],$queries);
        });
    }

    public function test_missing_first_meeting_and_fractional_position_never_imply_free_time(): void
    {
        $meeting=$this->item->classOffering->meetings()->firstOrFail();
        DB::table('class_offering_meetings')->where('id',$meeting->id)->update(['position'=>2]);
        $this->assertSame([],$this->preview()['slots']);
        DB::table('class_offering_meetings')->where('id',$meeting->id)->update(['position'=>1.5]);
        $this->assertSame([],$this->preview()['slots']);
    }
}
