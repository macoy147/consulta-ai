<?php
declare(strict_types=1);

require __DIR__.'/bootstrap.php';
try {
    $fixture=mysqlCompatibilityFixture($argv[1] ?? '');
    $root=dirname(__DIR__,2);
    require $root.'/vendor/autoload.php';
    $app=require $root.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $variables=Illuminate\Support\Facades\DB::select("SHOW VARIABLES WHERE Variable_name IN ('version','version_comment','port','datadir','bind_address','sql_mode','log_bin','transaction_isolation','tx_isolation','lower_case_table_names','character_set_server','collation_server')");
    $environment=[];foreach($variables as $row)$environment[$row->Variable_name]=$row->Value;
    $result=['driver'=>Illuminate\Support\Facades\DB::getDriverName(),'fixture_database_matches'=>Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS name')->name===$fixture['database'],
        'restricted_grants_verified'=>true,'mail_transport'=>config('mail.default'),'environment'=>$environment,
        'table_count'=>count(Illuminate\Support\Facades\Schema::getTableListing(null,false)),
        'history_triggers'=>Illuminate\Support\Facades\DB::table('information_schema.TRIGGERS')->whereRaw('TRIGGER_SCHEMA=DATABASE()')->where('TRIGGER_NAME','not like','compatibility_%')->count()];
    if(!$result['fixture_database_matches'] || $result['mail_transport']!=='array')throw new RuntimeException('Fixture identity or mail isolation differs.');
    file_put_contents($fixture['directory'].'/environment.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $error){fwrite(STDERR,json_encode(['passed'=>false,'error_type'=>get_class($error)]).PHP_EOL);exit(1);}
