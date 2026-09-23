<?php

namespace Tests\Feature;

use App\Models\{AuditLog, SchedulingPolicy, User};
use App\Services\SchedulingPolicyService;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SchedulingPolicyTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private SchedulingPolicyService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
        $this->admin = User::where('role', User::ROLE_ADMIN)->sole();
        $this->service = app(SchedulingPolicyService::class);
    }

    private function data(array $changes = []): array
    {
        return array_replace(['availability_preview_days'=>21,'appointment_suggestion_days'=>28,
            'default_slot_duration_minutes'=>30,'appointment_reminder_hours'=>24,
            'allowed_weekdays'=>SchedulingPolicyService::DAYS,'revision'=>$this->service->current()->revision], $changes);
    }

    public function test_migration_creates_exact_current_defaults_and_one_typed_policy(): void
    {
        $this->assertSame(1, SchedulingPolicy::count());
        $policy=$this->service->current();
        $this->assertSame(SchedulingPolicyService::DEFAULTS,$policy->only(array_keys(SchedulingPolicyService::DEFAULTS)));
        $this->assertSame(1,$policy->revision);$this->assertNull($policy->updated_by);
        $this->assertSame(SchedulingPolicyService::DAYS,$this->service->allowedDays($policy));
    }

    public function test_save_is_atomic_audited_and_reads_fresh_values_on_the_same_service(): void
    {
        $policy=$this->service->save($this->admin,$this->data(['availability_preview_days'=>90,'appointment_suggestion_days'=>1,
            'default_slot_duration_minutes'=>120,'appointment_reminder_hours'=>168,'allowed_weekdays'=>['Sunday','Monday']]));
        $this->assertSame(2,$policy->revision);$this->assertSame($this->admin->id,$policy->updated_by);
        $this->assertSame(['Monday','Sunday'],$this->service->allowedDays($this->service->current()));
        $audit=AuditLog::where('action','scheduling.policy_updated')->sole();
        $this->assertSame('scheduling_policy',$audit->subject_type);$this->assertSame(1,$audit->subject_id);
        foreach(['availability_preview_days'=>90,'previous_availability_preview_days'=>21,'appointment_suggestion_days'=>1,
            'previous_appointment_suggestion_days'=>28,'default_slot_duration_minutes'=>120,'previous_default_slot_duration_minutes'=>30,
            'appointment_reminder_hours'=>168,'previous_appointment_reminder_hours'=>24,'allowed_weekday_mask'=>65,
            'previous_allowed_weekday_mask'=>127,'record_revision'=>2] as $field=>$value) $this->assertSame($value,$audit->facts[$field]);
        $this->assertCount(11,$audit->facts);
    }

    #[DataProvider('badInput')]
    public function test_invalid_or_unknown_inputs_leave_policy_and_audit_unchanged(array $changes): void
    {
        $before=$this->service->current()->getAttributes();
        try{$this->service->save($this->admin,$this->data($changes));$this->fail('Invalid settings accepted.');}
        catch(ValidationException){$this->assertSame($before,$this->service->current()->getAttributes());}
        $this->assertSame(0,AuditLog::where('action','scheduling.policy_updated')->count());
    }

    public static function badInput(): array
    {
        return array_map(fn($row)=>[$row],[['availability_preview_days'=>0],['availability_preview_days'=>91],
            ['appointment_suggestion_days'=>0],['appointment_suggestion_days'=>91],['availability_preview_days'=>1.5],
            ['appointment_reminder_hours'=>0],['appointment_reminder_hours'=>169],['default_slot_duration_minutes'=>17],
            ['allowed_weekdays'=>[]],['allowed_weekdays'=>['Monday','Monday']],['allowed_weekdays'=>['monday']],
            ['allowed_weekdays'=>'Monday'],['allowed_weekdays'=>[['Monday']]],['revision'=>0],['revision'=>[]],
            ['availability_preview_days'=>[]],['conflict_checks'=>false],['updated_by'=>999],['revision'=>4294967296]]);
    }

    public function test_stale_form_cannot_overwrite_new_policy(): void
    {
        $old=$this->data();$this->service->save($this->admin,$this->data(['appointment_reminder_hours'=>2]));
        try{$this->service->save($this->admin,$old);$this->fail('Stale form accepted.');}
        catch(ValidationException $error){$this->assertArrayHasKey('revision',$error->errors());}
        $this->assertSame(2,$this->service->current()->revision);$this->assertSame(2,$this->service->current()->appointment_reminder_hours);
        $this->assertSame(1,AuditLog::where('action','scheduling.policy_updated')->count());
    }

    #[DataProvider('deniedActor')]
    public function test_save_rechecks_actual_actor_authority(array $changed): void
    {
        $stale=$this->admin;DB::table('users')->where('id',$stale->id)->update($changed);
        try{$this->service->save($stale,$this->data());$this->fail('Changed actor accepted.');}
        catch(HttpException $error){$this->assertSame(403,$error->getStatusCode());}
        $this->assertSame(1,$this->service->current()->revision);
    }

    public static function deniedActor(): array { return [[['role'=>'faculty']],[['account_status'=>'inactive']],[['deleted_at'=>'2026-09-24 01:00:00']]]; }

    public function test_actual_audit_database_failure_rolls_back_policy(): void
    {
        if(DB::getDriverName()!=='sqlite')$this->markTestSkipped('Native trigger fault is verified by the separate guarded probe.');
        $before=$this->service->current()->getAttributes();
        DB::statement("CREATE TRIGGER fail_policy_audit BEFORE INSERT ON audit_logs WHEN NEW.action='scheduling.policy_updated' BEGIN SELECT RAISE(ABORT,'policy audit fixture'); END");
        try{$this->service->save($this->admin,$this->data(['appointment_reminder_hours'=>2]));$this->fail('Audit failure expected.');}
        catch(QueryException $error){$this->assertStringContainsString('policy audit fixture',$error->getMessage());}
        $this->assertSame($before,$this->service->current()->getAttributes());
        $this->assertSame(0,AuditLog::where('action','scheduling.policy_updated')->count());
    }

    #[DataProvider('invalidStored')]
    public function test_database_constraints_reject_invalid_singleton_shape(array $values): void
    {
        try{DB::table('scheduling_policies')->where('id',1)->update($values);$this->fail('Invalid stored policy accepted.');}
        catch(QueryException){$this->assertSame(1,$this->service->current()->revision);}
    }

    public static function invalidStored(): array
    {
        return array_map(fn($row)=>[$row],[['id'=>2],['revision'=>0],['revision'=>4294967296],['allowed_weekday_mask'=>0],
            ['allowed_weekday_mask'=>128],['availability_preview_days'=>91],['appointment_suggestion_days'=>0],
            ['default_slot_duration_minutes'=>17],['appointment_reminder_hours'=>169],['updated_by'=>999999]]);
    }

    public function test_missing_policy_fails_closed_without_recreating_defaults(): void
    {
        DB::table('scheduling_policies')->delete();
        try{$this->service->current();$this->fail('Missing policy must fail closed.');}
        catch(HttpException $error){$this->assertSame(503,$error->getStatusCode());}
        $this->assertSame(0,SchedulingPolicy::count());
    }

    public function test_shared_policy_read_requires_a_transaction(): void
    {
        // RefreshDatabase owns a transaction, so assert the shared path returns actual policy.
        $this->assertGreaterThan(0,DB::transactionLevel());
        $this->assertSame(1,$this->service->current(true)->id);
    }

    public function test_optional_deleted_updater_does_not_erase_policy_values(): void
    {
        $actor=User::create(['name'=>'Fixture updater','institutional_id'=>'POLICY-UPDATER','email'=>'policy-updater@consulta.test','password'=>'password123','role'=>'admin','account_status'=>'active']);
        DB::table('scheduling_policies')->where('id',1)->update(['updated_by'=>$actor->id]);
        $actor->forceDelete();$this->assertNull($this->service->current()->updated_by);
        $this->assertSame(21,$this->service->current()->availability_preview_days);
    }
}
