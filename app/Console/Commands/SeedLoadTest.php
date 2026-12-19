<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Bulk load-test data: N madrasas, M students, attendance + fees.
 * Run against a THROWAWAY database (e.g. DB_DATABASE=/tmp/load.sqlite),
 * never production. All rows are prefixed loadtest-.
 */
class SeedLoadTest extends Command
{
    protected $signature = 'madrasa:seed-load {--madrasas=20} {--students=5000} {--days=30}';
    protected $description = 'Seed bulk load-test data (throwaway DB only)';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to seed load-test data in production.');
            return self::FAILURE;
        }
        $madrasaCount = (int) $this->option('madrasas');
        $studentCount = (int) $this->option('students');
        $days = (int) $this->option('days');
        $now = now();
        $depts = ['hifz', 'kitab', 'alia', 'nurani'];

        $madrasaIds = [];
        for ($i = 1; $i <= $madrasaCount; $i++) {
            $madrasaIds[] = DB::table('madrasas')->insertGetId([
                'name' => "LoadTest Madrasa $i", 'slug' => "loadtest-$i-" . uniqid(),
                'types' => json_encode($depts), 'status' => 'active',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $perMadrasa = intdiv($studentCount, $madrasaCount);
        $studentRows = []; $studentMeta = []; // [id => madrasa_id] filled after insert via admission_no
        $n = 0;
        foreach ($madrasaIds as $mid) {
            for ($i = 0; $i < $perMadrasa; $i++) {
                $n++;
                $studentRows[] = [
                    'madrasa_id' => $mid, 'name' => "LoadTest Student $n",
                    'admission_no' => "LT-$n", 'department' => $depts[$n % 4],
                    'class_name' => 'Class ' . (($n % 10) + 1), 'status' => 'active',
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($studentRows, 1000) as $chunk) DB::table('students')->insert($chunk);
        $students = DB::table('students')->where('admission_no', 'like', 'LT-%')
            ->get(['id', 'madrasa_id', 'department', 'class_name']);
        $this->info("Students: {$students->count()}");

        // Attendance sessions (one per madrasa/dept/class/day is many; use one per madrasa/day)
        $sessionIds = [];
        foreach ($madrasaIds as $mid) {
            for ($d = 0; $d < $days; $d++) {
                $sessionIds["$mid-" . $now->copy()->subDays($d)->toDateString()] =
                    DB::table('attendance_sessions')->insertGetId([
                        'madrasa_id' => $mid, 'date' => $now->copy()->subDays($d)->toDateString(),
                        'department' => 'hifz', 'class_name' => 'Class 1',
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
            }
        }
        $marks = [];
        foreach ($students as $s) {
            for ($d = 0; $d < $days; $d++) {
                $date = $now->copy()->subDays($d)->toDateString();
                $marks[] = [
                    'madrasa_id' => $s->madrasa_id,
                    'attendance_session_id' => $sessionIds["{$s->madrasa_id}-$date"],
                    'student_id' => $s->id, 'date' => $date,
                    'status' => ($s->id + $d) % 10 === 0 ? 'absent' : 'present',
                    'created_at' => $now, 'updated_at' => $now,
                ];
                if (count($marks) >= 1000) { DB::table('attendance_marks')->insert($marks); $marks = []; }
            }
        }
        if ($marks) DB::table('attendance_marks')->insert($marks);
        $this->info('Attendance marks: ' . DB::table('attendance_marks')->count());

        // Fees: one invoice per student this month, half paid
        $month = $now->format('Y-m');
        $invoices = [];
        foreach ($students as $s) {
            $invoices[] = [
                'madrasa_id' => $s->madrasa_id, 'student_id' => $s->id,
                'title' => 'Monthly Fee', 'month' => $month, 'fund' => 'general',
                'amount' => 100000, 'discount_amount' => 0,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($invoices, 1000) as $chunk) DB::table('fee_invoices')->insert($chunk);
        $payments = [];
        foreach (DB::table('fee_invoices')->where('month', $month)->get(['id', 'madrasa_id', 'student_id']) as $inv) {
            if ($inv->id % 2 === 0) {
                $payments[] = [
                    'madrasa_id' => $inv->madrasa_id, 'fee_invoice_id' => $inv->id,
                    'student_id' => $inv->student_id, 'amount' => 100000, 'method' => 'cash',
                    'paid_at' => $now->toDateString(), 'receipt_no' => 'LT-R-' . $inv->id,
                    'idempotency_key' => 'lt-' . $inv->id,
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($payments, 1000) as $chunk) DB::table('fee_payments')->insert($chunk);
        $this->info('Invoices: ' . DB::table('fee_invoices')->count() . ', payments: ' . DB::table('fee_payments')->count());
        $this->info('Load-test seed done.');
        return self::SUCCESS;
    }
}
