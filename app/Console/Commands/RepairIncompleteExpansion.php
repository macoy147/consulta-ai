<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RepairIncompleteExpansion extends Command
{
    protected $signature = 'consulta:repair-incomplete-expansion';

    protected $description = 'Remove only empty objects left by an interrupted CONSULTA.AI expansion migration';

    public function handle(): int
    {
        $migration = '2026_06_30_000100_expand_consulta_ai_full_workflow';

        if (Schema::hasTable('migrations') && DB::table('migrations')->where('migration', $migration)->exists()) {
            $this->info('The expansion migration is already complete. No repair is needed.');

            return self::SUCCESS;
        }

        $expansionTables = [
            'academic_terms',
            'programs',
            'subjects',
            'sections',
            'class_offerings',
            'class_schedules',
            'faculty_assignments',
            'study_loads',
            'study_load_items',
            'concern_categories',
            'routing_decisions',
            'consultation_cases',
            'case_assignments',
            'appointment_changes',
            'consultation_sessions',
            'case_notes',
            'action_plans',
            'action_plan_items',
            'follow_ups',
            'referrals',
            'case_status_histories',
            'attachments',
            'audit_logs',
        ];

        foreach ($expansionTables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                $this->error("Repair stopped because {$table} contains data. No database changes were made.");

                return self::FAILURE;
            }
        }

        Schema::disableForeignKeyConstraints();

        try {
            foreach (array_reverse($expansionTables) as $table) {
                Schema::dropIfExists($table);
            }

            $this->dropConstrainedColumnIfPresent('appointment_schedules', 'consultation_case_id');
            $this->dropColumnsIfPresent('appointment_schedules', [
                'student_response_status',
                'student_response_note',
                'student_confirmed_at',
                'reminder_sent_at',
                'cancelled_at',
                'cancellation_reason',
            ]);

            $this->dropConstrainedColumnIfPresent('ai_triage_logs', 'reviewed_by');
            $this->dropColumnsIfPresent('ai_triage_logs', ['review_status', 'reviewed_at', 'review_notes']);

            foreach ([
                'academic_term_id',
                'study_load_item_id',
                'concern_category_id',
                'student_selected_recipient_id',
                'human_validated_by',
            ] as $column) {
                $this->dropConstrainedColumnIfPresent('consultation_requests', $column);
            }
            $this->dropColumnsIfPresent('consultation_requests', [
                'request_number',
                'request_type',
                'routing_destination',
                'routing_reason',
                'is_sensitive',
                'human_validated_at',
                'privacy_acknowledged_at',
                'submitted_at',
                'cancelled_at',
            ]);

            $this->dropColumnsIfPresent('system_notifications', ['action_url', 'priority']);
            $this->dropColumnsIfPresent('users', [
                'institutional_id',
                'department_name',
                'office_type',
                'notification_email_enabled',
            ]);
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->info('Empty partial expansion objects were removed. The migration can now be rerun safely.');

        return self::SUCCESS;
    }

    private function dropConstrainedColumnIfPresent(string $table, string $column): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        Schema::table($table, fn ($blueprint) => $blueprint->dropConstrainedForeignId($column));
    }

    private function dropColumnsIfPresent(string $table, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $existing = array_values(array_filter($columns, fn ($column) => Schema::hasColumn($table, $column)));
        if ($existing !== []) {
            Schema::table($table, fn ($blueprint) => $blueprint->dropColumn($existing));
        }
    }
}
