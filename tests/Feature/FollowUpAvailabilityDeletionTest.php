<?php

namespace Tests\Feature;

use App\Http\Controllers\ProposalDemoController;
use App\Models\{AppointmentSchedule, AuditLog, ConsultationRequest, FacultyAvailability, User};
use App\Services\AuditService;
use App\Support\SchoolTime;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Auth, DB};
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FollowUpAvailabilityDeletionTest extends TestCase
{
    use RefreshDatabase;

    private User $faculty;
    private FacultyAvailability $window;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
        $this->faculty = User::where('email', 'faculty@consulta.ai')->sole();
        $this->window = FacultyAvailability::create([
            'staff_user_id' => $this->faculty->id, 'availability_type' => 'specific_date',
            'available_date' => SchoolTime::today()->addDays(2)->toDateString(),
            'start_time' => '13:00', 'end_time' => '14:00', 'slot_duration_minutes' => 30,
            'mode' => 'Face-to-face', 'location_or_link' => 'Private fictional deletion room', 'is_active' => true,
        ]);
    }

    private function state(): array
    {
        $state = [];
        foreach (['availability_slots', 'appointments', 'consultation_requests', 'consultation_cases', 'case_events', 'system_notifications', 'audit_logs'] as $table) {
            $state[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $state;
    }

    private function callDelete(): void
    {
        Auth::setUser($this->faculty);
        app(ProposalDemoController::class)->deleteAvailability($this->window);
    }

    private function rejected(int $status): void
    {
        $before = $this->state();
        try { $this->callDelete(); $this->fail('A stale or unauthorized deletion must reject.'); }
        catch (HttpException $error) { $this->assertSame($status, $error->getStatusCode()); }
        catch (ModelNotFoundException $error) { $this->assertSame(404, $status); }
        $this->assertSame($before, $this->state());
    }

    public function test_current_owner_can_delete_and_audit_contains_no_availability_content(): void
    {
        $this->actingAs($this->faculty)->delete(route('faculty.availability.destroy', $this->window))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('availability_slots', ['id' => $this->window->id]);
        $log = AuditLog::where('action', 'availability.deleted')->sole();
        $this->assertSame($this->faculty->id, $log->actor_user_id);
        $this->assertSame('faculty', $log->actor_role);
        $this->assertSame('availability', $log->subject_type);
        $this->assertSame($this->window->id, $log->subject_id);
        $this->assertSame([], $log->facts);
        $this->assertStringNotContainsString('Private fictional', $log->toJson());
    }

    #[DataProvider('staleActors')]
    public function test_stale_authenticated_actor_is_rechecked_before_deleting(string $change): void
    {
        if ($change === 'deleted') $this->faculty->fresh()->delete();
        else User::whereKey($this->faculty->id)->update($change === 'inactive' ? ['account_status' => 'inactive'] : ['role' => 'dean']);
        // Retain the previously bound active Faculty model, bypassing middleware to exercise the transaction's own gate.
        $this->assertSame('faculty', $this->faculty->role);
        $this->assertSame('active', $this->faculty->account_status);
        $this->rejected(403);
    }

    public static function staleActors(): array { return [['inactive'], ['role'], ['deleted']]; }

    public function test_changed_window_owner_and_deleted_window_have_the_same_scoped_not_found_result(): void
    {
        $other = User::where('email', 'faculty2@consulta.ai')->sole();
        FacultyAvailability::whereKey($this->window->id)->update(['staff_user_id' => $other->id]);
        $this->assertSame($this->faculty->id, $this->window->staff_user_id);
        $this->rejected(404);
        FacultyAvailability::whereKey($this->window->id)->delete();
        $this->rejected(404);
    }

    public function test_replayed_stale_deletion_creates_no_duplicate_audit(): void
    {
        $this->callDelete();
        $this->assertSame(1, AuditLog::where('action', 'availability.deleted')->count());
        $this->rejected(404);
    }

    public function test_deletion_retains_existing_appointment_values_except_nullable_availability_reference(): void
    {
        $request = ConsultationRequest::where('request_number', 'CR-DEMO-001')->sole();
        $start = SchoolTime::at($this->window->available_date->toDateString(), '13:00');
        $meeting = AppointmentSchedule::create([
            'consultation_case_id' => $request->consultationCase->id, 'meeting_number' => 1,
            'student_id' => $request->student_id, 'provider_user_id' => $this->faculty->id, 'proposed_by' => $this->faculty->id,
            'availability_slot_id' => $this->window->id, 'scheduled_start' => SchoolTime::utc($start),
            'scheduled_end' => SchoolTime::utc($start->copy()->addMinutes(30)), 'mode' => 'Face-to-face',
            'location_or_link' => 'Retained appointment room', 'status' => 'confirmed', 'student_confirmed_at' => now(),
        ])->fresh();
        $before = $meeting->getRawOriginal();
        $this->callDelete();
        $this->assertSame(array_replace($before, ['availability_slot_id' => null]), $meeting->fresh()->getRawOriginal());
    }

    public function test_delete_and_audit_insert_roll_back_together_after_audit_failure(): void
    {
        $audit = new class extends AuditService {
            public function log(string $action, ?User $actor = null, ?\Illuminate\Database\Eloquent\Model $subject = null, array $facts = []): AuditLog
            {
                parent::log($action, $actor, $subject, $facts);
                throw new RuntimeException('Injected failure after audit insert.');
            }
        };
        $this->app->instance(AuditService::class, $audit);
        $before = $this->state();
        try { $this->callDelete(); $this->fail('Audit failure must abort deletion.'); }
        catch (RuntimeException $error) { $this->assertSame('Injected failure after audit insert.', $error->getMessage()); }
        $this->assertSame($before, $this->state());
    }
}
