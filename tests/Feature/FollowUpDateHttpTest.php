<?php

namespace Tests\Feature;

use App\Models\{AppointmentSchedule, ClassOffering, ConsultationCase, ConsultationRequest, FacultyAvailability, Referral, RequestClarification, User};
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FollowUpDateHttpTest extends TestCase
{
    use RefreshDatabase;

    private User $faculty;
    private User $student;
    private ConsultationCase $case;
    private ConsultationRequest $record;
    private AppointmentSchedule $head;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 00:00:00', 'UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        config(['session_transcription.enabled'=>false]);
        ClassOffering::query()->update(['status'=>'inactive']);
        FacultyAvailability::query()->update(['is_active'=>false]);
        $this->record = ConsultationRequest::where('request_number','CR-DEMO-001')->sole();
        $this->faculty = $this->record->faculty;
        $this->student = $this->record->student;
        $this->approveIntakeFixture($this->record);
        $this->record->update(['request_status'=>'completed','reviewed_at'=>now(),'reviewed_by'=>$this->faculty->id]);
        $this->case = $this->record->consultationCase;
        $this->head = AppointmentSchedule::create(['consultation_case_id'=>$this->case->id,'meeting_number'=>1,
            'student_id'=>$this->student->id,'provider_user_id'=>$this->faculty->id,'proposed_by'=>$this->faculty->id,
            'scheduled_start'=>now()->subDays(2),'scheduled_end'=>now()->subDays(2)->addMinutes(30),
            'mode'=>'Face-to-face','status'=>'completed','completed_at'=>now()->subDay()])->fresh();
        $this->case->update(['current_appointment_id'=>$this->head->id,'case_status'=>'in_progress']);
        $this->actingAs($this->faculty);
    }

    private function window(string $date, string $start='13:00', string $end='14:00'): FacultyAvailability
    {
        return FacultyAvailability::create(['staff_user_id'=>$this->faculty->id,'availability_type'=>'specific_date',
            'available_date'=>$date,'start_time'=>$start,'end_time'=>$end,'slot_duration_minutes'=>30,
            'mode'=>'Face-to-face','location_or_link'=>'Fictional follow-up room','is_active'=>true]);
    }

    private function snapshot(): array
    {
        $state=[];
        foreach (['appointments','consultation_cases','consultation_requests','case_events','audit_logs','system_notifications','availability_slots'] as $table) {
            $state[$table]=DB::table($table)->orderBy('id')->get()->map(fn($row)=>(array)$row)->all();
        }
        return $state;
    }

    public function test_default_and_exact_day_are_chronological_and_read_only(): void
    {
        $later=$this->window('2026-09-24');$earlier=$this->window('2026-09-22');$before=$this->snapshot();
        $page=$this->get(route('faculty.cases.show',$this->case))->assertOk();
        $page->assertSee('id="follow-up-date"',false)->assertSee('min="2026-09-21"',false)->assertSee('max="2026-10-19"',false);
        $keys=$page->viewData('followUpCandidates')->pluck('key')->all();
        $this->assertSame('ph1|'.$earlier->id.'|202609221300',$keys[0]);
        $selected=$this->get(route('faculty.cases.show',[$this->case,'follow_up_date'=>'2026-09-24']))->assertOk();
        $this->assertSame(['2026-09-24'],$selected->viewData('followUpCandidates')->map(fn($slot)=>$slot->start->toDateString())->unique()->values()->all());
        $selected->assertSee('value="2026-09-24"',false)->assertDontSee('ph1|'.$earlier->id.'|202609221300',false);
        $this->assertCount(2,$selected->viewData('followUpCandidates'));
        $this->assertSame($before,$this->snapshot());
    }

    public function test_empty_day_has_one_status_and_cannot_silently_use_another_day(): void
    {
        $this->window('2026-09-22');$before=$this->snapshot();
        $page=$this->get(route('faculty.cases.show',[$this->case,'follow_up_date'=>'2026-09-23']))->assertOk();
        $page->assertSee('No conflict-free times on this date.')->assertSee('value="2026-09-23"',false);
        $this->assertCount(0,$page->viewData('followUpCandidates'));
        $this->assertSame(1,substr_count($page->getContent(),'No conflict-free times'));
        $this->assertMatchesRegularExpression('/<button[^>]*disabled[^>]*>Propose follow-up<\/button>/',$page->getContent());
        $this->assertSame($before,$this->snapshot());
    }

    #[DataProvider('invalidDates')]
    public function test_invalid_date_stays_on_case_page_without_fallback_or_writes(mixed $date): void
    {
        $this->window('2026-09-22');$before=$this->snapshot();
        $page=$this->get(route('faculty.cases.show',[$this->case,'follow_up_date'=>$date]))->assertOk();
        $page->assertSee('id="follow-up-date-error"',false)->assertSee('aria-invalid="true"',false);
        $this->assertCount(0,$page->viewData('followUpCandidates'));
        $this->assertSame($before,$this->snapshot());
    }

    public static function invalidDates(): array
    {
        return [['2026-02-30'],['2026-9-22'],['2026-09-20'],['2026-10-20'],[['2026-09-22']],['<script>alert(1)</script>']];
    }

    public function test_final_allowed_day_is_selectable_and_still_needs_student_confirmation(): void
    {
        $window=$this->window('2026-10-19');$headBefore=$this->head->getRawOriginal();
        $page=$this->get(route('faculty.cases.show',[$this->case,'follow_up_date'=>'2026-10-19']))->assertOk();
        $key=$page->viewData('followUpCandidates')->first()->key;
        $this->post(route('faculty.cases.appointments.store',$this->case),['candidate_key'=>$key,
            'reason'=>'Review the agreed academic work.','appointment_revision'=>$this->head->revision,'current_appointment_id'=>$this->head->id])
            ->assertRedirect(route('faculty.cases.show',$this->case))->assertSessionHasNoErrors();
        $next=$this->case->fresh()->appointment;
        $this->assertSame('pending_student_confirmation',$next->status);
        $this->assertSame(2,$next->meeting_number);
        $this->assertSame('2026-10-19 13:00',$next->local_scheduled_start->format('Y-m-d H:i'));
        $this->assertSame($headBefore,$this->head->fresh()->getRawOriginal());
    }

    public function test_other_roles_and_referral_recipients_cannot_use_date_controls(): void
    {
        $this->window('2026-09-22');
        foreach (['student'=>'student','dean'=>'dean'] as $role=>$route) {
            $actor=User::where('role',$role)->firstOrFail();$this->actingAs($actor);
            $this->get(route($route.'.cases.show',[$this->case,'follow_up_date'=>'2026-09-22']))->assertOk()->assertDontSee('id="follow-up-date"',false);
        }
        $guidance=User::where('role',User::ROLE_GUIDANCE_SAO)->sole();
        Referral::create(['referral_number'=>'RF-FOLLOWUP-DATE','consultation_case_id'=>$this->case->id,'referred_by'=>$this->faculty->id,
            'target_role'=>$guidance->role,'target_user_id'=>$guidance->id,'reason'=>'Private referral text.',
            'minimum_necessary_summary'=>'Fictional shared referral.','status'=>'accepted','referred_at'=>now()]);
        $this->actingAs($guidance);
        $this->get(route('guidance.cases.show',[$this->case,'follow_up_date'=>['bad']]))->assertOk()->assertDontSee('id="follow-up-date"',false)->assertDontSee('follow-up-date-error');
        foreach (['faculty2@consulta.ai','admin@consulta.ai'] as $email) {
            $this->actingAs(User::where('email',$email)->sole());
            $this->get(route('faculty.cases.show',$this->case))->assertForbidden();
        }
    }

    public function test_date_controls_require_the_actual_completed_provider(): void
    {
        $this->head->update(['provider_user_id'=>User::where('email','faculty2@consulta.ai')->sole()->id]);
        $this->get(route('faculty.cases.show',$this->case))->assertOk()->assertDontSee('id="follow-up-date"',false);
    }

    public function test_pending_clarification_hides_date_controls(): void
    {
        RequestClarification::create(['consultation_request_id'=>$this->record->id,'round_number'=>1,
            'asked_by'=>$this->faculty->id,'question'=>'Please clarify the academic question.','asked_at'=>now()]);
        $this->get(route('faculty.cases.show',$this->case))->assertOk()->assertDontSee('id="follow-up-date"',false);
    }

    public function test_inconsistent_owner_role_hides_date_controls(): void
    {
        $this->case->update(['assigned_role'=>User::ROLE_DEAN]);
        $this->get(route('faculty.cases.show',$this->case))->assertOk()->assertDontSee('id="follow-up-date"',false);
    }
}
