<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ConsultaDemoSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::create([
            'name' => 'System Admin',
            'display_name' => 'System Admin',
            'email' => 'admin@consulta.ai',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'account_status' => 'active',
            'position_title' => 'System Administrator',
        ]);

        User::create([
            'name' => 'Justin Tago',
            'display_name' => 'Justin Tago',
            'email' => 'student@consulta.ai',
            'password' => Hash::make('password123'),
            'school_id_number' => '2026-0001',
            'role' => 'student',
            'account_status' => 'active',
        ]);

        User::create([
            'name' => 'Dr. Maria Santos',
            'display_name' => 'Dr. Maria Santos',
            'email' => 'faculty@consulta.ai',
            'password' => Hash::make('password123'),
            'role' => 'faculty',
            'account_status' => 'active',
            'position_title' => 'Faculty Adviser',
            'office_location' => 'Faculty Office',
            'created_by' => $admin->id,
        ]);

        $settings = [
            ['slot_generation_days', '14', 'scheduling', 'Number of days ahead for generated appointment slots.'],
            ['default_slot_duration_minutes', '60', 'scheduling', 'Default appointment slot length.'],
            ['auto_expire_past_slots', 'true', 'scheduling', 'Marks old available slots as expired.'],
            ['hide_completed_appointments_from_active_view', 'true', 'scheduling', 'Keeps completed appointments out of active lists.'],
        ];

        foreach ($settings as [$key, $value, $group, $description]) {
            SystemSetting::create([
                'setting_key' => $key,
                'setting_value' => $value,
                'setting_group' => $group,
                'description' => $description,
            ]);
        }
    }
}
