<?php
namespace Tests\Feature;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role='student', array $extra=[]): User
    {
        return User::create(array_merge(['name'=>'Private Audit Fixture','institutional_id'=>uniqid('AUD-'),'email'=>uniqid().'@example.test','password'=>'password123','role'=>$role,'account_status'=>'active'], $extra));
    }
    private function failAuditWrites(): void
    {
        DB::unprepared("CREATE TRIGGER fail_audit_insert BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'test audit failure'); END");
    }
    public function test_service_records_only_safe_structured_metadata(): void
    {
        $user=$this->user();
        $log=app(AuditService::class)->log('account.status_changed',$user,$user,[
            'account_status'=>'inactive','role'=>'student','academic_term_id'=>3,'is_active'=>false,
            'password'=>'private-password','email'=>'secret@example.test','name'=>'Secret Name',
            'reason'=>'private concern','ip_address'=>'192.0.2.1','nested'=>['password'=>'hidden'],
            'status'=>'private freetext','assigned_user_id'=>'email@example.test','faculty_user_id'=>['nested'=>'private'],
            'changed_fields'=>['name','password','secret@example.test',['name'=>'private']],
        ]);
        $this->assertSame(['account_status'=>'inactive','role'=>'student','academic_term_id'=>3,'is_active'=>false,'changed_fields'=>['name','password']],$log->facts);
        $this->assertSame($user->id,$log->actor_user_id);
        $this->assertSame('user',$log->subject_type);
        $this->assertSame($user->id,$log->subject_id);
        $this->assertStringNotContainsString('private',strtolower($log->toJson()));
        $this->assertStringNotContainsString('example.test',$log->toJson());
    }
    public function test_unknown_actions_cannot_be_used_as_a_free_text_channel(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(AuditService::class)->log('private concern content');
    }
    public function test_numeric_html_form_ids_are_normalized_without_accepting_free_text(): void
    {
        $log=app(AuditService::class)->log('academic.instructor_assigned',null,null,['faculty_user_id'=>'42','assigned_user_id'=>'42 secret','academic_term_id'=>'999999999999999999999999']);
        $this->assertSame(['faculty_user_id'=>42],$log->facts);
    }
    public function test_unknown_subject_types_are_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(AuditService::class)->log('account.created',null,new AuditLog());
    }
    public function test_eloquent_cannot_update_audit_records(): void
    {
        $log=app(AuditService::class)->log('account.login_failed');
        $this->expectException(LogicException::class);
        $log->update(['action'=>'account.login_succeeded']);
    }
    public function test_eloquent_cannot_delete_audit_records(): void
    {
        $log=app(AuditService::class)->log('account.login_failed');
        $this->expectException(LogicException::class);
        $log->delete();
    }
    public function test_sqlite_guards_block_bulk_update_delete_and_quiet_writes(): void
    {
        $log=app(AuditService::class)->log('account.login_failed');
        foreach ([fn()=>DB::table('audit_logs')->update(['action'=>'account.login_succeeded']),
            fn()=>DB::table('audit_logs')->delete(), fn()=>$log->updateQuietly(['action'=>'account.login_succeeded']),
            fn()=>DB::statement("INSERT OR REPLACE INTO audit_logs (id,category,action,facts,occurred_at) VALUES (?, 'account', 'account.login_succeeded', '{}', '2026-09-18 00:00:00')",[$log->id])] as $change) {
            try { $change(); $this->fail('Audit mutation unexpectedly succeeded.'); }
            catch (\Illuminate\Database\QueryException $error) { $this->assertStringContainsString('Audit records cannot',$error->getMessage()); }
        }
        $this->assertSame('account.login_failed',$log->fresh()->action);
        $this->assertDatabaseCount('audit_logs',1);
    }
    public function test_user_deletion_preserves_stable_audit_references(): void
    {
        $user=$this->user();
        $log=app(AuditService::class)->log('account.created',$user,$user);
        $id=$user->id;
        $user->forceDelete();
        $this->assertSame($id,$log->fresh()->actor_user_id);
        $this->assertSame($id,$log->fresh()->subject_id);
    }
    public function test_registration_creates_audit_without_credentials(): void
    {
        $this->post(route('register.submit'),['name'=>'RegistrationSecret','school_id_number'=>'87654321','email'=>'registeraudit@example.test','password'=>'password123','password_confirmation'=>'password123'])->assertRedirect(route('student.dashboard'));
        $log=AuditLog::sole();
        $this->assertSame('account.registered',$log->action);
        $this->assertStringNotContainsString('RegistrationSecret',$log->toJson());
        $this->assertStringNotContainsString('password123',$log->toJson());
    }
    public function test_registration_rolls_back_when_audit_insert_fails(): void
    {
        $this->failAuditWrites();
        $this->post(route('register.submit'),['name'=>'RegistrationSecret','school_id_number'=>'87654321','email'=>'registeraudit@example.test','password'=>'password123','password_confirmation'=>'password123'])->assertStatus(500);
        $this->assertDatabaseMissing('users',['email'=>'registeraudit@example.test']);
        $this->assertGuest();
    }
    public function test_failed_and_throttled_login_events_are_anonymous(): void
    {
        $user=$this->user();
        for($i=0;$i<6;$i++) $this->post(route('login.submit'),['email'=>$user->email,'password'=>'wrong-secret'])->assertSessionHasErrors('email');
        $this->assertSame(5,AuditLog::where('action','account.login_failed')->count());
        $this->assertSame(1,AuditLog::where('action','account.login_throttled')->count());
        foreach(AuditLog::all() as $log) {
            $this->assertNull($log->actor_user_id);
            $this->assertNull($log->subject_id);
            $this->assertSame([],$log->facts);
            $this->assertStringNotContainsString($user->email,$log->toJson());
        }
    }
    public function test_success_login_logout_and_inactive_attempt_are_recorded(): void
    {
        $user=$this->user();
        $this->post(route('login.submit'),['email'=>$user->email,'password'=>'password123'])->assertRedirect(route('dashboard.redirect'));
        $this->assertDatabaseHas('audit_logs',['action'=>'account.login_succeeded','actor_user_id'=>$user->id]);
        $this->post(route('logout'))->assertRedirect(route('landing'));
        $this->assertDatabaseHas('audit_logs',['action'=>'account.logged_out','actor_user_id'=>$user->id]);
        $user->update(['account_status'=>'inactive']);
        $this->post(route('login.submit'),['email'=>$user->email,'password'=>'password123'])->assertSessionHasErrors('email');
        $this->assertDatabaseHas('audit_logs',['action'=>'account.login_inactive','actor_user_id'=>$user->id]);
        $this->assertGuest();
    }
    public function test_login_audit_failure_clears_authentication_and_rolls_back_last_login(): void
    {
        $user=$this->user();
        $this->failAuditWrites();
        $this->post(route('login.submit'),['email'=>$user->email,'password'=>'password123'])->assertStatus(500);
        $this->assertGuest();
        $this->assertNull($user->fresh()->last_login_at);
    }
    public function test_logout_audit_failure_still_invalidates_session(): void
    {
        $user=$this->user();
        $this->failAuditWrites();
        $this->actingAs($user)->withSession(['private_marker'=>'secret'])->post(route('logout'))->assertStatus(500)->assertSessionMissing('private_marker');
        $this->assertGuest();
    }
    public function test_profile_and_password_changes_are_audited_without_values(): void
    {
        $user=$this->user();
        $this->actingAs($user)->put(route('profile.update'),['name'=>'Changed Secret Name','contact_number'=>'09123456789'])->assertRedirect();
        $log=AuditLog::where('action','account.profile_updated')->sole();
        $this->assertContains('name',$log->facts['changed_fields']);
        $this->assertStringNotContainsString('Changed Secret Name',$log->toJson());
        $this->assertStringNotContainsString('09123456789',$log->toJson());
        $this->put(route('profile.password.update'),['current_password'=>'password123','password'=>'newpassword123','password_confirmation'=>'newpassword123'])->assertRedirect();
        $this->assertTrue(Hash::check('newpassword123',$user->fresh()->password));
        $this->assertSame([],AuditLog::where('action','account.password_changed')->sole()->facts);
    }
    public function test_profile_change_and_notification_roll_back_on_audit_failure(): void
    {
        $user=$this->user();
        $this->failAuditWrites();
        $this->actingAs($user)->put(route('profile.update'),['name'=>'Changed Secret Name'])->assertStatus(500);
        $this->assertSame('Private Audit Fixture',$user->fresh()->name);
        $this->assertDatabaseCount('system_notifications',0);
    }
    public function test_password_change_rolls_back_on_audit_failure(): void
    {
        $user=$this->user();
        $this->failAuditWrites();
        $this->actingAs($user)->put(route('profile.password.update'),['current_password'=>'password123','password'=>'newpassword123','password_confirmation'=>'newpassword123'])->assertStatus(500);
        $this->assertTrue(Hash::check('password123',$user->fresh()->password));
        $this->assertDatabaseCount('system_notifications',0);
    }
    public function test_only_active_admin_can_read_audit_page(): void
    {
        $this->get(route('admin.audit.index'))->assertRedirect(route('login'));
        foreach(['student','faculty','dean','guidance_sao'] as $role) {
            $this->flushSession();
            $this->actingAs($this->user($role))->get(route('admin.audit.index'))->assertForbidden();
        }
        $admin=$this->user('admin');
        $log=app(AuditService::class)->log('account.created',$admin,$admin);
        $this->flushSession();
        $this->actingAs($admin)->get(route('admin.audit.index'))->assertOk()->assertSee('Account Created')->assertSee('Time (PHT)');
        $this->post(route('admin.audit.index'))->assertStatus(405);
        $this->delete(route('admin.audit.index'))->assertStatus(405);
        $admin->update(['account_status'=>'inactive']);
        $this->actingAs($admin)->get(route('admin.audit.index'))->assertRedirect(route('login'));
    }
    public function test_manila_date_filter_uses_utc_bounds_including_last_second(): void
    {
        $admin=$this->user('admin');
        foreach(['2026-09-17 15:59:59','2026-09-17 16:00:00','2026-09-18 15:59:59','2026-09-18 16:00:00'] as $instant) {
            $this->travelTo(CarbonImmutable::parse($instant,'UTC'));
            app(AuditService::class)->log('account.created',$admin,$admin);
        }
        $this->travelBack();
        $response=$this->actingAs($admin)->get(route('admin.audit.index',['from'=>'2026-09-18','to'=>'2026-09-18']));
        $response->assertOk()->assertViewHas('logs',fn($logs)=>$logs->total()===2 && $logs->pluck('id')->all()===[3,2]);
        $response->assertSee('Sep 18, 2026 12:00:00 AM')->assertSee('Sep 18, 2026 11:59:59 PM');
        $this->get(route('admin.audit.index',['to'=>'2026-09-17']))->assertOk()->assertViewHas('logs',fn($logs)=>$logs->total()===1);
    }
    public function test_action_actor_and_invalid_filters(): void
    {
        $admin=$this->user('admin'); $other=$this->user();
        app(AuditService::class)->log('account.created',$admin,$other);
        app(AuditService::class)->log('account.created',$other,$other);
        app(AuditService::class)->log('account.profile_updated',$other,$other);
        $this->actingAs($admin)->get(route('admin.audit.index',['action'=>'account.created','actor_id'=>$other->id]))->assertOk()->assertViewHas('logs',fn($logs)=>$logs->total()===1);
        $this->get(route('admin.audit.index',['from'=>'not-a-date']))->assertSessionHasErrors('from');
        $this->get(route('admin.audit.index',['from'=>'2026-09-18','to'=>'2026-09-17']))->assertSessionHasErrors('to');
        $this->get(route('admin.audit.index',['action'=>'secret text']))->assertSessionHasErrors('action');
    }
}
