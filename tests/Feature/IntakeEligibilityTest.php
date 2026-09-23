<?php

namespace Tests\Feature;

use App\Http\Controllers\ProfileController;
use App\Models\{AuditLog,IntakeRoute,User};
use App\Services\IntakeEligibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Route};
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class IntakeEligibilityTest extends TestCase
{
    use RefreshDatabase;
    private function user(string $role='faculty',?string $title='Faculty Adviser'): User
    {
        $number=User::withTrashed()->count()+1;
        return User::forceCreate(['name'=>'Fictional eligibility '.$number,'institutional_id'=>'EL-'.$number,'email'=>'eligibility-'.$number.'@example.test',
            'password'=>'password123','role'=>$role,'account_status'=>'active','position_title'=>$title,'email_verified_at'=>now()]);
    }
    private function revisions(): array{return IntakeRoute::orderBy('route_code')->pluck('revision','route_code')->all();}
    private function change(User $user,array $attributes,bool $deleting=false): User
    {
        return DB::transaction(function() use($user,$attributes,$deleting){
            $locked=User::withTrashed()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            return app(IntakeEligibilityService::class)->mutate($locked,$attributes,function() use($locked,$attributes,$deleting){
                $locked->forceFill($attributes)->save();if($deleting)$locked->delete();return $locked;
            },$deleting);
        });
    }
    public function test_staff_creation_bumps_only_destination_generation_and_preserves_configuration_author_date(): void
    {
        $before=IntakeRoute::where('route_code','faculty_adviser')->sole()->getAttributes();
        $user=DB::transaction(fn()=>app(IntakeEligibilityService::class)->mutate(null,['role'=>'faculty','account_status'=>'active','position_title'=>'Faculty Member'],fn()=>$this->user('faculty','Faculty Member')));
        $this->assertSame('faculty',$user->role);$this->assertSame(['dean'=>0,'faculty_adviser'=>1,'guidance_sao'=>0],$this->revisions());
        $after=IntakeRoute::where('route_code','faculty_adviser')->sole()->getAttributes();unset($before['revision'],$after['revision']);$this->assertSame($before,$after);
    }
    public function test_student_creation_does_not_change_any_recipient_generation(): void
    {
        DB::transaction(fn()=>app(IntakeEligibilityService::class)->mutate(null,['role'=>'student','account_status'=>'active','position_title'=>null],fn()=>$this->user('student',null)));
        $this->assertSame(['dean'=>0,'faculty_adviser'=>0,'guidance_sao'=>0],$this->revisions());
    }
    public function test_faculty_title_membership_is_conservative_across_case_and_nonadviser_labels(): void
    {
        $user=$this->user();
        foreach(['faculty adviser','Faculty Adviser ','Lecturer','Professor'] as $index=>$title){$this->change($user,['position_title'=>$title]);
            $this->assertSame($index+1,IntakeRoute::where('route_code','faculty_adviser')->sole()->revision);}
        $this->assertSame(0,IntakeRoute::where('route_code','dean')->sole()->revision);
    }
    public function test_deactivation_reactivation_and_soft_deletion_each_bump_generation_once(): void
    {
        $user=$this->user();$this->change($user,['account_status'=>'inactive']);$this->change($user,['account_status'=>'active']);
        $this->change($user,['account_status'=>'inactive'],true);
        $this->assertSame(3,IntakeRoute::where('route_code','faculty_adviser')->sole()->revision);
        $this->assertTrue($user->fresh()->trashed());
    }
    public function test_declared_role_change_bumps_old_and_new_slots_atomically(): void
    {
        $user=$this->user();$this->change($user,['role'=>'dean']);
        $this->assertSame(['dean'=>1,'faculty_adviser'=>1,'guidance_sao'=>0],$this->revisions());
        $this->change($user,['role'=>'guidance_sao']);$this->assertSame(['dean'=>2,'faculty_adviser'=>1,'guidance_sao'=>1],$this->revisions());
    }
    public function test_nonmembership_changes_do_not_invalidate_routing_snapshot(): void
    {
        $user=$this->user();$this->change($user,['name'=>'Updated fictional name','email'=>'updated@example.test','contact_number'=>'000',
            'office_location'=>'Updated office','notification_email_enabled'=>true]);
        $dean=$this->user('dean','College Dean');$this->change($dean,['position_title'=>'Updated display title']);
        $this->assertSame(['dean'=>0,'faculty_adviser'=>0,'guidance_sao'=>0],$this->revisions());
    }
    public function test_membership_generation_updates_even_when_global_intake_is_disabled_or_assigned(): void
    {
        $user=$this->user();$route=IntakeRoute::where('route_code','faculty_adviser')->sole();$route->update(['mode'=>'disabled']);
        $this->change($user,['position_title'=>'Lecturer']);$this->assertSame(1,$route->fresh()->revision);$this->assertSame('disabled',$route->fresh()->mode);
        $route->update(['mode'=>'assigned','recipient_user_id'=>$user->id]);$this->change($user,['account_status'=>'inactive']);
        $this->assertSame(2,$route->fresh()->revision);$this->assertSame($user->id,$route->fresh()->recipient_user_id);
    }
    public function test_callback_failure_rolls_back_generation_and_user_mutation(): void
    {
        $user=$this->user();try{DB::transaction(function() use($user){$locked=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            app(IntakeEligibilityService::class)->mutate($locked,['account_status'=>'inactive'],function() use($locked){$locked->update(['account_status'=>'inactive']);throw new RuntimeException('Fictional write failure');});
        });$this->fail('Expected failure.');}catch(RuntimeException $e){$this->assertSame('Fictional write failure',$e->getMessage());}
        $this->assertSame('active',$user->fresh()->account_status);$this->assertSame(0,IntakeRoute::where('route_code','faculty_adviser')->sole()->revision);
    }
    public function test_undeclared_eligibility_change_rejects_and_rolls_back(): void
    {
        $user=$this->user();try{DB::transaction(function() use($user){$locked=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            app(IntakeEligibilityService::class)->mutate($locked,['name'=>'Safe change'],function() use($locked){$locked->update(['account_status'=>'inactive']);return $locked;});
        });$this->fail('Unexpected eligibility write permitted.');}catch(LogicException $e){$this->assertStringContainsString('declared eligibility',$e->getMessage());}
        $this->assertSame('active',$user->fresh()->account_status);$this->assertSame(0,IntakeRoute::where('route_code','faculty_adviser')->sole()->revision);
    }
    public function test_missing_slot_or_revision_overflow_rejects_before_account_write(): void
    {
        $user=$this->user();$route=IntakeRoute::where('route_code','faculty_adviser')->sole();$route->update(['revision'=>4294967295]);
        try{$this->change($user,['account_status'=>'inactive']);$this->fail('Overflow permitted.');}catch(ValidationException $e){$this->assertArrayHasKey('account',$e->errors());}
        $route->delete();try{$this->change($user,['account_status'=>'inactive']);$this->fail('Missing slot permitted.');}catch(ValidationException $e){$this->assertArrayHasKey('account',$e->errors());}
        $this->assertSame('active',$user->fresh()->account_status);
    }
    public function test_faculty_cannot_self_designate_or_clear_admin_managed_routing_title(): void
    {
        $user=$this->user('faculty','Faculty Member');$before=$this->revisions();
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertDontSee('name="position_title"',false)->assertSee('Faculty Member');
        $this->actingAs($user)->put(route('profile.update'),['name'=>$user->name,'position_title'=>'Faculty Adviser'])->assertSessionHasErrors('position_title');
        $this->assertSame('Faculty Member',$user->fresh()->position_title);$this->assertSame($before,$this->revisions());
        $this->assertDatabaseCount('audit_logs',0);$this->assertDatabaseCount('system_notifications',0);
    }
    public function test_faculty_can_update_contact_without_sending_title_and_office_staff_keep_display_title(): void
    {
        $user=$this->user();$this->actingAs($user)->put(route('profile.update'),['name'=>$user->name,'contact_number'=>'09000000000'])->assertSessionHasNoErrors();
        $this->assertSame('Faculty Adviser',$user->fresh()->position_title);$this->assertSame('09000000000',$user->fresh()->contact_number);
        $dean=$this->user('dean','College Dean');$this->flushSession();$this->actingAs($dean)->put(route('profile.update'),['name'=>$dean->name,'position_title'=>'Updated office display title'])->assertSessionHasNoErrors();
        $this->assertSame('Updated office display title',$dean->fresh()->position_title);$this->assertSame(['dean'=>0,'faculty_adviser'=>0,'guidance_sao'=>0],$this->revisions());
    }
    public function test_profile_rechecks_a_current_active_account_under_lock(): void
    {
        $user=$this->user();$request=\Illuminate\Http\Request::create('/profile','PUT',['name'=>'Attempt after revocation']);$request->setUserResolver(fn()=>$user);
        User::whereKey($user->id)->update(['account_status'=>'inactive']);
        try{app(ProfileController::class)->update($request);$this->fail('Stale profile session permitted.');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->assertSame($user->name,$user->fresh()->name);$this->assertDatabaseCount('audit_logs',0);
    }
    public function test_registration_remains_student_only_even_with_forged_role_and_title(): void
    {
        $this->post(route('register.submit'),['name'=>'Fictional registered student','school_id_number'=>'00998877','email'=>'registered@example.test',
            'password'=>'Password1234','password_confirmation'=>'Password1234','role'=>'faculty','position_title'=>'Faculty Adviser'])->assertSessionHasNoErrors();
        $created=User::where('email','registered@example.test')->sole();$this->assertSame('student',$created->role);$this->assertNull($created->position_title);
        $this->assertSame(['dean'=>0,'faculty_adviser'=>0,'guidance_sao'=>0],$this->revisions());
    }
    public function test_runtime_route_inventory_uses_managed_account_writers_only(): void
    {
        $actions=collect(Route::getRoutes()->getRoutes())->map(fn($route)=>['methods'=>$route->methods(),'uri'=>$route->uri(),'action'=>$route->getActionName()]);
        $legacy=$actions->filter(fn($route)=>str_contains($route['action'],'AdminController@') || preg_match('/ProposalDemoController@(storeAdminUser|toggleAdminUser|deleteAdminUser)/',$route['action']));
        $this->assertCount(0,$legacy);$this->assertSame('App\\Http\\Controllers\\AdminAccountController@store',Route::getRoutes()->getByName('admin.users.store')->getActionName());
        $this->assertSame('App\\Http\\Controllers\\AdminAccountController@update',Route::getRoutes()->getByName('admin.users.update')->getActionName());
        $this->assertSame('App\\Http\\Controllers\\AdminAccountController@toggle',Route::getRoutes()->getByName('admin.users.toggle')->getActionName());
        $this->assertSame('App\\Http\\Controllers\\AdminAccountController@destroy',Route::getRoutes()->getByName('admin.users.destroy')->getActionName());
    }
}
