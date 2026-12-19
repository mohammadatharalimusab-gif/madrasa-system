<?php
namespace Tests\Feature;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\LedgerEntry;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeesTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a; private Madrasa $b;
    private User $principal; private User $treasurer; private User $teacher; private User $guardian;
    private Student $child; private Student $other; private Student $inactive; private Student $childB;
    private string $month;

    protected function setUp(): void
    {
        parent::setUp();
        MadrasaRoles::ensurePermissions();
        $this->month = now()->format('Y-m');
        $this->a = Madrasa::create(['name' => 'A', 'slug' => 'a', 'types' => ['hifz']]);
        $this->b = Madrasa::create(['name' => 'B', 'slug' => 'b', 'types' => ['kitab']]);
        $mk = fn ($e) => User::create(['name' => $e, 'email' => $e, 'password' => 'password']);
        $this->principal = $mk('pa@test'); $this->treasurer = $mk('tr@test');
        $this->teacher = $mk('te@test'); $this->guardian = $mk('gu@test');
        MadrasaRoles::attach($this->a, $this->principal, 'madrasa_admin');
        MadrasaRoles::attach($this->a, $this->treasurer, 'treasurer');
        MadrasaRoles::attach($this->a, $this->teacher, 'teacher');
        MadrasaRoles::attach($this->a, $this->guardian, 'guardian');
        $this->child = Student::create(['madrasa_id' => $this->a->id, 'name' => 'ChildA', 'admission_no' => '1',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'guardian_user_id' => $this->guardian->id]);
        $this->other = Student::create(['madrasa_id' => $this->a->id, 'name' => 'OtherA', 'admission_no' => '2',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ']);
        $this->inactive = Student::create(['madrasa_id' => $this->a->id, 'name' => 'LeftA', 'admission_no' => '3',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'status' => 'inactive']);
        $this->childB = Student::create(['madrasa_id' => $this->b->id, 'name' => 'ChildB', 'admission_no' => '1',
            'department' => 'kitab', 'class_name' => 'মিশকাত']);
    }
    private function as(User $u) { return $this->actingAs($u)->withSession(['current_madrasa_id' => $this->a->id]); }
    private function structureAndGenerate(User $u): void
    {
        $this->as($u)->post('/money/structures', ['department' => 'hifz', 'class_name' => 'হিফজ বিভাগ',
            'name' => 'মাসিক বেতন', 'amount' => 1500, 'fund' => 'general'])->assertRedirect();
        $this->as($u)->post('/money/generate', ['month' => $this->month])->assertRedirect();
    }
    private function invoiceOf(Student $s): FeeInvoice
    {
        return FeeInvoice::withoutGlobalScope('madrasa')->where('student_id', $s->id)->firstOrFail();
    }
    private function pay(User $u, FeeInvoice $inv, $amount, string $key, ?string $date = null)
    {
        return $this->as($u)->post("/money/invoices/{$inv->id}/pay", [
            'amount' => $amount, 'method' => 'cash',
            'paid_at' => $date ?? now()->toDateString(), 'idempotency_key' => $key]);
    }

    public function test_generate_creates_invoices_for_active_only_and_is_idempotent(): void
    {
        $this->structureAndGenerate($this->treasurer);
        $this->assertDatabaseCount('fee_invoices', 2); // child + other, NOT inactive, NOT madrasa B
        $this->assertDatabaseHas('fee_invoices', ['student_id' => $this->child->id, 'amount' => 150000, 'madrasa_id' => $this->a->id]);
        $this->as($this->treasurer)->post('/money/generate', ['month' => $this->month])->assertRedirect();
        $this->assertDatabaseCount('fee_invoices', 2); // regenerate = no duplicates
    }

    public function test_principal_sees_everything_paid_unpaid_collection_dues(): void
    {
        $this->structureAndGenerate($this->principal);
        $this->pay($this->treasurer, $this->invoiceOf($this->child), 1500, 'k1')->assertRedirect();
        // Principal money page: who paid, who didn't, collection, dues.
        $this->as($this->principal)->get('/money?month=' . $this->month)->assertOk()
            ->assertInertia(fn ($p) => $p->has('invoices', 2)
                ->has('paidList', 1)->where('paidList.0.student.name', 'ChildA')
                ->has('defaulters', 1)->where('defaulters.0.student.name', 'OtherA')
                ->where('defaulters.0.due', 150000)
                ->where('report.collected', 150000)
                ->where('report.due_total', 150000)
                ->where('report.invoice_total', 300000)
                ->has('payments', 1));
        // Principal dashboard: month collection, total dues, defaulter count.
        $this->as($this->principal)->get('/dashboard')->assertOk()
            ->assertInertia(fn ($p) => $p->where('stats.collected_month', '৳1,500')
                ->where('stats.due_total', '৳1,500')->where('stats.defaulters', 1));
    }

    public function test_payment_idempotent_no_double_count_and_ledger_once(): void
    {
        $this->structureAndGenerate($this->treasurer);
        $inv = $this->invoiceOf($this->child);
        $this->pay($this->treasurer, $inv, 1000, 'same-key')->assertRedirect()->assertSessionHas('success');
        $this->pay($this->treasurer, $inv, 1000, 'same-key')->assertRedirect(); // double submit
        $this->assertDatabaseCount('fee_payments', 1);
        $this->assertSame(1, LedgerEntry::withoutGlobalScope('madrasa')->where('reference_type', 'fee_payment')->count());
        $this->assertSame(50000, $inv->fresh()->dueAmount());
        // Same key, different amount = conflict, nothing written.
        $this->pay($this->treasurer, $inv, 500, 'same-key')->assertStatus(422);
        $this->assertDatabaseCount('fee_payments', 1);
    }

    public function test_overpayment_negative_zero_and_future_date_rejected(): void
    {
        $this->structureAndGenerate($this->treasurer);
        $inv = $this->invoiceOf($this->child);
        $this->pay($this->treasurer, $inv, 1500.01, 'over')->assertStatus(422);
        $this->pay($this->treasurer, $inv, 0, 'zero')->assertSessionHasErrors();
        $this->pay($this->treasurer, $inv, -100, 'neg')->assertSessionHasErrors();
        $this->pay($this->treasurer, $inv, 100, 'future', now()->addDay()->toDateString())->assertSessionHasErrors();
        $this->assertDatabaseCount('fee_payments', 0);
        // Partial then exact remainder works; one paisa more after full payment rejected.
        $this->pay($this->treasurer, $inv, 1000, 'p1')->assertRedirect();
        $this->pay($this->treasurer, $inv, 500.01, 'p2')->assertStatus(422);
        $this->pay($this->treasurer, $inv, 500, 'p3')->assertRedirect();
        $this->assertSame('paid', $inv->fresh()->status());
        $this->pay($this->treasurer, $inv, 0.01, 'p4')->assertStatus(422);
        $this->assertDatabaseCount('fee_payments', 2);
    }

    public function test_discount_waiver_limits(): void
    {
        $this->structureAndGenerate($this->treasurer);
        $inv = $this->invoiceOf($this->other);
        $this->as($this->treasurer)->post("/money/invoices/{$inv->id}/discount",
            ['discount_amount' => 1500.01, 'reason' => 'x'])->assertStatus(422);
        $this->as($this->treasurer)->post("/money/invoices/{$inv->id}/discount",
            ['discount_amount' => -5])->assertSessionHasErrors();
        $this->as($this->treasurer)->post("/money/invoices/{$inv->id}/discount",
            ['discount_amount' => 500, 'reason' => 'এতিম'])->assertRedirect();
        $this->assertSame(100000, $inv->fresh()->dueAmount());
        $this->pay($this->treasurer, $inv, 1000, 'd1')->assertRedirect();
        // After paying, discount cannot grow past the paid part.
        $this->as($this->treasurer)->post("/money/invoices/{$inv->id}/discount",
            ['discount_amount' => 600])->assertStatus(422);
        // Full waiver on the other invoice.
        $inv2 = $this->invoiceOf($this->child);
        $this->as($this->principal)->post("/money/invoices/{$inv2->id}/discount",
            ['discount_amount' => 1500, 'reason' => 'সম্পূর্ণ মওকুফ'])->assertRedirect();
        $this->assertSame('waived', $inv2->fresh()->status());
        $this->pay($this->treasurer, $inv2, 1, 'w1')->assertStatus(422);
    }

    public function test_teacher_and_guardian_cannot_access_money(): void
    {
        $this->structureAndGenerate($this->treasurer);
        $inv = $this->invoiceOf($this->child);
        foreach ([$this->teacher, $this->guardian] as $u) {
            $this->as($u)->get('/money')->assertForbidden();
            $this->pay($u, $inv, 100, 'no-' . $u->id)->assertForbidden();
            $this->as($u)->post('/money/ledger', ['fund' => 'general', 'type' => 'income',
                'category' => 'x', 'amount' => 10, 'date' => now()->toDateString()])->assertForbidden();
            $this->as($u)->post('/money/generate', ['month' => $this->month])->assertForbidden();
        }
        $this->assertDatabaseCount('fee_payments', 0);
    }

    public function test_madrasa_isolation_other_madrasa_student_and_invoice(): void
    {
        $this->structureAndGenerate($this->treasurer);
        // Manual invoice for B's student from A rejected.
        $this->as($this->treasurer)->post('/money/invoices', ['student_id' => $this->childB->id,
            'title' => 'ভর্তি ফি', 'month' => $this->month, 'amount' => 500, 'fund' => 'general'])
            ->assertStatus(422);
        // B's invoice cannot be paid/discounted from A (404).
        $invB = FeeInvoice::create(['madrasa_id' => $this->b->id, 'student_id' => $this->childB->id,
            'title' => 'মাসিক বেতন', 'month' => $this->month, 'amount' => 200000]);
        $this->pay($this->treasurer, $invB, 100, 'cross')->assertNotFound();
        $this->as($this->treasurer)->post("/money/invoices/{$invB->id}/discount",
            ['discount_amount' => 100])->assertNotFound();
        // A's money page never lists B's invoice/student.
        $this->as($this->principal)->get('/money?month=' . $this->month)->assertOk()
            ->assertInertia(fn ($p) => $p->has('invoices', 2)->has('students', 2)
                ->where('report.invoice_total', 300000));
        $this->assertDatabaseCount('fee_payments', 0);
    }

    public function test_inactive_student_no_new_invoice_but_old_due_payable(): void
    {
        $this->as($this->treasurer)->post('/money/invoices', ['student_id' => $this->inactive->id,
            'title' => 'ভর্তি ফি', 'month' => $this->month, 'amount' => 500, 'fund' => 'general'])
            ->assertStatus(422);
        // Invoice created while active, student later leaves: old due can still be paid.
        $inv = FeeInvoice::create(['madrasa_id' => $this->a->id, 'student_id' => $this->inactive->id,
            'title' => 'মাসিক বেতন', 'month' => $this->month, 'amount' => 150000]);
        $this->pay($this->treasurer, $inv, 1500, 'old-due')->assertRedirect();
        $this->assertSame('paid', $inv->fresh()->status());
    }

    public function test_future_month_and_duplicate_manual_invoice_rejected(): void
    {
        $future = now()->addMonth()->format('Y-m');
        $this->as($this->treasurer)->post('/money/generate', ['month' => $future])->assertStatus(422);
        $this->as($this->treasurer)->post('/money/invoices', ['student_id' => $this->child->id,
            'title' => 'ভর্তি ফি', 'month' => $future, 'amount' => 500, 'fund' => 'general'])->assertStatus(422);
        $this->as($this->treasurer)->post('/money/invoices', ['student_id' => $this->child->id,
            'title' => 'ভর্তি ফি', 'month' => $this->month, 'amount' => 500, 'fund' => 'general'])->assertRedirect();
        $this->as($this->treasurer)->post('/money/invoices', ['student_id' => $this->child->id,
            'title' => 'ভর্তি ফি', 'month' => $this->month, 'amount' => 500, 'fund' => 'general'])->assertStatus(422);
        $this->assertDatabaseCount('fee_invoices', 1);
    }

    public function test_funds_separate_expense_cannot_exceed_own_fund(): void
    {
        $ledger = fn ($fund, $type, $amount, $date = null) => $this->as($this->treasurer)->post('/money/ledger', [
            'fund' => $fund, 'type' => $type, 'category' => 'টেস্ট', 'amount' => $amount,
            'date' => $date ?? now()->toDateString()]);
        $ledger('zakat', 'income', 10000)->assertRedirect();
        $ledger('general', 'expense', 100)->assertStatus(422); // zakat money cannot cover general
        $ledger('zakat', 'expense', 10000.01)->assertStatus(422);
        $ledger('zakat', 'expense', 4000)->assertRedirect();
        $ledger('lillah', 'income', 0)->assertSessionHasErrors();
        $ledger('lillah', 'income', -50)->assertSessionHasErrors();
        $ledger('lillah', 'income', 50, now()->addDay()->toDateString())->assertSessionHasErrors();
        $this->as($this->principal)->get('/money?month=' . $this->month)->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('report.funds.zakat.income', 1000000)
                ->where('report.funds.zakat.expense', 400000)
                ->where('report.funds.zakat.balance', 600000)
                ->where('report.funds.general.balance', 0)
                ->where('report.funds.lillah.balance', 0));
    }

    public function test_guardian_sees_only_own_child_dues_and_payments(): void
    {
        $this->structureAndGenerate($this->treasurer);
        $this->pay($this->treasurer, $this->invoiceOf($this->child), 1000, 'g1')->assertRedirect();
        $this->as($this->guardian)->get('/guardian')->assertOk()
            ->assertInertia(fn ($p) => $p->has('children', 1)
                ->where('children.0.id', $this->child->id)
                ->where('children.0.fee_due_total', 50000)
                ->has('children.0.fee_invoices', 1)
                ->where('children.0.fee_invoices.0.paid', 100000)
                ->has('children.0.fee_payments', 1)
                ->where('children.0.fee_payments.0.amount', 100000));
        // Other child's student page is 404 for guardian.
        $this->as($this->guardian)->get("/students/{$this->other->id}")->assertNotFound();
    }

    public function test_structure_validation_and_class_scoping(): void
    {
        $this->as($this->treasurer)->post('/money/structures', ['department' => 'hifz',
            'name' => 'মাসিক বেতন', 'amount' => 0, 'fund' => 'general'])->assertSessionHasErrors();
        $this->as($this->treasurer)->post('/money/structures', ['department' => 'hifz',
            'name' => 'মাসিক বেতন', 'amount' => -100, 'fund' => 'general'])->assertSessionHasErrors();
        $this->as($this->treasurer)->post('/money/structures', ['department' => 'hifz',
            'name' => 'মাসিক বেতন', 'amount' => 100, 'fund' => 'own-pocket'])->assertSessionHasErrors();
        // Class-scoped structure only bills that class.
        Student::create(['madrasa_id' => $this->a->id, 'name' => 'NuraniKid', 'admission_no' => '9',
            'department' => 'nurani', 'class_name' => 'নূরানি ১']);
        $this->structureAndGenerate($this->treasurer);
        $this->assertDatabaseCount('fee_invoices', 2);
        $this->assertSame(0, FeeInvoice::withoutGlobalScope('madrasa')
            ->whereHas('student', fn ($q) => $q->where('name', 'NuraniKid'))->count());
    }
}
