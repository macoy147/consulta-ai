<?php

namespace Database\Seeders;

use App\Models\AcademicTerm;
use App\Models\AiTriageLog;
use App\Models\ConcernCategory;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\RoutingDecision;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ConsultaDemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $password = Hash::make('password123');
            $users = [
                ['student@consulta.ai', '20000001', 'Alex Sample', User::ROLE_STUDENT, null, null],
                ['student2@consulta.ai', '20000002', 'Jordan Sample', User::ROLE_STUDENT, null, null],
                ['student3@consulta.ai', '20000003', 'Taylor Sample', User::ROLE_STUDENT, null, null],
                ['student4@consulta.ai', '20000004', 'Morgan Sample', User::ROLE_STUDENT, null, null],
                ['student5@consulta.ai', '20000005', 'Casey Sample', User::ROLE_STUDENT, null, null],
                ['faculty@consulta.ai', 'FAC-2026-001', 'Dr. Avery Sample', User::ROLE_FACULTY, 'Faculty Adviser', 'Computing Studies'],
                ['faculty2@consulta.ai', 'FAC-2026-002', 'Prof. Riley Sample', User::ROLE_FACULTY, 'Faculty Member', 'Computing Studies'],
                ['faculty3@consulta.ai', 'FAC-2026-003', 'Prof. Quinn Sample', User::ROLE_FACULTY, 'Faculty Member', 'General Education'],
                ['faculty4@consulta.ai', 'FAC-2026-004', 'Prof. Jamie Sample', User::ROLE_FACULTY, 'Faculty Member', 'Computing Studies'],
                ['faculty5@consulta.ai', 'FAC-2026-005', 'Prof. Drew Sample', User::ROLE_FACULTY, 'Faculty Member', 'Computing Studies'],
                ['dean@consulta.ai', 'DEA-2026-001', 'Dr. Robin Sample', User::ROLE_DEAN, 'College Dean', 'Computing Studies'],
                ['guidance@consulta.ai', 'GUI-2026-001', 'Sam Sample', User::ROLE_GUIDANCE_SAO, 'Guidance Counselor', 'Student Support Services'],
                ['admin@consulta.ai', 'ADM-2026-001', 'Demo Administrator', User::ROLE_ADMIN, 'Demo Administrator', 'Information Systems'],
            ];

            foreach ($users as [$email, $id, $name, $role, $title, $department]) {
                User::updateOrCreate(['email' => $email], [
                    'institutional_id' => $id,
                    'name' => $name,
                    'display_name' => $name,
                    'password' => $password,
                    'role' => $role,
                    'account_status' => 'active',
                    'position_title' => $title,
                    'department_name' => $department,
                    'office_location' => $role === User::ROLE_FACULTY ? 'Faculty Consultation Area' : null,
                ]);
            }

            $students = User::where('role', User::ROLE_STUDENT)->whereIn('email', collect($users)->where(3, User::ROLE_STUDENT)->pluck(0))->orderBy('institutional_id')->get();
            $facultyMembers = User::where('role', User::ROLE_FACULTY)->whereIn('email', collect($users)->where(3, User::ROLE_FACULTY)->pluck(0))->orderBy('institutional_id')->get();
            $student = $students->firstOrFail();
            $faculty = $facultyMembers->firstOrFail();

            foreach ($students as $index => $studentAccount) {
                DB::table('student_profiles')->updateOrInsert(['user_id' => $studentAccount->id], [
                    'program_code' => 'BSIT',
                    'program_name' => 'Bachelor of Science in Information Technology',
                    'year_level' => 'Third Year',
                    'section_code' => '3B',
                    'student_status' => 'enrolled',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach (User::whereIn('role', [User::ROLE_FACULTY, User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO, User::ROLE_ADMIN])->get() as $staff) {
                DB::table('staff_profiles')->updateOrInsert(['user_id' => $staff->id], [
                    'employee_number' => $staff->institutional_id,
                    'department_name' => $staff->department_name,
                    'office_name' => $staff->office_location,
                    'specialization' => $staff->isFaculty() ? 'Academic Consultation' : null,
                    'can_accept_consultations' => $staff->isFaculty(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            AcademicTerm::query()->update(['is_active' => false]);
            $term = AcademicTerm::updateOrCreate(['term_name' => 'First Semester 2026-2027'], [
                'academic_year' => '2026-2027',
                'semester' => 'First Semester',
                'start_date' => today()->startOfMonth(),
                'end_date' => today()->addMonths(5),
                'is_active' => true,
            ]);

            $classes = [
                ['IT311', 'Systems Analysis and Design', 'EDP-311-A', 'Monday', '09:00', '10:30', 'Room 301'],
                ['IT312', 'Web Systems and Technologies', 'EDP-312-A', 'Wednesday', '10:00', '12:00', 'Computer Laboratory 2'],
                ['GE107', 'Ethics', 'EDP-107-A', 'Friday', '08:00', '09:30', 'Room 204'],
                ['IT313', 'Database Management Systems', 'EDP-313-A', 'Monday', '13:00', '14:30', 'Computer Laboratory 1'],
                ['IT314', 'Human-Computer Interaction', 'EDP-314-A', 'Friday', '10:00', '11:30', 'Room 305'],
            ];
            $offeringIds = [];
            foreach ($classes as $index => [$code, $title, $edp, $day, $start, $end, $room]) {
                DB::table('subjects')->updateOrInsert(['subject_code' => $code], ['subject_title' => $title, 'units' => 3, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
                $subject = DB::table('subjects')->where('subject_code', $code)->first();
                DB::table('class_offerings')->updateOrInsert(['academic_term_id' => $term->id, 'edp_code' => $edp], [
                    'subject_id' => $subject->id,
                    'program_code' => 'BSIT',
                    'section_code' => '3B',
                    'day_of_week' => $day,
                    'start_time' => $start,
                    'end_time' => $end,
                    'room_or_link' => $room,
                    'delivery_mode' => 'Face-to-face',
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $offering = DB::table('class_offerings')->where('academic_term_id', $term->id)->where('edp_code', $edp)->first();
                // Older-schema migration rehearsals seed before the meeting table exists.
                if (\Illuminate\Support\Facades\Schema::hasTable('class_offering_meetings')) {
                    DB::table('class_offering_meetings')->updateOrInsert(['class_offering_id' => $offering->id, 'position' => 1], [
                        'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end,
                        'room_or_link' => $room, 'delivery_mode' => 'Face-to-face', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $offeringIds[] = $offering->id;
                $assignedFaculty = $facultyMembers[$index];
                DB::table('faculty_assignments')->where('class_offering_id', $offering->id)->where('faculty_user_id', '!=', $assignedFaculty->id)->delete();
                DB::table('faculty_assignments')->updateOrInsert(['class_offering_id' => $offering->id, 'faculty_user_id' => $assignedFaculty->id], [
                    'assignment_type' => 'instructor', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            foreach ($students as $index => $studentAccount) {
                DB::table('study_loads')->updateOrInsert(['student_user_id' => $studentAccount->id, 'academic_term_id' => $term->id], [
                    'program_code' => 'BSIT',
                    'program_name' => 'Bachelor of Science in Information Technology',
                    'year_level' => 'Third Year',
                    'section_code' => '3B',
                    'enrollment_status' => 'officially_enrolled',
                    'source_reference' => 'DEMO-VERIFIED-LOAD-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
                    'verified_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $load = DB::table('study_loads')->where('student_user_id', $studentAccount->id)->where('academic_term_id', $term->id)->first();
                foreach ($offeringIds as $offeringId) {
                    DB::table('study_load_items')->updateOrInsert(['study_load_id' => $load->id, 'class_offering_id' => $offeringId], ['enrollment_status' => 'enrolled', 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            $load = DB::table('study_loads')->where('student_user_id', $student->id)->where('academic_term_id', $term->id)->first();

            $categories = [
                ['subject_consultation', 'Subject Consultation', 'Normal'],
                ['academic_advising', 'Academic Advising', 'Normal'],
                ['general_consultation', 'General Consultation', 'Low'],
                ['policy_exception', 'Policy / Academic Escalation', 'High'],
                ['student_welfare', 'Student Welfare', 'High'],
            ];
            foreach ($categories as [$code, $name, $priority]) {
                ConcernCategory::updateOrCreate(['category_code' => $code], ['category_name' => $name, 'description' => $name.' routed for authorized human review.', 'default_priority' => $priority, 'is_active' => true]);
            }

            foreach ($facultyMembers as $index => $facultyAccount) {
                foreach ([['Tuesday', '13:00', '15:00', 'Face-to-face'], ['Thursday', '13:00', '15:00', 'Online']] as [$day, $start, $end, $mode]) {
                    $location = $mode === 'Online' ? 'https://meet.example.test/faculty-'.($index + 1) : 'Faculty Consultation Room '.($index + 1);
                    DB::table('availability_slots')->updateOrInsert(['staff_user_id' => $facultyAccount->id, 'day_of_week' => $day, 'start_time' => $start], [
                        'availability_type' => 'recurring', 'end_time' => $end, 'slot_duration_minutes' => 30,
                        'mode' => $mode, 'location_or_link' => $location, 'effective_from' => today(),
                        'effective_until' => today()->addMonths(3), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            $category = ConcernCategory::where('category_code', 'subject_consultation')->first();
            $item = DB::table('study_load_items')->where('study_load_id', $load->id)->where('class_offering_id', $offeringIds[0])->first();
            $request = ConsultationRequest::firstOrCreate(['request_number' => 'CR-DEMO-001'], [
                'student_id' => $student->id, 'academic_term_id' => $term->id, 'study_load_item_id' => $item->id,
                'concern_category_id' => $category->id, 'assigned_faculty_id' => $faculty->id, 'request_type' => 'subject',
                'concern_title' => 'Clarification on systems analysis project requirements',
                'concern_description' => 'I would like to clarify the required scope and documentation before our next project milestone.',
                'priority' => 'Normal', 'preferred_date' => today()->next('Tuesday'), 'preferred_time' => '13:00',
                'preferred_mode' => 'Face-to-face', 'request_status' => 'submitted', 'submitted_at' => now(),
            ]);
            RoutingDecision::firstOrCreate(['consultation_request_id' => $request->id], ['target_role' => User::ROLE_FACULTY, 'target_user_id' => $faculty->id, 'routing_reason' => 'Matched through verified study load, EDP code, and official faculty assignment.', 'confidence_score' => 100]);
            AiTriageLog::firstOrCreate(['consultation_request_id' => $request->id], ['suggested_category_id' => $category->id, 'suggested_priority' => 'Normal', 'explanation' => 'Rule-based demonstration suggestion using request type and verified academic context.']);
            ConsultationCase::firstOrCreate(['consultation_request_id' => $request->id], ['case_number' => 'CASE-DEMO-001', 'student_id' => $student->id, 'assigned_user_id' => $faculty->id, 'assigned_role' => User::ROLE_FACULTY, 'case_status' => 'open', 'priority' => 'Normal', 'opened_at' => now()]);
        });
    }
}
