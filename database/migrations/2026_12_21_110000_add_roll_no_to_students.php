<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('roll_no', 20)->nullable()->after('admission_no');
            $table->index(['madrasa_id', 'department', 'class_name', 'roll_no']);
        });
    }
    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex(['madrasa_id', 'department', 'class_name', 'roll_no']);
            $table->dropColumn('roll_no');
        });
    }
};
