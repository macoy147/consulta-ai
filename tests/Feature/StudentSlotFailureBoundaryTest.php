<?php

namespace Tests\Feature;

use App\Models\{ClassOfferingMeeting, FacultyAvailability, StudyLoadItem, User};
use App\Services\{ConsultationRequestService, StudentSlotPreferenceService};
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Real isolated transactions plus explicitly injected structured contention; not a native race claim. */
class StudentSlotFailureBoundaryTest extends TestCase
{
    private User $student;
    private StudyLoadItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing',app()->environment());$this->assertSame('sqlite',DB::getDriverName());
        $this->assertSame(':memory:',DB::getDatabaseName());$this->assertSame(0,DB::transactionLevel());
        $this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);
        $this->travelTo(Carbon::parse('2026-09-28 00:00:00','UTC'));$this->seed(ConsultaDemoSeeder::class);
        $this->student=User::where('email','student@consulta.ai')->sole();
        $this->item=StudyLoadItem::whereHas('studyLoad',fn ($q)=>$q->where('student_user_id',$this->student->id))->firstOrFail();
        ClassOfferingMeeting::query()->update(['day_of_week'=>'Sunday','start_time'=>'07:00','end_time'=>'08:00']);
        FacultyAvailability::query()->update(['is_active'=>false]);
        FacultyAvailability::create(['staff_user_id'=>$this->item->classOffering->activeFacultyAssignment->faculty_user_id,
            'availability_type'=>'specific_date','available_date'=>'2026-10-08','start_time'=>'09:00','end_time'=>'09:30',
            'slot_duration_minutes'=>30,'mode'=>'Online','is_active'=>true]);
    }

    private function preview(): array { return app(StudentSlotPreferenceService::class)->preview($this->student,$this->item->id,'2026-10-08'); }
    private function payload(): array
    {
        $slot=$this->preview()['slots'][0];
        return ['study_load_item_id'=>$this->item->id,'concern_title'=>'Review project outline',
            'concern_description'=>'Please help review the outline for our academic project.', 'preferred_mode'=>$slot['mode'],
            'preferred_date'=>'2026-10-08','preferred_time'=>'09:00','preferred_slot_selection'=>$slot['selection'],'privacy_acknowledgment'=>'1'];
    }
    private function snapshot(): array
    {
        $result=[];
        foreach (['consultation_requests','consultation_cases','routing_decisions','ai_assessments','system_notifications','audit_logs','appointments','availability_slots'] as $table)
            $result[$table]=DB::table($table)->orderBy('id')->get()->map(fn ($row)=>(array)$row)->all();
        return $result;
    }
    private function failure(int $native=5,string $state='HY000'): QueryException
    {
        $cause=new \PDOException($native===5?'database is locked':'Fixture constraint failure');
        $cause->errorInfo=[$state,$native,$cause->getMessage()];
        return new QueryException('sqlite','fixture statement with private binding ?', ['PRIVATE database is locked'], $cause);
    }

    public function test_preview_exhausted_retries_return_generic_field_error_without_data_or_private_sql(): void
    {
        $before=$this->snapshot();$attempts=0;$error=$this->failure();
        DB::listen(function ($query) use (&$attempts,$error) { if (str_contains($query->sql,'appointments') && str_contains($query->sql,'scheduled_start')) { $attempts++;throw $error; } });
        try { $this->preview();$this->fail('Injected contention accepted.'); }
        catch (ValidationException $exception) { $this->assertSame(['date'=>['Available times are being updated. Try again.']],$exception->errors()); }
        $this->assertSame(3,$attempts);$this->assertSame($before,$this->snapshot());$this->assertSame(0,DB::transactionLevel());
    }

    public function test_selected_submit_retries_roll_back_created_request_then_return_safe_retry_error(): void
    {
        $data=$this->payload();$before=$this->snapshot();$attempts=0;$error=$this->failure();
        DB::listen(function ($query) use (&$attempts,$error) { if (str_starts_with($query->sql,'insert into "consultation_requests"')) { $attempts++;throw $error; } });
        try { app(ConsultationRequestService::class)->submit($this->student,$data);$this->fail('Injected contention accepted.'); }
        catch (ValidationException $exception) { $this->assertSame(['preferred_slot_selection'=>['Available times are being updated. Try again.']],$exception->errors()); }
        $this->assertSame(3,$attempts);$this->assertSame($before,$this->snapshot());$this->assertSame(0,DB::transactionLevel());
    }

    public function test_unrelated_driver_failure_is_not_classified_by_private_binding_words(): void
    {
        $data=$this->payload();$before=$this->snapshot();$error=$this->failure(19,'23000');
        DB::listen(function ($query) use ($error) { if (str_starts_with($query->sql,'insert into "consultation_requests"')) throw $error; });
        try { app(ConsultationRequestService::class)->submit($this->student,$data);$this->fail('Unrelated error suppressed.'); }
        catch (QueryException $caught) { $this->assertSame($error,$caught); }
        $this->assertSame($before,$this->snapshot());
    }

    public function test_actual_audit_trigger_refusal_rolls_back_the_entire_selected_intake_graph(): void
    {
        $data=$this->payload();$before=$this->snapshot();
        DB::unprepared("CREATE TEMP TRIGGER student_slot_audit_fault BEFORE INSERT ON audit_logs WHEN NEW.action = 'request.created' BEGIN SELECT RAISE(ABORT, 'bounded fixture audit failure'); END");
        try { app(ConsultationRequestService::class)->submit($this->student,$data);$this->fail('Audit refusal ignored.'); }
        catch (QueryException $error) { $this->assertStringContainsString('bounded fixture audit failure',$error->getMessage()); }
        $this->assertSame($before,$this->snapshot());$this->assertSame(0,DB::transactionLevel());
    }
}
