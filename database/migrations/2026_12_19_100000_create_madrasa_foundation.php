<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_super_admin')->default(false);
            $t->string('phone')->nullable();
        });
        Schema::create('madrasas', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->json('types')->nullable(); // hifz, kitab, alia, nurani
            $t->string('address')->nullable();
            $t->string('phone')->nullable();
            $t->string('status')->default('active'); // active|suspended
            $t->date('expires_at')->nullable();
            $t->timestamps();
        });
        Schema::create('madrasa_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role'); // madrasa_admin|treasurer|teacher|office|guardian
            $t->timestamps();
            $t->unique(['madrasa_id', 'user_id']);
            $t->index(['user_id', 'madrasa_id']);
        });
        Schema::create('students', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('guardian_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('name');
            $t->string('admission_no');
            $t->string('department')->default('hifz'); // hifz|kitab|alia|nurani
            $t->string('class_name')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
            $t->unique(['madrasa_id', 'admission_no']);
            $t->index(['madrasa_id', 'department', 'status']);
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action');
            $t->json('meta')->nullable();
            $t->timestamps();
            $t->index(['madrasa_id', 'created_at']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('students');
        Schema::dropIfExists('madrasa_user');
        Schema::dropIfExists('madrasas');
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['is_super_admin', 'phone']);
        });
    }
};
