<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('notices', function (Blueprint $t) {
            $t->id();
            // null madrasa_id = super admin global notice to every madrasa
            $t->foreignId('madrasa_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('title');
            $t->text('body');
            $t->string('audience'); // all|guardians|teachers|class
            $t->string('department')->nullable(); // for audience=class
            $t->string('class_name')->nullable(); // null = whole department
            $t->boolean('is_pinned')->default(false);
            $t->date('expires_on')->nullable(); // hidden after this date (Asia/Dhaka)
            $t->string('idempotency_key')->nullable()->unique();
            $t->timestamps();
            $t->index(['madrasa_id', 'audience', 'expires_on']);
        });
    }
    public function down(): void { Schema::dropIfExists('notices'); }
};
