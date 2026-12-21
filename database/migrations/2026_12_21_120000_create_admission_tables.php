<?php
use App\Services\MadrasaRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        // ভর্তি (admission) lives inside the app: আবেদন → প্রাথমিক অনুমোদন →
        // টাকা পরিশোধ → চূড়ান্ত অনুমোদন (দাখিলা) → ছাত্র যোগ।
        Schema::create('admission_applications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('photo_path')->nullable();
            $t->date('date_of_birth')->nullable();
            $t->string('department')->default('hifz'); // hifz|kitab|alia|nurani
            $t->string('class_name')->nullable();
            $t->string('guardian_name');
            $t->string('guardian_phone', 30);
            $t->string('guardian_email')->nullable();
            $t->string('address')->nullable();
            $t->string('previous_madrasa')->nullable();
            $t->string('previous_class')->nullable();
            // submitted|primary_approved|rejected|final_approved
            $t->string('status')->default('submitted');
            $t->unsignedBigInteger('fee_amount')->nullable(); // paisa, set at primary approval
            $t->foreignId('primary_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('primary_approved_at')->nullable();
            $t->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('rejected_at')->nullable();
            $t->string('reject_reason')->nullable();
            $t->foreignId('final_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('final_approved_at')->nullable();
            $t->string('admission_no')->nullable(); // দাখিলা নম্বর, given at final approval
            $t->string('roll_no', 20)->nullable();
            $t->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('guardian_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('fee_invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['madrasa_id', 'status']);
            $t->index(['madrasa_id', 'guardian_phone']);
        });
        Schema::create('admission_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('admission_application_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('amount'); // paisa
            $t->string('method')->default('cash'); // cash|bkash|bank
            $t->date('paid_at');
            $t->string('receipt_no');
            $t->string('idempotency_key');
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['madrasa_id', 'idempotency_key']);
            $t->unique(['madrasa_id', 'receipt_no']);
            $t->index(['madrasa_id', 'paid_at']);
        });

        // New admission permissions must reach roles that already exist in
        // every madrasa (team), not only newly attached staff.
        MadrasaRoles::ensurePermissions();
        foreach (DB::table('madrasas')->pluck('id') as $madrasaId) {
            setPermissionsTeamId($madrasaId);
            foreach (MadrasaRoles::ROLE_PERMISSIONS as $role => $perms) {
                Role::findOrCreate($role)->syncPermissions($perms);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
    public function down(): void
    {
        Schema::dropIfExists('admission_payments');
        Schema::dropIfExists('admission_applications');
    }
};
