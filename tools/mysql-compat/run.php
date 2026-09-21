<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
try { $fixture=mysqlCompatibilityFixture($argv[1] ?? ''); }
catch (Throwable $error) { fwrite(STDERR, "Fixture validation failed (".get_class($error).", code ".$error->getCode().").\n"); exit(2); }
$root=dirname(__DIR__,2);
chdir($root);
require $root.'/vendor/autoload.php';
$mode=$argv[2] ?? '';
if (in_array($mode,['test','test-sqlite'],true)) {
    if ($mode==='test-sqlite') foreach (['DB_CONNECTION'=>'sqlite','DB_DATABASE'=>':memory:'] as $key=>$value) {
        putenv($key.'='.$value); $_ENV[$key]=$value; $_SERVER[$key]=$value;
    }
    $args=array_merge([$root.'/vendor/bin/phpunit','--configuration',$root.'/phpunit.xml','--colors=never'],array_slice($argv,3));
    exit((new PHPUnit\TextUI\Application)->run($args));
}
if (!in_array($mode,['migrate','seed','status'],true)) { fwrite(STDERR,"Use migrate, seed, status, test, or test-sqlite.\n"); exit(2); }
$app=require $root.'/bootstrap/app.php';
$kernel=$app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
if (config('database.default') !== 'mysql' || Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db !== $fixture['database']) throw new RuntimeException('Application target differs from fixture.');
$command=match($mode) { 'migrate'=>'migrate', 'seed'=>'db:seed', 'status'=>'migrate:status' };
exit($kernel->call($command,['--no-interaction'=>true],new Symfony\Component\Console\Output\ConsoleOutput));
