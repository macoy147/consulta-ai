<?php

// Only this development copy may be upgraded; never connect this helper to MySQL.
require __DIR__.'/verify-development.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

$tables = ['users','subjects','academic_terms','study_loads','staff_profiles','student_profiles',
    'class_offerings','faculty_assignments','concern_categories','study_load_items','consultation_requests',
    'availability_slots','consultation_cases','routing_decisions','ai_assessments','referrals','appointments','case_notes'];
$counts = fn () => collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
$before = $counts();
$appointmentInstants = fn () => hash('sha256', DB::table('appointments')->orderBy('id')
    ->get(['id','scheduled_start','scheduled_end'])->toJson());
$beforeInstants = $appointmentInstants();
$directory = storage_path('app/private/development-backups');
if (! is_dir($directory)) mkdir($directory, 0700, true);
$backup = $directory.'/before-migration-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.sqlite';
DB::connection()->getPdo()->prepare('VACUUM INTO ?')->execute([$backup]);
$status = Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
echo Artisan::output();
if ($status !== 0) {
    fwrite(STDERR, "Migration failed. The local backup has been retained.\n");
    exit($status);
}
if ($before !== $counts()) {
    fwrite(STDERR, "Core record counts changed during upgrade; review the retained backup before continuing.\n");
    exit(1);
}
if ($beforeInstants !== $appointmentInstants()) {
    fwrite(STDERR, "Appointment instants changed during upgrade; review the retained backup.\n");
    exit(1);
}
echo "Development upgrade complete. Existing core record counts unchanged.\n";
echo "Existing appointment instants unchanged.\n";
echo 'Backup: '.$backup.PHP_EOL;
