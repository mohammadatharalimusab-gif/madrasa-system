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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Independent audit of the money module: edge cases FeesTest did not cover. */
class FeesAuditTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a; private Madrasa $b;
    private User $principal; private User $treasurer; private User $office; private User $guardian;
    private Student $child; private Student $other;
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
        $this->office = $mk('of@test'); $this->guardian = $mk('gu@test');
        MadrasaRoles::attach($this->a, $this->principal, 'madrasa_admin');
        MadrasaRoles::attach($this->a, $this->treasurer, 'treasurer');
        MadrasaRoles::attach($this->a, $this->office, 'office');
        MadrasaRoles::attach($this->a, $this->guardian, 'guardian');
        $this->child = Student::create(['madrasa_id' => $this->a->id, 'name' => 'ChildA', 'admission_no' => '1',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'guardian_user_id' => $this->guardian->id]);
        $this->other = Student::create(['madrasa_id' => $this->a->id, 'name' => 'OtherA', 'admission_no' => '2',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ']);
    }
    private function as(User $u, ?Madrasa $m = null)
    {
        return $this->actingAs($u)->withSession(['current_madrasa_id' => ($m ?? $this->a)->id]);
    }
    private function structure($amount = 1500, string $name = 'মাসিক বেতন', ?string $class = 'হিফজ বিভাগ', string $fund = 'general')
    {
        return $this->as($this->treasurer)->post('/money/structures', [
            'department' => 'hifz', 'class_name' => $class, 'name' => $name,
            'amount' => $amount, 'fund' => $fund]);
    }
    private function generate(?string $month = null)
    {
        return $this->as($this->treasurer)->post('/money/generate', ['month' => $month ?? $this->month]);
    }
    private function invoiceOf(Student $s, ?string $month = null): FeeInvoice
    {
        return FeeInvoice::withoutGlobalScope('madrasa')->where('student_id', $s->id)
            ->when($month, fn ($q) => $q->where('month', $month))->firstOrFail();
    }
    private function pay(FeeInvoice $inv, $amount, string $key, array $extra = [])
    {
        return $this->as($this->treasurer)->post("/money/invoices/{$inv->id}/pay", array_merge([
            'amount' => $amount, 'method' => 'cash',
            'paid_at' => now()->toDateString(), 'idempotency_key' => $key], $extra));
    }
    private function ledger(array $data)
    {
        return $this->as($this->treasurer)->post('/money/ledger', array_merge([
            'fund' => 'general', 'type' => 'income', 'category' => 'দান',
            'amount' => 100, 'date' => now()->toDateString()], $data));
    }

    public function test_class_specific_structure_wins_over_department_wide_same_name(): void
    {
        // Department-wide created FIRST, then the class-specific one.
        $this->structure(1000, 'মাসিক বেতন', '')->assertRedirect();
        $this->structure(1500, 'মাসিক বেতন', 'হিফজ বিভাগ')->assertRedirect();
        $this->generate()->assertRedirect();
        $this->assertDatabaseCount('fee_invoices', 2); // one bill each, not two
        $this->assertSame(150000, $this->invoiceOf($this->child)->amount); // specific amount wins
    }

    public function test_structure_amount_change_and_class_change_do_not_rewrite_or_duplicate_old_bill(): void
    {
        $this->structure(1500)->assertRedirect();
        $this->generate()->assertRedirect();
        // Fee raised after billing: already-issued bill keeps its amount (snapshot).
        $this->structure(2000)->assertRedirect();
        $this->generate()->assertRedirect();
        $this->assertDatabaseCount('fee_invoices', 2);
        $this->assertSame(150000, $this->invoiceOf($this->child)->amount);
        // Student moves class, regenerate: still no second bill for the month.
        $this->child->update(['class_name' => 'অন্য শ্রেণি']);
        $this->generate()->assertRedirect();
        $this->assertSame(2, FeeInvoice::withoutGlobalScope('madrasa')->count());
    }

    public function test_every_money_action_writes_audit_log(): void
    {
        $this->structure()->assertRedirect();
        $this->generate()->assertRedirect();
        $this->as($this->treasurer)->post('/money/invoices', ['student_id' => $this->child->id,
            'title' => 'ভর্তি ফি', 'month' => $this->month, 'amount' => 500, 'fund' => 'general'])->assertRedirect();
        $inv = $this->invoiceOf($this->child, $this->month);
        $this->pay($inv, 100, 'audit-pay')->assertRedirect();
        $this->as($this->treasurer)->post("/money/invoices/{$inv->id}/discount",
            ['discount_amount' => 100, 'reason' => 'এতিম'])->assertRedirect();
        $this->ledger([])->assertRedirect();
        foreach (['fee_structure.saved', 'fee_invoices.generated', 'fee_invoice.created',
                  'fee_payment.received', 'fee_invoice.discount', 'ledger.income'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['madrasa_id' => $this->a->id, 'action' => $action]);
        }
    }

    public function test_ledger_double_submit_is_idempotent_and_conflict_rejected(): void
    {
        $data = ['amount' => 5000, 'idempotency_key' => 'donation-1'];
        $this->ledger($data)->assertRedirect();
        $this->ledger($data)->assertRedirect(); // double submit / retry
        $this->assertDatabaseCount('ledger_entries', 1);
        // Same key, different amount: conflict, nothing written.
        $this->ledger(['amount' => 6000, 'idempotency_key' => 'donation-1'])->assertStatus(422);
        $this->assertDatabaseCount('ledger_entries', 1);
        // A genuinely new entry with a new key still works.
        $this->ledger(['amount' => 5000, 'idempotency_key' => 'donation-2'])->assertRedirect();
        $this->assertDatabaseCount('ledger_entries', 2);
    }

    public function test_receipt_number_never_reused_after_payment_row_removed(): void
    {
        $this->structure()->assertRedirect();
        $this->generate()->assertRedirect();
        $invA = $this->invoiceOf($this->child);
        $invB = $this->invoiceOf($this->other);
        $this->pay($invA, 100, 'r1')->assertRedirect();
        $this->pay($invB, 100, 'r2')->assertRedirect();
        $receipts = FeePayment::withoutGlobalScope('madrasa')->pluck('receipt_no');
        $this->assertSame(2, $receipts->unique()->count());
        // Simulate a payment row disappearing (cascade/manual cleanup):
        // the next receipt must not collide with the surviving one.
        FeePayment::withoutGlobalScope('madrasa')->where('idempotency_key', 'r1')->delete();
        $this->pay($invA, 100, 'r3')->assertRedirect();
        $all = FeePayment::withoutGlobalScope('madrasa')->pluck('receipt_no');
        $this->assertSame($all->count(), $all->unique()->count());
    }

    public function test_sub_paisa_amounts_rejected_and_discount_not_wiped(): void
    {
        $this->structure()->assertRedirect();
        $this->generate()->assertRedirect();
        $inv = $this->invoiceOf($this->child);
        $this->as($this->treasurer)->post("/money/invoices/{$inv->id}/discount",
            ['discount_amount' => 500, 'reason' => 'এতিম'])->assertRedirect();
        // 0.004 taka rounds to 0 paisa: must not silently wipe the 500 discount.
        $this->as($this->treasurer)->post("/money/invoices/{$inv->id}/discount",
            ['discount_amount' => 0.004, 'reason' => 'x'])->assertSessionHasErrors();
        $this->assertSame(50000, $inv->fresh()->discount_amount);
        $this->pay($inv, 100.999, 'sub1')->assertSessionHasErrors();
        $this->ledger(['amount' => 10.001])->assertSessionHasErrors();
        $this->structure(100.001, 'অন্য ফি')->assertSessionHasErrors();
        $this->as($this->treasurer)->post('/money/invoices', ['student_id' => $this->child->id,
            'title' => 'ভর্তি ফি', 'month' => $this->month, 'amount' => 10.001, 'fund' => 'general'])
            ->assertSessionHasErrors();
        $this->assertDatabaseCount('fee_payments', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
    }

    public function test_discount_requires_reason_and_reason_is_kept_visible(): void
    {
        $this->structure()->assertRedirect();
        $this->generate()->assertRedirect();
        $inv = $this->invoiceOf($this->child);
        $this->as($this->treasurer)->post("/money/invoices/{$inv->id}/discount",
            ['discount_amount' => 500])->assertStatus(422);
        $this->assertSame(0, $inv->fresh()->discount_amount);
        $this->as($this->treasurer)->post("/money/invoices/{$inv->id}/discount",
            ['discount_amount' => 500, 'reason' => 'এতিম ছাত্র'])->assertRedirect();
        // The reason must come back to the page so editing the amount does not wipe it.
        $this->as($this->principal)->get('/money?month=' . $this->month)->assertOk()
            ->assertInertia(fn ($p) => $p->where('invoices.1.discount_reason', 'এতিম ছাত্র'));
        // Removing a discount (0) needs no reason.
        $this->as($this->treasurer)->post("/money/invoices/{$inv->id}/discount",
            ['discount_amount' => 0])->assertRedirect();
        $this->assertSame(0, $inv->fresh()->discount_amount);
    }

    public function test_expense_cannot_be_dated_before_the_fund_had_the_money(): void
    {
        $yesterday = now()->subDay()->toDateString();
        $this->ledger(['fund' => 'zakat', 'amount' => 10000])->assertRedirect(); // income today
        // Spending it yesterday would make yesterday's fund balance negative.
        $this->ledger(['fund' => 'zakat', 'type' => 'expense', 'amount' => 100, 'date' => $yesterday])
            ->assertStatus(422);
        $this->ledger(['fund' => 'zakat', 'type' => 'expense', 'amount' => 100])->assertRedirect();
        // Income dated yesterday can cover an expense dated yesterday.
        $this->ledger(['fund' => 'lillah', 'amount' => 1000, 'date' => $yesterday])->assertRedirect();
        $this->ledger(['fund' => 'lillah', 'type' => 'expense', 'amount' => 1000, 'date' => $yesterday])
            ->assertRedirect();
        $this->assertSame(0, LedgerEntry::withoutGlobalScope('madrasa')
            ->where('fund', 'lillah')->where('type', 'income')->sum('amount')
            - LedgerEntry::withoutGlobalScope('madrasa')
            ->where('fund', 'lillah')->where('type', 'expense')->sum('amount'));
    }

    public function test_demoted_treasurer_loses_money_access_but_keeps_other_madrasa_role(): void
    {
        MadrasaRoles::attach($this->b, $this->treasurer, 'treasurer');
        // Principal changes the treasurer's role in madrasa A to teacher.
        $this->as($this->principal)->post('/staff', ['name' => 'tr', 'email' => 'tr@test',
            'password' => 'password', 'role' => 'teacher'])->assertRedirect();
        $this->assertSame('teacher', $this->treasurer->fresh()->roleIn($this->a->id));
        // Fresh instances, as in real separate requests.
        $this->as($this->treasurer->fresh())->get('/money')->assertForbidden();
        $this->as($this->treasurer->fresh())->post('/money/ledger', ['fund' => 'general',
            'type' => 'income', 'category' => 'x', 'amount' => 10,
            'date' => now()->toDateString()])->assertForbidden();
        // Still treasurer in madrasa B.
        $this->as($this->treasurer->fresh(), $this->b)->get('/money')->assertOk();
    }

    public function test_office_suspended_and_super_admin_boundaries(): void
    {
        // Super admin must pick a madrasa first; then sees the money page.
        $super = User::create(['name' => 'S', 'email' => 's@test', 'password' => 'password',
            'is_super_admin' => true]);
        $this->actingAs($super)->get('/money')->assertForbidden();
        $this->as($super)->get('/money')->assertOk();
        $this->as($this->office)->get('/money')->assertForbidden();
        $this->as($this->office)->post('/money/ledger', ['fund' => 'general', 'type' => 'income',
            'category' => 'x', 'amount' => 10, 'date' => now()->toDateString()])->assertForbidden();
        // Suspended madrasa: its treasurer cannot do money work.
        $this->a->update(['status' => 'suspended']);
        $this->as($this->treasurer)->get('/money')->assertForbidden();
        $this->ledger([])->assertForbidden();
        $this->generate()->assertForbidden();
    }

    public function test_other_guardian_sees_no_child_and_no_receipts(): void
    {
        $this->structure()->assertRedirect();
        $this->generate()->assertRedirect();
        $this->pay($this->invoiceOf($this->child), 1000, 'g-pay')->assertRedirect();
        $stranger = User::create(['name' => 'G2', 'email' => 'g2@test', 'password' => 'password']);
        MadrasaRoles::attach($this->a, $stranger, 'guardian');
        $this->as($stranger)->get('/guardian')->assertOk()
            ->assertInertia(fn ($p) => $p->has('children', 0));
        $this->as($stranger)->get("/students/{$this->child->id}")->assertNotFound();
    }

    public function test_dhaka_early_morning_today_is_not_future(): void
    {
        $this->structure()->assertRedirect();
        // 01:00 in Dhaka on 1 Jan: in UTC it is still 31 Dec.
        $this->travelTo(Carbon::parse('2027-01-01 01:00:00', 'Asia/Dhaka'));
        $this->generate('2027-01')->assertRedirect(); // new month must be billable
        $inv = $this->invoiceOf($this->child, '2027-01');
        $this->pay($inv, 100, 'dhaka-1', ['paid_at' => '2027-01-01'])->assertRedirect();
        $this->ledger(['date' => '2027-01-01'])->assertRedirect();
        $this->assertDatabaseCount('fee_payments', 1);
    }

    public function test_idempotent_replay_with_different_method_or_date_rejected(): void
    {
        $this->structure()->assertRedirect();
        $this->generate()->assertRedirect();
        $inv = $this->invoiceOf($this->child);
        $this->pay($inv, 100, 'same')->assertRedirect();
        $this->pay($inv, 100, 'same', ['method' => 'bkash'])->assertStatus(422);
        $this->pay($inv, 100, 'same', ['paid_at' => now()->subDay()->toDateString()])->assertStatus(422);
        $this->pay($inv, 100, 'same')->assertRedirect(); // exact replay still fine
        $this->assertDatabaseCount('fee_payments', 1);
    }

    public function test_report_reconciles_across_months_and_dashboard_keeps_paisa(): void
    {
        $lastMonth = now()->subMonth()->format('Y-m');
        $old = FeeInvoice::create(['madrasa_id' => $this->a->id, 'student_id' => $this->child->id,
            'title' => 'মাসিক বেতন', 'month' => $lastMonth, 'amount' => 150050]);
        // Old bill paid (partly, with paisa) today.
        $this->pay($old, 1000.50, 'cross-month')->assertRedirect();
        // Another bill paid on the LAST day of last month must appear in
        // last month's cash report and payment list (month-end boundary).
        $monthEnd = now()->subMonth()->endOfMonth()->toDateString();
        $old2 = FeeInvoice::create(['madrasa_id' => $this->a->id, 'student_id' => $this->other->id,
            'title' => 'মাসিক বেতন', 'month' => $lastMonth, 'amount' => 10000]);
        $this->pay($old2, 100, 'month-end', ['paid_at' => $monthEnd])->assertRedirect();
        // Invoice-month report: collected against that month's bills.
        $this->as($this->principal)->get('/money?month=' . $lastMonth)->assertOk()
            ->assertInertia(fn ($p) => $p->where('report.invoice_total', 160050)
                ->where('report.collected', 110050)
                ->where('report.due_total', 50000)
                ->has('payments', 1)
                ->where('report.funds.general.income', 10000)); // only the month-end cash
        // Current month: cash income shows in the fund; all-time dues include the old bill.
        $this->as($this->principal)->get('/money?month=' . $this->month)->assertOk()
            ->assertInertia(fn ($p) => $p->where('report.funds.general.income', 100050)
                ->where('report.due_total', 0)
                ->where('report.due_total_all', 50000));
        // Dashboard keeps paisa instead of rounding to whole taka.
        $this->as($this->principal)->get('/dashboard')->assertOk()
            ->assertInertia(fn ($p) => $p->where('stats.collected_month', '৳১,০০০.৫০')
                ->where('stats.due_total', '৳৫০০'));
    }

    public function test_wrong_structure_can_be_switched_off_before_billing(): void
    {
        $this->structure(1500, 'মাসিক বেতনন')->assertRedirect(); // typo name
        $this->structure(1500, 'মাসিক বেতন')->assertRedirect();   // corrected name
        $wrong = FeeStructure::withoutGlobalScope('madrasa')->where('name', 'মাসিক বেতনন')->firstOrFail();
        $this->as($this->treasurer)->post("/money/structures/{$wrong->id}/toggle")->assertRedirect();
        $this->generate()->assertRedirect();
        $this->assertDatabaseCount('fee_invoices', 2); // billed once, not twice
        $this->assertDatabaseHas('audit_logs', ['action' => 'fee_structure.toggled']);
        // Another madrasa's structure cannot be toggled from here.
        $foreign = FeeStructure::create(['madrasa_id' => $this->b->id, 'department' => 'kitab',
            'class_name' => '', 'name' => 'মাসিক বেতন', 'amount' => 100000]);
        $this->as($this->treasurer)->post("/money/structures/{$foreign->id}/toggle")->assertNotFound();
        // Teacher cannot toggle.
        $teacher = User::create(['name' => 'T', 'email' => 't@test', 'password' => 'password']);
        MadrasaRoles::attach($this->a, $teacher, 'teacher');
        $this->as($teacher)->post("/money/structures/{$wrong->id}/toggle")->assertForbidden();
    }

    public function test_invalid_month_fund_and_method_rejected(): void
    {
        $this->generate('2026-13')->assertSessionHasErrors();
        $this->as($this->principal)->get('/money?month=2026-13')->assertSessionHasErrors();
        $this->as($this->treasurer)->post('/money/invoices', ['student_id' => $this->child->id,
            'title' => 'ভর্তি ফি', 'month' => $this->month, 'amount' => 100, 'fund' => 'pocket'])
            ->assertSessionHasErrors();
        $this->structure()->assertRedirect();
        $this->generate()->assertRedirect();
        $this->pay($this->invoiceOf($this->child), 100, 'm1', ['method' => 'card'])
            ->assertSessionHasErrors();
        $this->assertDatabaseCount('fee_payments', 0);
        $this->assertSame(0, DB::table('ledger_entries')->count());
    }
}
