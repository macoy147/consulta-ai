<?php

namespace Tests\Feature;

use App\Models\{ConsultationCase, ConsultationRequest, User};
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PriorityPresentationTest extends TestCase
{
    private ConsultationRequest $requestRecord;
    private User $faculty;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('', DB::selectOne('PRAGMA database_list')->file);
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        $this->travelTo(Carbon::parse('2026-10-20 00:00:00', 'UTC'));
        config(['authentication.require_verified_email' => false, 'concern_ai.enabled' => false]);
        $this->seed(ConsultaDemoSeeder::class);
        $this->requestRecord = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail();
        $this->faculty = $this->requestRecord->faculty;
    }

    private function actor(User $user): void
    {
        $this->flushSession();
        $this->actingAs($user);
    }

    private function recordSnapshot(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toJson(),
            ['consultation_requests', 'consultation_cases', 'ai_assessments', 'routing_decisions']);
    }

    public function test_active_request_and_case_pages_display_moderate_without_changing_normal_records_or_styles(): void
    {
        $this->approveIntakeFixture($this->requestRecord);
        $before = $this->recordSnapshot();
        $case = $this->requestRecord->consultationCase;
        foreach ([
            [$this->requestRecord->student, 'student', ['dashboard', 'requests.show', 'cases.index', 'cases.show']],
            [$this->faculty, 'faculty', ['dashboard', 'queue.index', 'requests.show', 'cases.index', 'cases.show']],
        ] as [$user, $prefix, $actions]) {
            $this->actor($user);
            foreach ($actions as $action) {
                $parameter = $action === 'requests.show' ? $this->requestRecord : ($action === 'cases.show' ? $case : []);
                $response = $this->get(route($prefix.'.'.$action, $parameter))->assertOk()->assertSee('Moderate')
                    ->assertDontSee('>Normal</span>', false)->assertDontSee('>Normal</strong>', false);
                if ($action !== 'cases.show') $response->assertSee('priority-normal', false);
            }
        }
        $this->assertSame($before, $this->recordSnapshot());
        $this->assertSame('Normal', $this->requestRecord->fresh()->priority);
        $this->assertSame('Normal', $case->fresh()->priority);
    }

    public function test_moderate_filter_and_review_submit_normal_while_urgent_keeps_its_rank(): void
    {
        $urgent = $this->requestRecord->replicate();
        $urgent->forceFill(['request_number' => 'CR-PRIORITY-URGENT', 'priority' => 'Urgent'])->save();
        ConsultationCase::create(['case_number' => 'CASE-PRIORITY-URGENT', 'consultation_request_id' => $urgent->id,
            'student_id' => $urgent->student_id, 'assigned_user_id' => $this->faculty->id, 'assigned_role' => 'faculty',
            'case_status' => 'open', 'priority' => 'Urgent', 'opened_at' => now()]);
        $this->actor($this->faculty);
        $queue = $this->get(route('faculty.queue.index'))->assertOk()->assertSeeInOrder([$urgent->request_number, $this->requestRecord->request_number]);
        $this->assertMatchesRegularExpression('/<option value="Normal"[^>]*>Moderate<\/option>/', $queue->getContent());
        $this->get(route('faculty.queue.index', ['priority' => 'Normal']))->assertOk()
            ->assertSee($this->requestRecord->request_number)->assertDontSee($urgent->request_number)
            ->assertSee('priority-normal', false);
        $review = $this->get(route('faculty.requests.show', $this->requestRecord))->assertOk();
        $this->assertMatchesRegularExpression('/<option value="Normal"[^>]*>Moderate<\/option>/', $review->getContent());
        $this->post(route('faculty.requests.review', $this->requestRecord), ['assessment_revision' => $this->assessmentRevision($this->requestRecord),
            'concern_category_id' => $this->requestRecord->concern_category_id, 'priority' => 'Normal',
            'review_notes' => 'Confirmed the current priority after reviewing the concern.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Normal', $this->requestRecord->fresh()->priority);
        $this->assertSame('Normal', $this->requestRecord->consultationCase->fresh()->priority);
        $this->assertSame('Urgent', $urgent->fresh()->priority);
        $this->get(route('faculty.requests.show', $this->requestRecord))->assertOk()->assertSee('Official priority: Moderate.');
    }

    public function test_pending_legacy_values_are_preserved_but_never_displayed_as_validated(): void
    {
        $this->actor($this->requestRecord->student);
        $case = $this->requestRecord->consultationCase;
        foreach (['Low', 'High', 'Urgent', 'Medium', 'Legacy review label'] as $value) {
            $case->update(['priority' => $value]);
            $this->get(route('student.cases.show', $case))->assertOk()->assertSee('Pending review');
            $this->assertSame($value, $case->fresh()->priority);
        }
    }

    public function test_report_page_and_excel_export_display_moderate_without_rewriting_case_priorities(): void
    {
        $this->approveIntakeFixture($this->requestRecord);
        $before = $this->recordSnapshot();
        $this->actor($this->faculty);
        $filters = ['from' => '2026-10-20', 'to' => '2026-10-20'];
        $this->get(route('faculty.reports.index', $filters))->assertOk()->assertSee('Moderate')->assertDontSee('>Normal</td>', false);
        $response = $this->get(route('faculty.reports.export', $filters))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = tempnam(storage_path('framework'), 'priority-export-');
        try {
            file_put_contents($path, $response->getContent());
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($path));
            try { $sheet = $zip->getFromName('xl/worksheets/sheet1.xml'); }
            finally { $zip->close(); }
            $this->assertStringContainsString('>Moderate</t>', $sheet);
            $this->assertStringNotContainsString('>Normal</t>', $sheet);
        } finally {
            if (is_file($path)) unlink($path);
        }
        $this->assertSame($before, $this->recordSnapshot());
    }
}
