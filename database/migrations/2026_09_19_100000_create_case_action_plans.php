<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_action_plans',function(Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_case_id')->constrained('consultation_cases')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->longText('title');
            $table->string('status',20)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('published_revision')->nullable();
            $table->unsignedInteger('acknowledged_revision')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('retired_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('retired_at')->nullable();
            $table->longText('private_reason')->nullable();
            $table->timestamps();
            $table->index(['consultation_case_id','status']);
        });
        Schema::create('case_action_plan_items',function(Blueprint $table) {
            $table->id();
            $table->foreignId('case_action_plan_id')->constrained('case_action_plans')->restrictOnDelete();
            $table->unsignedSmallInteger('sort_order');
            $table->longText('text');
            $table->date('due_on');
            $table->string('status',20)->default('pending');
            $table->longText('private_result')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['case_action_plan_id','status']);
        });
        if(DB::getDriverName()==='sqlite') {
            DB::unprepared("CREATE UNIQUE INDEX case_action_plans_one_unfinished ON case_action_plans (consultation_case_id) WHERE status IN ('draft', 'published')");
            DB::unprepared("CREATE TRIGGER case_action_plans_no_delete BEFORE DELETE ON case_action_plans BEGIN SELECT RAISE(ABORT, 'Action plan history cannot be deleted.'); END");
            DB::unprepared("CREATE TRIGGER case_action_plan_items_no_delete BEFORE DELETE ON case_action_plan_items BEGIN SELECT RAISE(ABORT, 'Action plan history cannot be deleted.'); END");
        }
    }
    public function down(): void
    {
        Schema::dropIfExists('case_action_plan_items');
        Schema::dropIfExists('case_action_plans');
    }
};
