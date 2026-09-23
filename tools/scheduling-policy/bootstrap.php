<?php
declare(strict_types=1);

function policyFixture(string $driver, ?string $manifest = null): array
{
    if (PHP_SAPI !== 'cli') throw new RuntimeException('CLI fixture only.');
    $root = dirname(__DIR__,2);
    if (!is_file($root.'/database/migrations/2026_09_24_000100_create_scheduling_policies_table.php')) throw new RuntimeException('The active scheduling-policy migration is required.');
    if ($driver === 'mysql') {
        require_once $root.'/tools/mysql-compat/bootstrap.php';
        $native = mysqlCompatibilityFixture($manifest ?? '');
        $directory = $native['directory'].'/scheduling-policy-active';
        if (!is_dir($directory)) mkdir($directory,0700,true);
    } elseif ($driver === 'sqlite') {
        $directory = str_replace('\\','/',dirname(__DIR__,6)).'/.tmp/scheduling-settings-20260924/public-sqlite-'.bin2hex(random_bytes(5));
        mkdir($directory,0700,true);touch($directory.'/database.sqlite');
        foreach (['framework/cache/data','framework/sessions','framework/views','logs','app/private','bootstrap/cache'] as $part) mkdir($directory.'/storage/'.$part,0700,true);
        $values = ['APP_ENV'=>'testing','APP_DEBUG'=>'false','APP_KEY'=>'base64:'.base64_encode(random_bytes(32)), 'APP_PREVIOUS_KEYS'=>'',
            'DB_CONNECTION'=>'sqlite','DB_DATABASE'=>$directory.'/database.sqlite','DB_URL'=>'',
            'LARAVEL_STORAGE_PATH'=>$directory.'/storage','VIEW_COMPILED_PATH'=>$directory.'/storage/framework/views',
            'CACHE_STORE'=>'array','SESSION_DRIVER'=>'array','MAIL_MAILER'=>'array','AUTH_EMAIL_ENABLED'=>'false','AUTH_REQUIRE_VERIFIED_EMAIL'=>'false',
            'CONCERN_AI_ENABLED'=>'false','SESSION_SUMMARY_ENABLED'=>'false','BCRYPT_ROUNDS'=>'4'];
        foreach (['CONFIG','ROUTES','EVENTS','SERVICES','PACKAGES'] as $kind) {
            $path=$directory.'/storage/bootstrap/cache/'.strtolower($kind).'.php';
            $values['APP_'.$kind.'_CACHE']=preg_match('/^[A-Za-z]:\//',$path)?substr($path,2):$path;
        }
        foreach($values as $key=>$value){putenv($key.'='.$value);$_ENV[$key]=$value;$_SERVER[$key]=$value;}
    } else throw new RuntimeException('Unsupported fixture driver.');
    require $root.'/vendor/autoload.php';
    $app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (!app()->environment('testing') || config('database.default')!==$driver || config('mail.default')!=='array') throw new RuntimeException('Wrong fixture configuration.');
    if ($driver==='mysql' && Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS name')->name!==$native['database']) throw new RuntimeException('Wrong native fixture.');
    if ($driver==='sqlite' && config('database.connections.sqlite.database')!==$directory.'/database.sqlite') throw new RuntimeException('Wrong SQLite fixture.');
    return ['driver'=>$driver,'directory'=>$directory,'app_root'=>$root];
}
function policyCheck(bool $condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
function policyWrite(string $path,array $value): void { file_put_contents($path,json_encode($value,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)); }
function policyActiveBaseline(array $fixture): void
{
    policyCheck(Illuminate\Support\Facades\Artisan::call('migrate:fresh',['--force'=>true])===0,'Cannot restore disposable active baseline.');
    policyCheck(Illuminate\Support\Facades\DB::table('users')->count()===0,'Disposable cleanup retained fixture users.');
    $policy = Illuminate\Support\Facades\DB::table('scheduling_policies')->first();
    policyCheck($policy && (int)$policy->id===1 && (int)$policy->revision===1 && $policy->updated_by===null,'Disposable cleanup did not restore the default policy.');
    foreach(App\Services\SchedulingPolicyService::DEFAULTS as $field=>$value) policyCheck((int)$policy->$field===$value,'Unexpected restored default.');
}
