<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // All money stored as integer paisa (1 taka = 100) — no float errors.
        Schema::create('fee_structures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->string('department'); // hifz|kitab|alia|nurani
            $t->string('class_name')->default('');
            $t->string('name'); // e.g. মাসিক বেতন
            $t->unsignedBigInteger('amount'); // paisa
            $t->string('fund')->default('general'); // general|zakat|lillah
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['madrasa_id', 'department', 'class_name', 'name']);
        });
        Schema::create('fee_invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('fee_structure_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->string('month', 7); // Y-m
            $t->unsignedBigInteger('amount');
            $t->unsignedBigInteger('discount_amount')->default(0);
            $t->string('discount_reason')->nullable();
            $t->string('fund')->default('general');
            $t->timestamps();
            $t->unique(['student_id', 'month', 'title']);
            $t->index(['madrasa_id', 'month']);
        });
        Schema::create('fee_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('fee_invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('amount');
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
        Schema::create('ledger_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('madrasa_id')->constrained()->cascadeOnDelete();
            $t->string('fund'); // general|zakat|lillah — funds never mix
            $t->string('type'); // income|expense
            $t->string('category');
            $t->unsignedBigInteger('amount');
            $t->date('date');
            $t->string('note')->nullable();
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['reference_type', 'reference_id']);
            $t->index(['madrasa_id', 'fund', 'date']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('fee_payments');
        Schema::dropIfExists('fee_invoices');
        Schema::dropIfExists('fee_structures');
    }
};
