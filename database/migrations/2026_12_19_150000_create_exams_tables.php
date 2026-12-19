<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->string('name');               // e.g. প্রথম সাময়িক পরীক্ষা
            $t->string('term');               // e.g. ২০২৬ প্রথম সাময়িক
            $t->string('department');         // hifz|kitab|alia|nurani
            $t->string('class_name')->nullable();
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->boolean('is_published')->default(false);
            $t->timestamp('published_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['madrasa_id', 'department', 'is_published']);
        });
        Schema::create('exam_subjects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('name_key');
            $t->unsignedInteger('total_marks');
            $t->unsignedInteger('pass_marks');
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
            $t->unique(['exam_id', 'name_key']);
        });
        Schema::create('exam_marks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $t->foreignId('exam_subject_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('marks')->nullable(); // null when absent
            $t->boolean('is_absent')->default(false);
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['exam_subject_id', 'student_id']);
            $t->index(['madrasa_id', 'exam_id', 'student_id']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('exam_marks');
        Schema::dropIfExists('exam_subjects');
        Schema::dropIfExists('exams');
    }
};
