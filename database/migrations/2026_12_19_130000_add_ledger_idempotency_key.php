<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Manual ledger entries get the same double-submit protection as fee payments.
        Schema::table('ledger_entries', function (Blueprint $t) {
            $t->string('idempotency_key')->nullable();
            $t->unique(['madrasa_id', 'idempotency_key']);
        });
    }
    public function down(): void
    {
        Schema::table('ledger_entries', function (Blueprint $t) {
            $t->dropUnique(['madrasa_id', 'idempotency_key']);
            $t->dropColumn('idempotency_key');
        });
    }
};
