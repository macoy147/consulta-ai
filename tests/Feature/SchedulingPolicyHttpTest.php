<?php

namespace Tests\Feature;

use App\Models\{SchedulingPolicy, User};
use App\Services\SchedulingPolicyService;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchedulingPolicyHttpTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp();$this->seed(ConsultaDemoSeeder::class); }
    private function data(array $changes=[]): array { return array_replace(['revision'=>1,'availability_preview_days'=>14,'appointment_suggestion_days'=>30,'default_slot_duration_minutes'=>45,'appointment_reminder_hours'=>12,'allowed_weekdays'=>['Monday','Wednesday']],$changes); }
    private function admin(): User { return User::where('role','admin')->sole(); }

    public function test_admin_form_and_atomic_save_show_current_revision_without_overview(): void
    {
        $this->actingAs($this->admin())->get(route('admin.settings'))->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertSee('Scheduling settings')->assertSee('Conflict checks enabled')->assertSee('System defaults')
            ->assertDontSee('Coming soon')->assertDontSee('Configure slot duration');
        $this->put(route('admin.settings.update'),$this->data())->assertRedirect(route('admin.settings'));
        $this->get(route('admin.settings'))->assertOk()->assertSee('Scheduling settings saved.')->assertSee($this->admin()->name);
        $this->assertSame(2,SchedulingPolicy::findOrFail(1)->revision);
    }

    public function test_guest_and_other_roles_cannot_read_or_save(): void
    {
        $this->get(route('admin.settings'))->assertRedirect(route('login'));
        $this->put(route('admin.settings.update'),$this->data())->assertRedirect(route('login'));
        foreach(User::where('role','!=','admin')->get()->unique('role') as $user){
            $this->actingAs($user)->get(route('admin.settings'))->assertForbidden();
            $this->put(route('admin.settings.update'),$this->data())->assertForbidden();
        }
        $this->assertSame(1,SchedulingPolicy::findOrFail(1)->revision);
    }

    public function test_malformed_old_values_redisplay_without_array_rendering_errors(): void
    {
        $this->actingAs($this->admin())->from(route('admin.settings'))->put(route('admin.settings.update'),$this->data([
            'availability_preview_days'=>['x'],'default_slot_duration_minutes'=>['x'],'allowed_weekdays'=>'Monday','revision'=>['x']]))
            ->assertRedirect(route('admin.settings'))->assertSessionHasErrors(['availability_preview_days','default_slot_duration_minutes','allowed_weekdays','revision']);
        $this->get(route('admin.settings'))->assertOk()->assertSee('Scheduling settings');
        $this->assertSame(1,SchedulingPolicy::findOrFail(1)->revision);
    }

    public function test_stale_and_unsupported_fields_cannot_change_settings(): void
    {
        $this->actingAs($this->admin())->put(route('admin.settings.update'),$this->data())->assertRedirect();
        $this->from(route('admin.settings'))->put(route('admin.settings.update'),$this->data(['appointment_reminder_hours'=>1]))->assertSessionHasErrors('revision');
        $this->put(route('admin.settings.update'),$this->data(['revision'=>2,'conflict_checks'=>false]))->assertSessionHasErrors('settings');
        $this->assertSame(12,SchedulingPolicy::findOrFail(1)->appointment_reminder_hours);
        $this->assertSame(2,SchedulingPolicy::findOrFail(1)->revision);
    }

    public function test_new_availability_uses_default_but_preserves_existing_windows_and_explicit_duration(): void
    {
        $faculty=User::where('email','faculty4@consulta.ai')->first() ?? User::where('role','faculty')->firstOrFail();
        $before=\Illuminate\Support\Facades\DB::table('availability_slots')->orderBy('id')->get()->toJson();
        app(SchedulingPolicyService::class)->save($this->admin(),$this->data());
        $this->assertSame($before,\Illuminate\Support\Facades\DB::table('availability_slots')->orderBy('id')->get()->toJson());
        $this->actingAs($faculty)->get(route('faculty.availability.index'))->assertOk()->assertViewHas('defaultSlotDuration',45);
        $this->post(route('faculty.availability.store'),['day_of_week'=>'Tuesday','start_time'=>'07:00','end_time'=>'08:00','slot_duration_minutes'=>30,'mode'=>'Face-to-face'])->assertSessionHasErrors('day_of_week');
        $this->assertSame($before,\Illuminate\Support\Facades\DB::table('availability_slots')->orderBy('id')->get()->toJson());
        \App\Models\ClassOffering::query()->update(['status'=>'inactive']);
        $this->post(route('faculty.availability.store'),['day_of_week'=>'Monday','start_time'=>'06:00','end_time'=>'07:00','slot_duration_minutes'=>30,'mode'=>'Face-to-face'])->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('availability_slots',['staff_user_id'=>$faculty->id,'day_of_week'=>'Monday','start_time'=>'06:00','slot_duration_minutes'=>30]);
    }

    public function test_allowed_sunday_is_selectable_and_savable_then_disabling_it_preserves_the_existing_window(): void
    {
        $faculty=User::where('email','faculty@consulta.ai')->sole();
        $this->actingAs($faculty)->get(route('faculty.availability.index'))->assertOk()->assertSee('value="Sunday"',false)
            ->assertViewHas('allowedAvailabilityDays',SchedulingPolicyService::DAYS);
        $this->post(route('faculty.availability.store'),['day_of_week'=>'Sunday','start_time'=>'09:00','end_time'=>'10:00','slot_duration_minutes'=>30,'mode'=>'Face-to-face'])
            ->assertSessionDoesntHaveErrors();
        $window=\App\Models\FacultyAvailability::where('staff_user_id',$faculty->id)->where('day_of_week','Sunday')->sole();
        $before=$window->getAttributes();
        $this->get(route('faculty.availability.index'))->assertOk()->assertViewHas('slots',fn($slots)=>$slots->contains(fn($slot)=>$slot->slot_date->format('l')==='Sunday'));
        app(SchedulingPolicyService::class)->save($this->admin(),$this->data());
        $this->get(route('faculty.availability.index'))->assertOk()->assertViewHas('allowedAvailabilityDays',['Monday','Wednesday'])
            ->assertViewHas('slots',fn($slots)=>!$slots->contains(fn($slot)=>$slot->slot_date->format('l')==='Sunday'));
        $this->post(route('faculty.availability.store'),['day_of_week'=>'Sunday','start_time'=>'10:00','end_time'=>'11:00','slot_duration_minutes'=>30,'mode'=>'Face-to-face'])
            ->assertSessionHasErrors('day_of_week');
        $this->assertSame($before,$window->fresh()->getAttributes());
        $this->assertSame(1,\App\Models\FacultyAvailability::where('staff_user_id',$faculty->id)->where('day_of_week','Sunday')->count());
    }
}
