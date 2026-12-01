<?php

namespace Tests\Feature;

use App\Models\ConsultationRequest;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class HitlMigrationTest extends TestCase
{
    public function test_populated_upgrade_preserves_every_prior_value_and_sqlite_guard_without_inventing_reviews(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $original = DB::getDefaultConnection();
        config(['database.connections.hitl_preservation' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
        DB::setDefaultConnection('hitl_preservation');
        try {
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
            $migrationPath = database_path('migrations/2026_12_01_000130_enforce_provisional_intake_and_record_hitl_decisions.php');
            foreach (glob(database_path('migrations/*.php')) as $path) if ($path !== $migrationPath) (require $path)->up();
            $this->seed(ConsultaDemoSeeder::class);
            $record = ConsultationRequest::firstOrFail();
            $record->update(['reviewed_at' => now(), 'reviewed_by' => $record->assigned_faculty_id]);
            $record->triageLog->update(['review_status' => 'modified', 'reviewed_by' => $record->assigned_faculty_id,
                'reviewed_at' => now(), 'review_notes' => 'Fictional historical human decision preserved exactly.']);
            $tables = Schema::getTableListing();
            $snapshot = fn () => collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->get()->map(fn ($row) => (array) $row)->all()])->all();
            $before = $snapshot();
            $guards = DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'trigger' ORDER BY name");
            $migration = require $migrationPath; $migration->up();
            $this->assertSame($before, $snapshot());
            foreach ($guards as $guard) $this->assertSame($guard->sql, DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'trigger' AND name = ?", [$guard->name])->sql);
            $this->assertSame(0, DB::table('hitl_records')->count());
            $copy = $record->replicate(); $copy->forceFill(['request_number' => 'CR-PROVISIONAL-UPGRADE', 'priority' => null, 'concern_category_id' => null])->save();
            $this->assertNull($copy->fresh()->priority);
            try { $migration->down(); $this->fail('Automatic rollback must not discard evidence.'); }
            catch (\RuntimeException $error) { $this->assertStringContainsString('forward migration', $error->getMessage()); }
            $this->assertSame('Fictional historical human decision preserved exactly.', $record->fresh()->triageLog->review_notes);
        } finally {
            DB::setDefaultConnection($original); DB::purge('hitl_preservation');
        }
    }
}
