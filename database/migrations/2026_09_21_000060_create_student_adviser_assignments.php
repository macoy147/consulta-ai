<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration
{
    public function up(): void
    {
        $driver=DB::getDriverName();
        if(!in_array($driver,['sqlite','mysql'],true))throw new RuntimeException('Student adviser assignments require a verified database driver.');
        if(Schema::hasTable('student_adviser_assignments'))throw new RuntimeException('Review the student adviser migration state before continuing.');
        Schema::create('student_adviser_assignments',function(Blueprint $table) use($driver){
            $table->id();
            $table->foreignId('student_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('academic_term_id')->constrained('academic_terms')->restrictOnDelete();
            $table->string('mode',20)->default('assigned');
            $table->foreignId('faculty_user_id')->nullable()->constrained('users')->nullOnDelete();
            if($driver==='mysql')$table->unsignedInteger('revision')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_user_id','academic_term_id'],'student_adviser_term_unique');
            $table->index(['faculty_user_id','mode'],'student_adviser_faculty_mode_index');
        });
        if($driver==='sqlite')DB::statement('ALTER TABLE student_adviser_assignments ADD COLUMN revision INTEGER NOT NULL DEFAULT 1 CHECK (revision > 0)');
        else DB::statement('ALTER TABLE student_adviser_assignments ADD CONSTRAINT student_adviser_positive_revision CHECK (revision > 0)');
        // No inferred roster or changes to the global intake configuration.
    }

    public function down(): void
    {
        if(DB::table('student_adviser_assignments')->exists())throw new RuntimeException('Student adviser history cannot be discarded. Apply a forward fix.');
        Schema::drop('student_adviser_assignments');
    }
};
