<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
$fixture=mysqlCompatibilityFixture($argv[1] ?? '');
$root=dirname(__DIR__,2);
chdir($root);
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (DB::selectOne('SELECT DATABASE() AS db')->db !== $fixture['database']) throw new RuntimeException('Unexpected application database.');
if (DB::table('users')->exists()) throw new RuntimeException('Migration probe requires an empty, freshly migrated fixture; do not reuse saved data.');
app(Database\Seeders\ConsultaDemoSeeder::class)->run();
$case=DB::table('consultation_cases')->first();
$faculty=DB::table('users')->where('role','faculty')->value('id');
$dean=DB::table('users')->where('role','dean')->value('id');
$plan=['consultation_case_id'=>$case->id,'created_by'=>$faculty,'title'=>'Fictional migration plan','status'=>'draft'];
$planId=DB::table('case_action_plans')->insertGetId($plan);
DB::table('case_action_plan_items')->insert(['case_action_plan_id'=>$planId,'sort_order'=>1,'text'=>'Fictional migration task','due_on'=>'2026-09-22','status'=>'pending']);
DB::table('office_case_records')->insert(['consultation_case_id'=>$case->id,'created_by'=>$dean,'record_type'=>'dean_decision','status'=>'draft','title'=>'Fictional migration office','outcome'=>'approved','recorded_on'=>'2026-09-21']);
app(App\Services\AuditService::class)->log('account.login_failed');

$snapshot=function (): string {
    $tables=Schema::getTableListing(); sort($tables); $values=[];
    foreach($tables as $table) {
        $name=str_contains($table,'.') ? substr($table,strrpos($table,'.')+1) : $table;
        if ($name==='migrations') continue;
        $columns=array_values(array_diff(Schema::getColumnListing($name),['unfinished_case_key','unfinished_referral_key']));
        $rows=DB::table($name)->get($columns)->map(fn($row)=>(array)$row)->all();
        usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b))); $values[$name]=$rows;
    }
    return hash('sha256',json_encode($values,JSON_THROW_ON_ERROR));
};
$migration=require $root.'/database/migrations/2026_09_21_000020_add_mysql_record_guards.php';
$before=$snapshot(); $migration->down();
if ($before!==$snapshot()) throw new RuntimeException('Down changed stored record values.');
$duplicate=DB::table('case_action_plans')->insertGetId($plan);
try { $migration->up(); throw new LogicException('Conflicting old plans were accepted.'); }
catch (RuntimeException $error) {
    if ($error instanceof LogicException || !str_starts_with($error->getMessage(),'Unfinished record conflicts')) throw $error;
}
if (Schema::hasColumn('case_action_plans','unfinished_case_key')) throw new RuntimeException('Conflict preflight changed the schema.');
DB::table('case_action_plans')->where('id',$duplicate)->delete();
$officeDuplicate=(array)DB::table('office_case_records')->first();
unset($officeDuplicate['id']);
$officeDuplicateId=DB::table('office_case_records')->insertGetId($officeDuplicate);
try { $migration->up(); throw new LogicException('Conflicting old office records were accepted.'); }
catch (RuntimeException $error) {
    if ($error instanceof LogicException || !str_starts_with($error->getMessage(),'Unfinished record conflicts')) throw $error;
}
if (Schema::hasColumn('case_action_plans','unfinished_case_key') || Schema::hasColumn('office_case_records','unfinished_case_key')) {
    throw new RuntimeException('Office conflict preflight changed the schema.');
}
DB::table('office_case_records')->where('id',$officeDuplicateId)->delete();
// Reproduce the legacy server's implicit definitions on this disposable schema only.
foreach (['consultation_requests'=>'submitted_at','consultation_cases'=>'opened_at','referrals'=>'referred_at',
    'case_events'=>'occurred_at','system_notifications'=>'delivered_at','audit_logs'=>'occurred_at'] as $table=>$column) {
    DB::statement("ALTER TABLE `{$table}` MODIFY COLUMN `{$column}` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
}
if ($before!==$snapshot()) throw new RuntimeException('Legacy schema setup changed stored record values.');
$migration->up();
if ($before!==$snapshot()) throw new RuntimeException('Up changed stored record values.');
$migration->up();
if ($before!==$snapshot()) throw new RuntimeException('Idempotent up changed stored record values.');
$result=['server'=>$fixture['server_version'],'database'=>$fixture['database'],'checks'=>[
    'down_preserves_records'=>true,'duplicate_preflight_precedes_ddl'=>true,'duplicate_office_preflight_precedes_ddl'=>true,'up_preserves_records'=>true,'repeat_up_preserves_records'=>true,
    'legacy_timestamp_correction_preserves_all_record_values'=>true,
    'triggers'=>DB::table('information_schema.TRIGGERS')->whereRaw('TRIGGER_SCHEMA=DATABASE()')->count(),
]];
file_put_contents($fixture['directory'].'/migration-result.json',json_encode($result,JSON_PRETTY_PRINT));
echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;
