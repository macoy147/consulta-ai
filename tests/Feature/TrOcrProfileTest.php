<?php
namespace Tests\Feature;

use App\Models\User;
use App\Services\TrOcrReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Process, Storage};
use Tests\TestCase;

class TrOcrProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp(); Storage::fake('local'); Process::preventStrayProcesses();
        foreach (TrOcrReader::REQUIRED_FILES as $name) Storage::disk('local')->put('model/'.$name, 'Fake file; the process is mocked.');
        Storage::disk('local')->put('model/consulta-model.json', json_encode(['model'=>TrOcrReader::MODEL, 'revision'=>TrOcrReader::REVISION]));
        config(['ocr.trocr.enabled'=>true, 'ocr.trocr.python'=>PHP_BINARY, 'ocr.trocr.model_directory'=>Storage::disk('local')->path('model'), 'ocr.trocr.threads'=>2]);
    }

    private function sample(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('fictional.png', file_get_contents(base_path('public/samples/teaching-load-sample.png')));
    }

    private function process(bool $teaching): void
    {
        Process::fake(function ($process) use ($teaching) {
            $path=$process->command[3];
            $expected=[PHP_BINARY,base_path('tools/trocr/worker.py'),'--image',$path,'--model-dir',Storage::disk('local')->path('model'),'--threads','2'];
            if ($teaching) array_push($expected,'--profile','teaching-load');
            $this->assertSame($expected,$process->command);
            $this->assertFileExists($path); $this->assertSame('1',$process->environment['HF_HUB_OFFLINE']);
            return Process::result(json_encode(['ok'=>true,'engine'=>'trocr','model'=>TrOcrReader::MODEL,'revision'=>TrOcrReader::REVISION,
                'text'=>"Faculty name: Fictional Example\nFaculty ID: TEST-FAC-01\nStudent Name: Fictional Student\nStudent ID: 20000001"]));
        });
    }

    public function test_student_request_cannot_switch_its_preprocessing_profile(): void
    {
        $this->process(false);
        $this->actingAs(User::factory()->create())->postJson(route('student.study-load.ocr.recognize'),
            ['image'=>$this->sample(),'profile'=>'teaching-load','document_type'=>'teaching_load'])->assertOk();
        Process::assertRanTimes(fn()=>true,1); $this->assertNoWrites();
    }

    public function test_student_admin_import_uses_the_original_default_command(): void
    {
        $this->process(false);
        $this->actingAs(User::factory()->create(['role'=>'admin']))->postJson(route('admin.academic.import.recognize'), ['image'=>$this->sample()])->assertOk();
        Process::assertRanTimes(fn()=>true,1); $this->assertNoWrites();
    }

    public function test_faculty_owner_endpoint_selects_the_teaching_profile_despite_forged_client_flags(): void
    {
        $this->process(true);
        $this->actingAs(User::factory()->create(['role'=>'faculty']))->postJson(route('faculty.teaching-load.ocr.recognize'),
            ['image'=>$this->sample(),'profile'=>'standard','document_type'=>'study_load'])->assertOk();
        Process::assertRanTimes(fn()=>true,1); $this->assertNoWrites();
    }

    public function test_admin_teaching_import_selects_the_teaching_profile_and_rejects_extra_profile_payload(): void
    {
        $this->process(true); $this->actingAs(User::factory()->create(['role'=>'admin']));
        $this->postJson(route('admin.academic.teaching-import.recognize'), ['image'=>$this->sample(),'profile'=>'standard'])->assertUnprocessable();
        Process::assertNothingRan();
        $this->postJson(route('admin.academic.teaching-import.recognize'), ['image'=>$this->sample()])->assertOk();
        Process::assertRanTimes(fn()=>true,1); $this->assertNoWrites();
    }

    public function test_unauthorized_sources_cannot_run_the_faculty_profile(): void
    {
        Process::fake();
        foreach (['student','dean','guidance_sao'] as $role) {
            $this->actingAs(User::factory()->create(['role'=>$role]));
            $this->postJson(route('faculty.teaching-load.ocr.recognize'), ['image'=>$this->sample()])->assertForbidden();
            $this->postJson(route('admin.academic.teaching-import.recognize'), ['image'=>$this->sample()])->assertForbidden();
        }
        Process::assertNothingRan(); $this->assertNoWrites();
    }

    private function assertNoWrites(): void
    {
        foreach (['study_loads','study_load_items','faculty_assignments','class_offerings','audit_logs'] as $table) $this->assertDatabaseCount($table,0);
        $this->assertSame([],array_values(array_filter(Storage::disk('local')->files('ocr-runtime'),fn($path)=>str_ends_with($path,'.image'))));
        $this->assertSame([],Storage::disk('local')->allFiles('ocr'));
    }
}
