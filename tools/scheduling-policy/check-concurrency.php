<?php
declare(strict_types=1);

use App\Models\{AppointmentSchedule, ClassOffering, ConsultationRequest, FacultyAvailability, User};
use App\Services\{CaseLifecycleService, SchedulingPolicyService, SmartSchedulingService};
use App\Support\SchoolTime;
use Illuminate\Support\Facades\{Artisan, DB, Schema};
use Symfony\Component\Process\Process;

require __DIR__.'/bootstrap.php';
$running=[];$booted=false;
try {
    $manifest=realpath($argv[1]??'')?:'';$fixture=policyFixture('mysql',$manifest);$booted=true;
    policyCheck(DB::table('users')->count()===0 && Schema::hasTable('scheduling_policies'),'Use an empty leased active scheduling fixture.');
    $initial=app(SchedulingPolicyService::class)->current();
    policyCheck($initial->revision===1 && $initial->updated_by===null,'Use a default-policy fixture.');
    foreach(SchedulingPolicyService::DEFAULTS as $field=>$value) policyCheck($initial->$field===$value,'Unexpected initial policy.');
    policyCheck(Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true])===0,'Cannot seed race fixture.');
    $admin=User::where('role','admin')->sole();
    $otherAdmin=User::create(['name'=>'Policy second Admin','institutional_id'=>'POLICY-ADMIN-2','email'=>'policy-second@consulta.test','password'=>'password123','role'=>'admin','account_status'=>'active']);
    $request=ConsultationRequest::where('request_number','CR-DEMO-001')->sole();
    $request->update(['request_status'=>'faculty_review','reviewed_at'=>now(),'reviewed_by'=>$request->assigned_faculty_id]);
    $faculty=$request->faculty;$student=$request->student;
    ClassOffering::query()->update(['status'=>'inactive']);FacultyAvailability::query()->update(['is_active'=>false]);
    $date=SchoolTime::today()->addDays(8);$disallowed=collect(SchedulingPolicyService::DAYS)->first(fn($day)=>$day!==$date->format('l'));
    FacultyAvailability::create(['staff_user_id'=>$faculty->id,'availability_type'=>'specific_date','available_date'=>$date->toDateString(),
        'start_time'=>'13:00','end_time'=>'13:30','slot_duration_minutes'=>30,'mode'=>'Face-to-face','location_or_link'=>'Fictional policy race room','is_active'=>true]);
    $service=app(SchedulingPolicyService::class);$scheduler=app(SmartSchedulingService::class);
    $policyData=function(array $changes=[])use($service):array{
        $policy=$service->current();return array_replace($policy->only(['revision','availability_preview_days','appointment_suggestion_days',
            'default_slot_duration_minutes','appointment_reminder_hours'])+['allowed_weekdays'=>$service->allowedDays($policy)],$changes);
    };
    $proposalJob=function()use($scheduler,$request,$faculty):array{
        $candidate=$scheduler->recommendSlots($request->fresh(),250)->sole();
        return ['action'=>'propose','actor_id'=>$faculty->id,'request_id'=>$request->id,'candidate_key'=>$candidate->key,'expected_revision'=>0,'expected_head_id'=>0];
    };
    $snapshot=function():array{
        $out=[];foreach(['appointments','consultation_cases','consultation_requests','case_events','system_notifications','availability_slots'] as $table)
            $out[$table]=hash('sha256',DB::table($table)->orderBy('id')->get()->toJson());return $out;
    };
    $launch=function(string $name,array $jobs)use($fixture,$manifest,&$running):array{
        $directory=$fixture['directory'].'/race-'.$name.'-'.bin2hex(random_bytes(4));mkdir($directory,0700,true);$processes=[];
        foreach($jobs as $index=>$job){
            $path=$directory.'/worker-'.$index.'.json';policyWrite($path,$job);
            $process=new Process([PHP_BINARY,__DIR__.'/race-worker.php',$manifest,$path],$fixture['app_root']);$process->setTimeout(45);$process->start();$processes[]=$process;$running[]=$process;
        }
        $deadline=microtime(true)+20;$ids=[];
        foreach($processes as $index=>$process){
            $ready=$directory.'/worker-'.$index.'.ready.json';
            while(!is_file($ready)){policyCheck($process->isRunning(),'Worker stopped before ready: '.$process->getErrorOutput());policyCheck(microtime(true)<$deadline,'Worker readiness timed out.');usleep(10000);}
            $ids[]=json_decode(file_get_contents($ready),true)['connection_id'];
        }
        policyCheck(count(array_unique($ids))===count($ids),'Workers need independent connections.');
        touch($directory.'/go');return ['directory'=>$directory,'processes'=>$processes,'ids'=>$ids];
    };
    $observe=function(array $race,string $table):array{
        $deadline=microtime(true)+20;
        do{
            $ids=$race['ids'];$queries=DB::select('SELECT ID,INFO,STATE FROM information_schema.PROCESSLIST WHERE ID IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids);
            $blocked=array_filter($queries,fn($row)=>str_contains(strtolower((string)$row->INFO),$table)
                && (str_contains(strtolower((string)$row->INFO),'for update') || str_contains(strtolower((string)$row->INFO),'share mode')));
            if(count($blocked)===count($ids)){
                $evidence=['coordinator_connection'=>DB::selectOne('SELECT CONNECTION_ID() AS id')->id,'waiting_on'=>$table,'workers'=>$queries];
                policyWrite($race['directory'].'/barrier.json',$evidence);return $evidence;
            }
            foreach($race['processes'] as $process)policyCheck($process->isRunning(),'Worker exited before lock evidence: '.$process->getErrorOutput());
            policyCheck(microtime(true)<$deadline,'Workers not observed at expected lock: '.$table);usleep(10000);
        }while(true);
    };
    $finish=function(array $race,array $expected):array{
        $out=[];foreach($race['processes'] as $index=>$process){policyCheck($process->wait()===0,'Worker failed: '.$process->getErrorOutput());
            $out[]=json_decode(file_get_contents($race['directory'].'/worker-'.$index.'.result.json'),true,512,JSON_THROW_ON_ERROR);}
        $actual=array_column($out,'outcome');sort($actual);sort($expected);policyCheck($actual===$expected,'Unexpected concurrent policy outcomes.');
        policyWrite($race['directory'].'/result.json',['outcomes'=>$out]);return $out;
    };
    $results=[];

    DB::beginTransaction();DB::table('scheduling_policies')->where('id',1)->lockForUpdate()->first();
    $data=$policyData();$race=$launch('two-admins',[['action'=>'settings','actor_id'=>$admin->id,'input'=>array_replace($data,['availability_preview_days'=>14])],
        ['action'=>'settings','actor_id'=>$otherAdmin->id,'input'=>array_replace($data,['availability_preview_days'=>15])]]);
    $evidence=$observe($race,'scheduling_policies');DB::commit();$results['two_admin_same_revision']=['barrier'=>$evidence,'outcomes'=>$finish($race,['saved','rejected'])];
    policyCheck($service->current()->revision===2,'Two updates consumed the same expected revision.');

    foreach(['horizon'=>['appointment_suggestion_days'=>2],'weekday'=>['allowed_weekdays'=>[$disallowed]]] as $name=>$change){
        $service->save($admin,$policyData(['appointment_suggestion_days'=>28,'allowed_weekdays'=>SchedulingPolicyService::DAYS]));
        $job=$proposalJob();$before=$snapshot();
        DB::beginTransaction();DB::table('users')->where('id',min($student->id,$faculty->id))->lockForUpdate()->first();
        $race=$launch($name.'-changes-first',[$job]);$evidence=$observe($race,'users');
        $service->save($admin,$policyData($change));DB::commit();$out=$finish($race,['rejected']);
        policyCheck(($out[0]['status']??null)===422,'Stale proposal did not reject at candidate boundary.');
        policyCheck($before===$snapshot(),'Policy-first rejected proposal changed appointment history or availability.');
        $results[$name.'_change_before_proposal']=['barrier'=>$evidence,'outcomes'=>$out];
    }

    $service->save($admin,$policyData(['appointment_suggestion_days'=>28,'allowed_weekdays'=>SchedulingPolicyService::DAYS]));
    $job=$proposalJob();$beforeAvailability=DB::table('availability_slots')->orderBy('id')->get()->toJson();
    DB::beginTransaction();
    $appointment=$scheduler->propose($request->fresh(),$job['candidate_key'],$faculty,null,0,0)->fresh();
    $savedStart=$appointment->scheduled_start->toISOString();
    $race=$launch('proposal-commits-first',[['action'=>'settings','actor_id'=>$otherAdmin->id,'input'=>$policyData(['appointment_suggestion_days'=>1,'allowed_weekdays'=>[$disallowed]])]]);
    $evidence=$observe($race,'scheduling_policies');DB::commit();$out=$finish($race,['saved']);
    app(CaseLifecycleService::class)->confirm($appointment->fresh(),$student,$appointment->fresh()->revision);
    policyCheck($appointment->fresh()->status==='confirmed' && $appointment->fresh()->scheduled_start->toISOString()===$savedStart,'Later policy edit rewrote or prevented an established meeting.');
    policyCheck($beforeAvailability===DB::table('availability_slots')->orderBy('id')->get()->toJson(),'Policy save changed availability records.');
    $results['proposal_commit_before_policy_change']=['barrier'=>$evidence,'outcomes'=>$out,'existing_confirmation_preserved'=>true];

    $data=$policyData();DB::beginTransaction();DB::table('users')->where('id',$otherAdmin->id)->lockForUpdate()->first();
    $race=$launch('admin-deactivated',[['action'=>'settings','actor_id'=>$otherAdmin->id,'input'=>$data]]);$evidence=$observe($race,'users');
    DB::table('users')->where('id',$otherAdmin->id)->update(['account_status'=>'inactive']);DB::commit();
    $out=$finish($race,['rejected']);policyCheck(($out[0]['status']??null)===403,'Fresh inactive Admin authority was not denied.');
    policyCheck($service->current()->revision===$data['revision'],'Inactive Admin changed policy.');
    $results['admin_deactivated_before_lock']=['barrier'=>$evidence,'outcomes'=>$out];

    $result=['passed'=>true,'engine'=>DB::selectOne('SELECT VERSION() AS version')->version,'scenarios'=>count($results),'results'=>$results];
    policyActiveBaseline($fixture);$result['cleanup_users']=DB::table('users')->count();$result['cleanup_tables']=count(Schema::getTableListing(null,false));
    policyWrite($fixture['directory'].'/concurrency-result.json',$result);echo json_encode(['passed'=>true,'scenarios'=>count($results),'cleanup_users'=>$result['cleanup_users'],'cleanup_tables'=>$result['cleanup_tables']]).PHP_EOL;
}catch(Throwable $error){
    if($booted)while(DB::transactionLevel()>0)DB::rollBack();foreach($running as $process)if($process->isRunning())$process->stop();
    fwrite(STDERR,'Policy concurrency check failed: '.$error->getMessage().PHP_EOL);exit(1);
}
