<?php

namespace Tests\Feature;

use App\Models\{AppointmentSchedule, ClassOffering, ConsultationCase, ConsultationRequest, FacultyAssignment, FacultyAvailability, StudyLoadItem, User};
use App\Services\{CaseLifecycleService, SchedulingPolicyService, SmartSchedulingService};
use App\Support\SchoolTime;
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FollowUpDateSelectionTest extends TestCase
{
    use RefreshDatabase;

    private ConsultationRequest $requestRecord;
    private ConsultationCase $caseRecord;
    private AppointmentSchedule $head;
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
        $this->faculty = $this->requestRecord->faculty;
        $this->approveIntakeFixture($this->requestRecord);
        $this->requestRecord->update(['request_status'=>'completed', 'reviewed_at'=>now(), 'reviewed_by'=>$this->faculty->id]);
        $this->caseRecord = $this->requestRecord->consultationCase;
        $this->head = AppointmentSchedule::create([
            'consultation_case_id'=>$this->caseRecord->id, 'meeting_number'=>1,
            'student_id'=>$this->requestRecord->student_id, 'provider_user_id'=>$this->faculty->id, 'proposed_by'=>$this->faculty->id,
            'scheduled_start'=>now()->subDays(2), 'scheduled_end'=>now()->subDays(2)->addMinutes(30),
            'mode'=>'Face-to-face', 'status'=>'completed', 'completed_at'=>now()->subDay(),
        ])->fresh();
        $this->caseRecord->update(['current_appointment_id'=>$this->head->id, 'case_status'=>'in_progress']);
        $this->scheduler = app(SmartSchedulingService::class);
    }

    private function window(int $offset, string $start='13:00', string $end='13:30', int $duration=30, array $extra=[]): FacultyAvailability
    {
        return FacultyAvailability::create(array_replace([
            'staff_user_id'=>$this->faculty->id, 'availability_type'=>'specific_date',
            'available_date'=>SchoolTime::today()->addDays($offset)->toDateString(),
            'start_time'=>$start, 'end_time'=>$end, 'slot_duration_minutes'=>$duration,
            'mode'=>'Face-to-face', 'location_or_link'=>'Fictional follow-up room', 'is_active'=>true,
        ], $extra));
    }

    private function slots(?string $date=null, int $limit=8): \Illuminate\Support\Collection
    {
        return $this->scheduler->recommendFollowUpSlots($this->requestRecord->fresh(), $limit, $date);
    }

    private function propose(string $key, ?User $actor=null): AppointmentSchedule
    {
        return $this->scheduler->proposeFollowUp($this->caseRecord->fresh(), $key, $actor ?? $this->faculty,
            'Review the completed practice exercises.', $this->head->revision, $this->head->id);
    }

    private function state(): array
    {
        $state=[];
        foreach (['appointments','consultation_cases','consultation_requests','case_events','system_notifications','audit_logs'] as $table) {
            $state[$table]=DB::table($table)->orderBy('id')->get()->map(fn ($row)=>(array)$row)->all();
        }
        return $state;
    }

    private function rejectUnchanged(callable $action, int $status=422): void
    {
        $before=$this->state();
        try { $action(); $this->fail('The unavailable or unauthorized follow-up must reject.'); }
        catch (HttpException $error) { $this->assertSame($status,$error->getStatusCode()); }
        $this->assertSame($before,$this->state());
    }

    private function changePolicy(array $values): void
    {
        $service=app(SchedulingPolicyService::class);$policy=$service->current();
        $service->save(User::where('role','admin')->sole(),array_replace($policy->only([
            'availability_preview_days','appointment_suggestion_days','default_slot_duration_minutes','appointment_reminder_hours','revision',
        ])+['allowed_weekdays'=>$service->allowedDays($policy)],$values));
    }

    public function test_default_follow_ups_sort_before_limiting_across_reversed_windows(): void
    {
        $this->window(3,'09:00','17:00');
        $earlier=$this->window(1,'13:00','14:00');
        $slots=$this->slots();
        $this->assertCount(8,$slots);
        $this->assertSame($earlier->id,$slots[0]->availability_id);
        $this->assertSame(['2026-09-22 13:00','2026-09-22 13:30','2026-09-24 09:00'],
            $slots->take(3)->map(fn ($slot)=>$slot->start->format('Y-m-d H:i'))->all());
    }

    public function test_recurring_windows_and_identical_starts_have_stable_end_and_id_order(): void
    {
        $long=$this->window(1,'13:00','14:00',60);
        $first=$this->window(1,'13:00','13:30');
        $second=$this->window(1,'13:00','13:30',30,['availability_type'=>'recurring','day_of_week'=>'Tuesday','available_date'=>null]);
        $this->assertSame([$first->id,$second->id,$long->id],$this->slots('2026-09-22')->pluck('availability_id')->all());
    }

    public function test_exact_day_filter_precedes_limit_and_does_not_use_initial_preferences(): void
    {
        $this->requestRecord->update(['preferred_date'=>'2026-09-22','preferred_time'=>'13:00','preferred_mode'=>'Online']);
        $this->window(1,'13:00','17:00');$chosen=$this->window(8,'10:00','11:00');
        $before=$this->state();$slots=$this->slots('2026-09-29',1);
        $this->assertSame($chosen->id,$slots->sole()->availability_id);
        $this->assertSame('2026-09-29 10:00',$slots->sole()->start->format('Y-m-d H:i'));
        $this->assertSame(100,$slots->sole()->score);$this->assertSame($before,$this->state());
    }

    public function test_today_excludes_elapsed_slots_and_last_horizon_day_is_inclusive(): void
    {
        $this->window(0,'07:30','09:00');$this->window(28);
        $this->assertSame(['08:30'],$this->slots('2026-09-21')->map(fn ($slot)=>$slot->start->format('H:i'))->all());
        $this->assertSame('2026-10-19',$this->slots('2026-10-19')->sole()->start->toDateString());
    }

    public function test_school_day_boundaries_do_not_follow_utc_calendar_date(): void
    {
        $this->travelTo(Carbon::parse('2026-09-21 17:00:00','UTC'));
        $this->window(0,'01:00','02:00');
        $this->assertSame('2026-09-22 01:30',$this->slots('2026-09-22')->sole()->start->format('Y-m-d H:i'));
    }

    #[DataProvider('invalidDates')]
    public function test_invalid_explicit_day_has_a_specific_error_without_fallback(string $date): void
    {
        $this->window(1);$before=$this->state();
        try { $this->slots($date);$this->fail('Invalid date must not fall back to another day.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('follow_up_date',$error->errors()); }
        $this->assertSame($before,$this->state());
    }

    public static function invalidDates(): array
    {
        return array_map(fn ($date)=>[$date],['','tomorrow','2026-9-22','2026-09-22 13:00','2026-02-30',
            '2026-09-20','2026-10-20','0000-01-01','2026-09-22Z']);
    }

    public function test_valid_empty_or_disabled_day_returns_no_alternate_day(): void
    {
        $this->window(1);$this->window(6);
        $this->assertTrue($this->slots('2026-09-23')->isEmpty());
        $this->assertSame('Sunday',$this->slots('2026-09-27')->sole()->start->format('l'));
        $this->changePolicy(['allowed_weekdays'=>['Tuesday']]);
        $this->assertTrue($this->slots('2026-09-27')->isEmpty());
        $this->assertSame('2026-09-22',$this->slots()->sole()->start->toDateString());
    }

    public function test_selected_day_after_more_than_250_earlier_slots_can_be_proposed_and_confirmed(): void
    {
        foreach ([1,2,3] as $day) $this->window($day,'00:00','22:00',15);
        $target=$this->window(4);
        $earlier=$this->slots(null,250);
        $this->assertCount(250,$earlier);
        $this->assertFalse($earlier->contains('availability_id',$target->id));
        $old=$this->head->getRawOriginal();
        $next=$this->propose('ph1|'.$target->id.'|202609251300')->fresh();
        $this->assertSame('2026-09-25 13:00',$next->local_scheduled_start->format('Y-m-d H:i'));
        $this->assertSame('pending_student_confirmation',$next->status);
        $this->assertSame(2,$next->meeting_number);$this->assertNull($next->student_confirmed_at);
        $this->assertSame($old,$this->head->fresh()->getRawOriginal());
        app(CaseLifecycleService::class)->confirm($next,$this->requestRecord->student,$next->revision);
        $this->assertSame('confirmed',$next->fresh()->status);
    }

    #[DataProvider('invalidKeys')]
    public function test_noncanonical_candidate_key_is_rejected_without_writes(string $key): void
    {
        $this->window(1);$this->rejectUnchanged(fn ()=>$this->propose($key));
    }

    public static function invalidKeys(): array
    {
        return array_map(fn ($key)=>[$key],['','ph1|0|202609221300','ph1|01|202609221300',
            'ph1|-1|202609221300','ph1|99999999999999999999999999|202609221300','ph1|1|202602301300',
            'ph1|1|202609222400','ph1|1|202609221360','ph1|1|202609221300x','ph1|1|202609221300\n']);
    }

    public function test_valid_key_still_requires_exact_window_time_current_owner_and_effective_day(): void
    {
        $window=$this->window(1);$key=$this->slots('2026-09-22')->sole()->key;
        foreach (['ph1|'.$window->id.'|202609221315','ph1|'.$window->id.'|202609231300','ph1|999999|202609221300'] as $invalid) {
            $this->rejectUnchanged(fn ()=>$this->propose($invalid));
        }
        foreach ([['is_active'=>false],['staff_user_id'=>User::where('email','faculty2@consulta.ai')->sole()->id],
            ['effective_from'=>'2026-09-23'],['effective_until'=>'2026-09-21']] as $change) {
            $old=$window->getRawOriginal();$window->update($change);
            $this->rejectUnchanged(fn ()=>$this->propose($key));$window->forceFill($old)->save();
        }
    }

    public function test_key_parsing_occurs_after_actor_and_lifecycle_authorization(): void
    {
        $this->rejectUnchanged(fn ()=>$this->propose('invalid',User::where('role','admin')->sole()),403);
        $this->caseRecord->update(['case_status'=>'closed','closed_at'=>now()]);
        $this->rejectUnchanged(fn ()=>$this->propose('invalid'));
    }

    #[DataProvider('invalidActors')]
    public function test_current_locked_participant_must_be_an_active_faculty_without_late_user_lookup(string $condition): void
    {
        $this->window(1);$key=$this->slots('2026-09-22')->sole()->key;
        $actor=$this->faculty;
        if ($condition==='missing') $actor=(new User)->forceFill(['id'=>999999,'role'=>User::ROLE_FACULTY,'account_status'=>'active']);
        elseif ($condition==='outsider') $actor=User::where('email','faculty2@consulta.ai')->sole();
        elseif ($condition==='student') $actor=$this->requestRecord->student;
        else DB::table('users')->where('id',$actor->id)->update(match ($condition) {
            'inactive'=>['account_status'=>'inactive'],
            'deleted'=>['deleted_at'=>now()],
            'role'=>['role'=>User::ROLE_DEAN],
        });
        DB::flushQueryLog();DB::enableQueryLog();
        try {
            $this->rejectUnchanged(fn ()=>$this->propose($key,$actor),403);
            $userReads=array_values(array_filter(DB::getQueryLog(),fn ($query)=>
                preg_match('/\bfrom\s+["`]?users["`]?\s/i',$query['query'])===1));
        } finally { DB::disableQueryLog(); }
        // Only the ordered participant read may acquire user locks; no outsider can be locked later.
        $this->assertCount(1,$userReads);
        if (in_array($condition,['missing','outsider'],true)) $this->assertNotContains($actor->id,$userReads[0]['bindings']);
    }

    public static function invalidActors(): array
    {
        return [['missing'],['inactive'],['deleted'],['role'],['outsider'],['student']];
    }

    #[DataProvider('participantKinds')]
    public function test_new_verified_participant_class_conflict_invalidates_displayed_follow_up(string $participant): void
    {
        $this->window(1);$key=$this->slots('2026-09-22')->sole()->key;
        $offering=$this->requestRecord->studyLoadItem->classOffering;
        if ($participant==='student') FacultyAssignment::where('class_offering_id',$offering->id)->update(['is_active'=>false]);
        else StudyLoadItem::where('class_offering_id',$offering->id)->update(['enrollment_status'=>'dropped']);
        $offering->meetings()->delete();
        $offering->meetings()->create(['position'=>1,'day_of_week'=>'Tuesday','start_time'=>'13:00:00','end_time'=>'13:30:00',
            'delivery_mode'=>'Face-to-face','room_or_link'=>'Fictional class']);
        $offering->update(['status'=>'active']);
        $this->assertTrue($this->slots('2026-09-22')->isEmpty());
        $this->rejectUnchanged(fn ()=>$this->propose($key));
    }

    public static function participantKinds(): array { return [['student'],['faculty']]; }

    public function test_new_competing_appointment_invalidates_displayed_follow_up(): void
    {
        $this->window(1);$slot=$this->slots('2026-09-22')->sole();
        $request=$this->requestRecord->replicate();$request->request_number='FOLLOW-OTHER';$request->save();
        $case=$this->caseRecord->replicate();$case->fill(['consultation_request_id'=>$request->id,'case_number'=>'FOLLOW-OTHER','current_appointment_id'=>null])->save();
        $meeting=$this->head->replicate();$meeting->fill(['consultation_case_id'=>$case->id,'status'=>'confirmed','completed_at'=>null,
            'scheduled_start'=>SchoolTime::utc($slot->start),'scheduled_end'=>SchoolTime::utc($slot->end)])->save();
        $case->update(['current_appointment_id'=>$meeting->id]);
        $this->assertTrue($this->slots('2026-09-22')->isEmpty());$this->rejectUnchanged(fn ()=>$this->propose($slot->key));
    }

    public function test_initial_consultation_preference_ranking_is_unchanged(): void
    {
        $this->window(1);$preferred=$this->window(3);
        $this->requestRecord->update(['preferred_date'=>'2026-09-24','preferred_time'=>'13:00','preferred_mode'=>'Face-to-face']);
        $initial=$this->scheduler->recommendSlots($this->requestRecord->fresh(),1)->sole();
        $this->assertSame($preferred->id,$initial->availability_id);$this->assertSame(140,$initial->score);
        $this->assertSame('2026-09-22',$this->slots(null,1)->sole()->start->toDateString());
    }
}
