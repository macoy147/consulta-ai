<?php

namespace Tests\Feature;

use App\Http\Controllers\AcademicRoutingController;
use App\Models\{AcademicTerm, AuditLog, StudentAdviserAssignment, Subject, User};
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AcademicAuthorityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void { parent::setUp(); $this->seed(ConsultaDemoSeeder::class); }

    public function test_term_and_subject_writes_recheck_current_admin_after_request_authorization(): void
    {
        $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
        User::whereKey($admin->id)->update(['account_status' => 'inactive']);
        $termCount = AcademicTerm::count();
        $subjectCount = Subject::count();
        $auditCount = AuditLog::count();
        $controller = app(AcademicRoutingController::class);
        foreach (['storeTerm' => ['term_name' => 'Next term', 'academic_year' => '2030-2031', 'semester' => 'First Semester',
                'start_date' => '2030-06-01', 'end_date' => '2030-10-31', 'is_active' => 0],
            'storeSubject' => ['subject_code' => 'TEST9', 'subject_title' => 'Fictional subject', 'units' => 3, 'is_active' => 1]] as $method => $data) {
            $request = Request::create('/admin/test', 'POST', $data);
            $request->setUserResolver(fn () => $admin);
            try { $controller->$method($request); $this->fail('A revoked Admin must not save academic authority.'); }
            catch (HttpException $exception) { $this->assertSame(403, $exception->getStatusCode()); }
        }
        $this->assertSame($termCount, AcademicTerm::count());
        $this->assertSame($subjectCount, Subject::count());
        $this->assertSame($auditCount, AuditLog::count());
    }

    public function test_adviser_history_prevents_changing_its_term_year_or_semester(): void
    {
        $term = AcademicTerm::create(['term_name' => 'Old adviser-only term', 'academic_year' => '2020-2021', 'semester' => 'First Semester',
            'start_date' => '2020-06-01', 'end_date' => '2020-10-31', 'is_active' => false]);
        StudentAdviserAssignment::create(['student_user_id' => User::where('role', User::ROLE_STUDENT)->firstOrFail()->id,
            'academic_term_id' => $term->id, 'mode' => 'global_default', 'revision' => 1]);
        $this->actingAs(User::where('role', User::ROLE_ADMIN)->firstOrFail())->patch(route('admin.academic.terms.update', $term),
            ['term_name' => $term->term_name, 'academic_year' => '2020-2021', 'semester' => 'Second Semester',
                'start_date' => '2020-06-01', 'end_date' => '2020-10-31', 'is_active' => 0])->assertSessionHasErrors('semester');
        $this->assertSame('First Semester', $term->fresh()->semester);
        $this->assertSame(1, StudentAdviserAssignment::count());
    }
}
