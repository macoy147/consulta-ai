<?php
namespace Tests\Feature;

use App\Models\{AuditLog, ConcernCategory, ConsultationCase, ConsultationRequest, Referral, User};
use App\Services\{AuditService, ReportService};
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;
    private User $student;
    private User $faculty;
    private User $other;
    private User $dean;
    private User $guidance;
    private User $admin;
    private ConsultationCase $first;
    private ConsultationCase $last;
    private ConsultationCase $support;
    private int $sequence=0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-18 16:05:00','UTC')); // September 19 in Manila.
        $this->seed(ConsultaDemoSeeder::class);
        foreach(['student','faculty','dean','guidance','admin'] as $role) $this->{$role}=User::where('email',$role.'@consulta.ai')->firstOrFail();
        $this->student->update(['name'=>'PrivateStudentExportMarker']);
        $this->faculty->update(['name'=>'PrivateFacultyExportMarker']);
        $this->other=User::where('email','faculty2@consulta.ai')->firstOrFail();
        $this->other->update(['department_name'=>'Other department']);
        ConsultationCase::query()->update(['opened_at'=>'2026-08-01 00:00:00']);
        Referral::query()->update(['referred_at'=>'2026-08-01 00:00:00']);
        $this->makeCase($this->faculty,'2026-09-17 15:59:59'); // Just before Manila September 18.
        $this->first=$this->makeCase($this->faculty,'2026-09-17 16:00:00','open','High');
        $this->last=$this->makeCase($this->faculty,'2026-09-18 15:59:59','closed','Normal');
        $this->makeCase($this->faculty,'2026-09-18 16:00:00'); // September 19 local.
        $this->makeCase($this->other,'2026-09-18 02:00:00','open','Urgent');
        $this->support=$this->makeCase($this->guidance,'2026-09-18 03:00:00','open','Low');
        $this->refer($this->first,$this->faculty,$this->guidance,'2026-09-17 16:00:00');
        $this->refer($this->last,$this->faculty,$this->dean,'2026-09-18 15:59:59');
        $this->refer($this->first,$this->faculty,$this->guidance,'2026-09-17 15:59:59');
        $this->refer($this->first,$this->faculty,$this->guidance,'2026-09-18 16:00:00');
    }
    private function makeCase(User $owner,string $instant,string $status='open',string $priority='Normal'): ConsultationCase
    {
        $number=++$this->sequence;
        $request=ConsultationRequest::firstOrFail()->replicate();
        $request->forceFill(['request_number'=>'CR-REPORT-'.$number,'assigned_faculty_id'=>$owner->id,
            'concern_category_id'=>ConcernCategory::where('category_code',$owner->isGuidanceSao() ? 'student_welfare' : 'academic_advising')->value('id'),
            'concern_title'=>'PrivateConcernTitleMarker'.$number,'concern_description'=>'PrivateConcernDescriptionMarker'.$number])->save();
        return ConsultationCase::create(['case_number'=>'CASE-REPORT-'.$number,'consultation_request_id'=>$request->id,
            'student_id'=>$this->student->id,'assigned_user_id'=>$owner->id,'assigned_role'=>$owner->role,
            'case_status'=>$status,'priority'=>$priority,'opened_at'=>$instant,'resolution_summary'=>'PrivateResolutionMarker']);
    }
    private function refer(ConsultationCase $case,User $sender,User $recipient,string $instant): Referral
    {
        return Referral::create(['referral_number'=>'RF-REPORT-'.(++$this->sequence),'consultation_case_id'=>$case->id,
            'referred_by'=>$sender->id,'target_role'=>$recipient->role,'target_user_id'=>$recipient->id,
            'reason'=>'PrivateReferralReasonMarker','minimum_necessary_summary'=>'PrivateCounselingSummaryMarker',
            'status'=>'pending','referred_at'=>$instant]);
    }
    private function report(User $user,string $from='2026-09-18',string $to='2026-09-18'): array
    {
        return app(ReportService::class)->build($user,$from,$to);
    }
    private function workbookXml(string $contents): string
    {
        $path=tempnam(storage_path('framework'),'report-test-');
        try {
            file_put_contents($path,$contents);
            $zip=new \ZipArchive();
            $this->assertTrue($zip->open($path));
            $xml='';
            for($index=0;$index<$zip->numFiles;$index++) if(str_ends_with($zip->getNameIndex($index),'.xml')) $xml.=$zip->getFromIndex($index);
            $zip->close();
            return $xml;
        } finally { if(is_file($path)) unlink($path); }
    }

    public function test_service_defaults_use_manila_month_and_today_and_validate_calendar_ranges(): void
    {
        $service=app(ReportService::class);
        $this->assertSame(['from'=>'2026-09-01','to'=>'2026-09-19'],$service->normalizeFilters([]));
        $this->assertSame(['from'=>'2026-09-01','to'=>'2026-09-19'],$service->normalizeFilters(['from'=>'','to'=>null]));
        $this->assertSame(['from'=>'2024-01-01','to'=>'2024-12-31'],$service->normalizeFilters(['from'=>'2024-01-01','to'=>'2024-12-31']));
        foreach([
            ['from'=>'2026-02-30','to'=>'2026-03-01'],['from'=>'2026-9-1','to'=>'2026-09-18'],
            ['from'=>'2026-09-19','to'=>'2026-09-18'],['from'=>'2024-01-01','to'=>'2025-01-01'],
            ['from'=>['2026-09-01'],'to'=>'2026-09-18'],['from'=>'2026-09-01 10:00','to'=>'2026-09-18'],
        ] as $invalid) {
            try { $service->normalizeFilters($invalid); $this->fail('Invalid report dates were accepted.'); }
            catch(\Illuminate\Validation\ValidationException $error) { $this->assertNotEmpty($error->errors()); }
        }
    }
    public function test_service_filters_inclusive_manila_dates_and_counts_current_case_statuses(): void
    {
        $report=$this->report($this->faculty);
        $this->assertSame(['requests'=>2,'openCases'=>1,'resolvedCases'=>1,'referrals'=>2],$report['counts']);
        $this->assertSame([['label'=>'Open','total'=>1],['label'=>'Closed','total'=>1]],$report['byStatus']);
        $this->assertSame([['label'=>'Moderate','total'=>1],['label'=>'High','total'=>1]],$report['byPriority']);
        $this->assertSame([['date'=>'2026-09-18','cases'=>2,'referrals'=>2]],$report['daily']);
        $this->assertSame([$this->last->id,$this->first->id],$report['recentCases']->pluck('id')->all());
        $this->assertSame('Asia/Manila',$report['generatedAt']->timezoneName);
        $this->assertSame('My cases',$report['scopeLabel']);
    }
    public function test_service_referral_recipients_do_not_gain_underlying_case_analytics(): void
    {
        $report=$this->report($this->guidance);
        $this->assertSame(['requests'=>1,'openCases'=>1,'resolvedCases'=>0,'referrals'=>1],$report['counts']);
        $this->assertSame([$this->support->id],$report['recentCases']->pluck('id')->all());
        $this->assertSame([['label'=>'Low','total'=>1]],$report['byPriority']);
        $dean=$this->report($this->dean);
        $this->assertSame(2,$dean['counts']['requests']);
        $this->assertSame(1,$dean['counts']['referrals']);
        $this->assertSame([$this->last->id,$this->first->id],$dean['recentCases']->pluck('id')->all());
        $this->assertStringNotContainsString('PrivateCounselingSummaryMarker',json_encode($report));
    }
    public function test_service_admin_receives_system_totals_without_any_record_identifiers(): void
    {
        $report=$this->report($this->admin);
        $this->assertSame(['requests'=>4,'openCases'=>3,'resolvedCases'=>1,'referrals'=>2],$report['counts']);
        $this->assertTrue($report['recentCases']->isEmpty());
        $encoded=json_encode($report);
        foreach(['Private','CASE-REPORT','CR-REPORT','RF-REPORT','student_id','assigned_user_id','concern_category_id'] as $secret) $this->assertStringNotContainsString($secret,$encoded);
        $this->assertSame('System totals',$report['scopeLabel']);
    }
    public function test_service_daily_rows_include_zero_dates_and_referrals_use_their_own_sent_date(): void
    {
        $outside=$this->makeCase($this->faculty,'2026-08-05 00:00:00');
        $this->refer($outside,$this->faculty,$this->guidance,'2026-09-16 16:30:00'); // September 17 local.
        $report=$this->report($this->faculty,'2026-09-16','2026-09-18');
        $this->assertSame(['date'=>'2026-09-16','cases'=>0,'referrals'=>0],$report['daily'][0]);
        $this->assertSame(['date'=>'2026-09-17','cases'=>1,'referrals'=>2],$report['daily'][1]);
        $this->assertSame(['date'=>'2026-09-18','cases'=>2,'referrals'=>2],$report['daily'][2]);
        $this->assertSame($report['counts']['requests'],array_sum(array_column($report['daily'],'cases')));
        $this->assertSame($report['counts']['referrals'],array_sum(array_column($report['daily'],'referrals')));
    }
    public function test_service_unknown_status_and_priority_are_controlled_other_labels(): void
    {
        $this->first->update(['case_status'=>'PrivateStatusMarker','priority'=>'=PrivateFormula()']);
        $report=$this->report($this->faculty);
        $this->assertContains(['label'=>'Other','total'=>1],$report['byStatus']);
        $this->assertContains(['label'=>'Other','total'=>1],$report['byPriority']);
        unset($report['recentCases']);
        $this->assertStringNotContainsString('Private',json_encode($report));
    }
    public function test_service_recent_cases_are_limited_and_ordered_by_opened_time_not_updated_time(): void
    {
        for($index=0;$index<17;$index++) $this->makeCase($this->faculty,'2026-09-18 01:'.str_pad((string)$index,2,'0',STR_PAD_LEFT).':00');
        $this->first->update(['updated_at'=>now()->addMinute()]);
        $report=$this->report($this->faculty);
        $this->assertCount(15,$report['recentCases']);
        $this->assertSame($this->last->id,$report['recentCases']->first()->id);
        $this->assertFalse($report['recentCases']->contains('id',$this->first->id));
        $this->assertSame(19,$report['counts']['requests']);
    }
    public function test_service_reloads_active_role_and_current_case_scope(): void
    {
        $this->faculty->update(['account_status'=>'inactive']);
        try { $this->report($this->faculty); $this->fail('Inactive account retained report access.'); }
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $error) { $this->assertSame(403,$error->getStatusCode()); }
        $this->faculty->update(['account_status'=>'active']);
        $this->first->update(['assigned_user_id'=>$this->other->id]);
        $this->assertSame(1,$this->report($this->faculty)['counts']['requests']);
        $this->guidance->delete();
        try { $this->report($this->guidance); $this->fail('Deleted account retained report access.'); }
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $error) { $this->assertSame(403,$error->getStatusCode()); }
    }
    public function test_report_pages_and_downloads_reject_guests_students_and_other_role_routes(): void
    {
        $this->get(route('faculty.reports.index'))->assertRedirect(route('login'));
        $this->get(route('faculty.reports.export'))->assertRedirect(route('login'));
        foreach(['faculty','dean','guidance','admin'] as $role) {
            $this->actingAs($this->student)->get(route($role.'.reports.index'))->assertForbidden();
            $this->get(route($role.'.reports.export'))->assertForbidden();
        }
        $this->actingAs($this->faculty)->get(route('admin.reports.export'))->assertForbidden();
        $this->faculty->update(['account_status'=>'inactive']);
        $this->get(route('faculty.reports.export'))->assertRedirect(route('login'));
        $this->assertDatabaseMissing('audit_logs',['action'=>'report.exported']);
    }
    public function test_report_page_ignores_scope_override_and_rejects_invalid_dates(): void
    {
        $this->actingAs($this->faculty)->get(route('faculty.reports.index',['from'=>'2026-09-18','to'=>'2026-09-18','role'=>'admin','scope'=>'all','user_id'=>$this->admin->id]))
            ->assertOk()->assertViewHas('report',fn($report)=>$report['counts']['requests']===2 && $report['scopeLabel']==='My cases');
        $this->get(route('faculty.reports.index',['from'=>'2026-09-20','to'=>'2026-09-18']))->assertSessionHasErrors('to');
        $this->get(route('faculty.reports.export',['from'=>'2026-02-30']))->assertSessionHasErrors('from');
        $this->get(route('faculty.reports.export',['from'=>'2024-01-01','to'=>'2025-01-01']))->assertSessionHasErrors('to');
    }
    public function test_exports_for_all_reporting_roles_contain_only_aggregates_and_safe_audit_facts(): void
    {
        foreach(['faculty','dean','guidance','admin'] as $role) {
            $response=$this->actingAs($this->{$role})->get(route($role.'.reports.export',['from'=>'2026-09-18','to'=>'2026-09-18']));
            $response->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
                ->assertHeader('Content-Disposition','attachment; filename="consulta-report-2026-09-18-to-2026-09-18.xlsx"')
                ->assertHeader('X-Content-Type-Options','nosniff');
            $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
            $xml=$this->workbookXml($response->getContent());
            foreach(['Private','CASE-REPORT','CR-REPORT','RF-REPORT','student@consulta.ai','faculty@consulta.ai'] as $secret) $this->assertStringNotContainsString($secret,$xml);
            $this->assertStringContainsString('2026-09-18',$xml);
            $log=AuditLog::where('action','report.exported')->where('actor_user_id',$this->{$role}->id)->sole();
            $expectedFacts=['role'=>$this->{$role}->role,'from'=>'2026-09-18','to'=>'2026-09-18',
                'case_count'=>$this->report($this->{$role})['counts']['requests'],'referral_count'=>$this->report($this->{$role})['counts']['referrals']];
            $actualFacts=$log->facts;
            // Object-key order is not stable across native JSON database implementations.
            ksort($expectedFacts);ksort($actualFacts);
            $this->assertSame($expectedFacts,$actualFacts);
            $this->assertNull($log->subject_id);
        }
    }
    public function test_export_delivers_no_workbook_when_audit_write_fails(): void
    {
        DB::unprepared("CREATE TRIGGER report_audit_failure BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'report audit test failure'); END");
        $response=$this->actingAs($this->faculty)->get(route('faculty.reports.export',['from'=>'2026-09-18','to'=>'2026-09-18']));
        $response->assertStatus(500);
        $this->assertNull($response->headers->get('Content-Disposition'));
        $this->assertNotSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',$response->headers->get('Content-Type'));
        $this->assertDatabaseMissing('audit_logs',['action'=>'report.exported']);
    }
    public function test_export_audit_dates_accept_only_actual_iso_dates(): void
    {
        $log=app(AuditService::class)->log('report.exported',$this->admin,null,['from'=>'2026-02-30','to'=>'PrivateDateMarker','case_count'=>'5','referral_count'=>['private']]);
        $this->assertSame(['case_count'=>5],$log->facts);
    }
}
