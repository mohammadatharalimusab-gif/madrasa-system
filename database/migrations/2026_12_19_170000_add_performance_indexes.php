<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('students', fn (Blueprint $t) => $t->index(['guardian_user_id', 'status'], 'students_guardian_idx'));
        Schema::table('fee_invoices', fn (Blueprint $t) => $t->index(['madrasa_id', 'student_id', 'month'], 'fee_inv_madrasa_student_month_idx'));
        Schema::table('fee_payments', fn (Blueprint $t) => $t->index(['fee_invoice_id'], 'fee_pay_invoice_idx'));
        Schema::table('exam_marks', fn (Blueprint $t) => $t->index(['student_id', 'exam_id'], 'exam_marks_student_idx'));
        Schema::table('audit_logs', fn (Blueprint $t) => $t->index(['action', 'created_at'], 'audit_action_idx'));
    }
    public function down(): void
    {
        Schema::table('students', fn (Blueprint $t) => $t->dropIndex('students_guardian_idx'));
        Schema::table('fee_invoices', fn (Blueprint $t) => $t->dropIndex('fee_inv_madrasa_student_month_idx'));
        Schema::table('fee_payments', fn (Blueprint $t) => $t->dropIndex('fee_pay_invoice_idx'));
        Schema::table('exam_marks', fn (Blueprint $t) => $t->dropIndex('exam_marks_student_idx'));
        Schema::table('audit_logs', fn (Blueprint $t) => $t->dropIndex('audit_action_idx'));
    }
};
