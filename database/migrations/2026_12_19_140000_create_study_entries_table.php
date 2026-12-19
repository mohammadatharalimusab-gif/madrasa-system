<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('study_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->string('type'); // sabak|sabqi|amukhta|subject
            $t->string('subject')->nullable(); // kitab subject name
            $t->string('subject_key')->default(''); // normalized, for unique index
            $t->unsignedTinyInteger('para')->nullable(); // 1-30
            $t->unsignedSmallInteger('page_from')->nullable(); // 1-604 (Madani mushaf)
            $t->unsignedSmallInteger('page_to')->nullable();
            $t->unsignedSmallInteger('ayah_from')->nullable(); // 1-286
            $t->unsignedSmallInteger('ayah_to')->nullable();
            $t->string('lesson')->nullable(); // kitab lesson/topic
            $t->string('quality'); // excellent|good|weak|not_done
            $t->unsignedSmallInteger('mistakes')->default(0);
            $t->string('note')->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            // One entry per student per day per type (per subject for kitab):
            // re-entering the same day updates instead of duplicating.
            $t->unique(['student_id', 'date', 'type', 'subject_key'], 'study_entry_unique');
            $t->index(['madrasa_id', 'date', 'type']);
            $t->index(['student_id', 'date']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('study_entries');
    }
};
