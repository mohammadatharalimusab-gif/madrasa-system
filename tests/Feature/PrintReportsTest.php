<?php
namespace Tests\Feature;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Exam;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\LedgerEntry;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrintReportsTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a; private Madrasa $b;
    private User $principal; private User $treasurer; private User $teacher; private User $guardian; private User $guardian2;
    private Student $child; private Student $other; private Student $childB;
    private FeePayment $payment; private FeePayment $paymentB; private Exam $exam; private Exam $examB;
    private string $month;

    protected function setUp(): void
    {
        parent::setUp();
        MadrasaRoles::ensurePermissions();
        $this->month = now()->format('Y-m');
        $this->a = Madrasa::create(['name' => 'মাদ্রাসা A', 'slug' => 'a', 'types' => ['hifz']]);
        $this->b = Madrasa::create(['name' => 'মাদ্রাসা B', 'slug' => 'b', 'types' => ['kitab']]);
        $mk = fn ($e) => User::create(['name' => $e, 'email' => $e, 'password' => 'password']);
        $this->principal = $mk('pa@test'); $this->treasurer = $mk('tr@test');
        $this->teacher = $mk('te@test'); $this->guardian = $mk('gu@test'); $this->guardian2 = $mk('gu2@test');
        MadrasaRoles::attach($this->a, $this->principal, 'madrasa_admin');
        MadrasaRoles::attach($this->a, $this->treasurer, 'treasurer');
        MadrasaRoles::attach($this->a, $this->teacher, 'teacher');
        MadrasaRoles::attach($this->a, $this->guardian, 'guardian');
        MadrasaRoles::attach($this->a, $this->guardian2, 'guardian');
        $this->child = Student::create(['madrasa_id' => $this->a->id, 'name' => 'ChildA', 'admission_no' => '1',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'guardian_user_id' => $this->guardian->id]);
        $this->other = Student::create(['madrasa_id' => $this->a->id, 'name' => 'OtherA', 'admission_no' => '2',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'guardian_user_id' => $this->guardian2->id]);
        $this->childB = Student::create(['madrasa_id' => $this->b->id, 'name' => 'ChildB', 'admission_no' => '1',
            'department' => 'kitab', 'class_name' => 'মিশকাত']);
        $inv = FeeInvoice::create(['madrasa_id' => $this->a->id, 'student_id' => $this->child->id,
            'title' => 'মাসিক বেতন', 'month' => $this->month, 'amount' => 150000, 'fund' => 'general']);
        $this->payment = FeePayment::create(['madrasa_id' => $this->a->id, 'fee_invoice_id' => $inv->id,
            'student_id' => $this->child->id, 'amount' => 100000, 'method' => 'cash',
            'paid_at' => now()->toDateString(), 'receipt_no' => 'R-TEST-1', 'idempotency_key' => 'k1']);
        $invB = FeeInvoice::create(['madrasa_id' => $this->b->id, 'student_id' => $this->childB->id,
            'title' => 'বেতন B', 'month' => $this->month, 'amount' => 200000, 'fund' => 'general']);
        $this->paymentB = FeePayment::create(['madrasa_id' => $this->b->id, 'fee_invoice_id' => $invB->id,
            'student_id' => $this->childB->id, 'amount' => 200000, 'method' => 'bkash',
            'paid_at' => now()->toDateString(), 'receipt_no' => 'R-TEST-B', 'idempotency_key' => 'kb']);
        LedgerEntry::create(['madrasa_id' => $this->a->id, 'fund' => 'zakat', 'type' => 'income',
            'category' => 'যাকাত দান', 'amount' => 500000, 'date' => now()->toDateString()]);
        LedgerEntry::create(['madrasa_id' => $this->b->id, 'fund' => 'general', 'type' => 'income',
            'category' => 'B-গোপন-আয়', 'amount' => 999900, 'date' => now()->toDateString()]);
        foreach ([['present', 0], ['present', 1], ['absent', 2], ['late', 3]] as [$st, $d]) {
            $date = now()->subDays($d)->toDateString();
            $session = AttendanceSession::create(['madrasa_id' => $this->a->id, 'date' => $date,
                'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ']);
            AttendanceMark::create(['madrasa_id' => $this->a->id, 'student_id' => $this->child->id,
                'attendance_session_id' => $session->id, 'date' => $date, 'status' => $st]);
        }
        $this->exam = Exam::create(['madrasa_id' => $this->a->id, 'name' => 'প্রথম সাময়িক', 'term' => '১৪৪৭',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'is_published' => false]);
        $sub = $this->exam->subjects()->create(['madrasa_id' => $this->a->id, 'name' => 'হিফজ',
            'name_key' => 'হিফজ', 'total_marks' => 100, 'pass_marks' => 33, 'sort' => 0]);
        $this->exam->marks()->create(['madrasa_id' => $this->a->id, 'exam_subject_id' => $sub->id,
            'student_id' => $this->child->id, 'marks' => 85, 'is_absent' => false]);
        $this->examB = Exam::create(['madrasa_id' => $this->b->id, 'name' => 'B পরীক্ষা', 'term' => 'x',
            'department' => 'kitab', 'is_published' => true]);
    }
    private function as(User $u) { return $this->actingAs($u)->withSession(['current_madrasa_id' => $this->a->id]); }

    public function test_receipt_permissions_and_isolation(): void
    {
        $this->as($this->treasurer)->get("/print/receipt/{$this->payment->id}")
            ->assertOk()->assertSee('R-TEST-1')->assertSee('ChildA')->assertSee('৳৫০০'); // due 500
        $this->as($this->principal)->get("/print/receipt/{$this->payment->id}")->assertOk();
        $this->as($this->guardian)->get("/print/receipt/{$this->payment->id}")->assertOk();
        $this->as($this->teacher)->get("/print/receipt/{$this->payment->id}")->assertForbidden();
        $this->as($this->guardian2)->get("/print/receipt/{$this->payment->id}")->assertForbidden();
        // Other madrasa's receipt: 404 even for principal/treasurer.
        $this->as($this->principal)->get("/print/receipt/{$this->paymentB->id}")->assertNotFound();
        $this->as($this->treasurer)->get("/print/receipt/{$this->paymentB->id}")->assertNotFound();
    }

    public function test_monthly_accounts_permissions_isolation_and_future(): void
    {
        $this->as($this->treasurer)->get("/print/accounts?month={$this->month}")
            ->assertOk()->assertSee('যাকাত')->assertSee('ChildA')->assertDontSee('B-গোপন-আয়')->assertDontSee('ChildB');
        $this->as($this->principal)->get("/print/accounts?month={$this->month}")->assertOk();
        $this->as($this->teacher)->get("/print/accounts?month={$this->month}")->assertForbidden();
        $this->as($this->guardian)->get("/print/accounts?month={$this->month}")->assertForbidden();
        $future = now()->addMonth()->format('Y-m');
        $this->as($this->treasurer)->get("/print/accounts?month={$future}")->assertStatus(422);
        $this->as($this->treasurer)->get('/print/accounts?month=bad')->assertSessionHasErrors('month');
    }

    public function test_attendance_report_permissions_isolation_and_guardian(): void
    {
        $this->as($this->teacher)->get("/print/attendance?month={$this->month}")
            ->assertOk()->assertSee('ChildA')->assertSee('OtherA')->assertDontSee('ChildB');
        $this->as($this->treasurer)->get("/print/attendance?month={$this->month}")->assertForbidden();
        // Guardian: class report forbidden, own child ok, other's child forbidden.
        $this->as($this->guardian)->get("/print/attendance?month={$this->month}")->assertForbidden();
        $this->as($this->guardian)->get("/print/attendance?month={$this->month}&student_id={$this->child->id}")
            ->assertOk()->assertSee('ChildA')->assertDontSee('OtherA');
        $this->as($this->guardian)->get("/print/attendance?month={$this->month}&student_id={$this->other->id}")
            ->assertForbidden();
        $this->as($this->teacher)->get("/print/attendance?month={$this->month}&student_id={$this->childB->id}")
            ->assertNotFound();
        $future = now()->addMonth()->format('Y-m');
        $this->as($this->teacher)->get("/print/attendance?month={$future}")->assertStatus(422);
    }

    public function test_report_card_permissions_publish_and_isolation(): void
    {
        $url = "/print/report-card/{$this->exam->id}/{$this->child->id}";
        // Staff can print unpublished; guardian cannot until published.
        $this->as($this->teacher)->get($url)->assertOk()->assertSee('ChildA')->assertSee('মুমতাজ');
        $this->as($this->guardian)->get($url)->assertNotFound();
        $this->exam->update(['is_published' => true]);
        $this->as($this->guardian)->get($url)->assertOk()->assertSee('৮৫');
        $this->as($this->guardian2)->get($url)->assertNotFound();
        $this->as($this->treasurer)->get($url)->assertNotFound();
        // Cross-madrasa exam or student: 404.
        $this->as($this->principal)->get("/print/report-card/{$this->examB->id}/{$this->child->id}")->assertNotFound();
        $this->as($this->principal)->get("/print/report-card/{$this->exam->id}/{$this->childB->id}")->assertNotFound();
    }
}
