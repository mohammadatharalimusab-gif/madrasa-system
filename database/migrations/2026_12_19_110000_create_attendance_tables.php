<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('attendance_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->string('department')->default('hifz');
            $t->string('class_name')->nullable();
            $t->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['madrasa_id', 'date', 'department', 'class_name'], 'att_session_unique');
            $t->index(['madrasa_id', 'date']);
        });
        Schema::create('attendance_marks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('attendance_session_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->date('date'); // denormalized from session for fast monthly queries
            $t->string('status'); // present|absent|late|leave
            $t->string('note')->nullable();
            $t->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['student_id', 'date'], 'att_mark_student_date_unique');
            $t->index(['madrasa_id', 'date', 'status']);
            $t->index(['student_id', 'date']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('attendance_marks');
        Schema::dropIfExists('attendance_sessions');
    }
};
