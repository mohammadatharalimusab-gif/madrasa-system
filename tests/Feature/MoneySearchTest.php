<?php
namespace Tests\Feature;

use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\LedgerEntry;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoneySearchTest extends TestCase
{
    use RefreshDatabase;

    private Madrasa $a;
    private Madrasa $b;
    private User $treasurer;
    private User $teacher;
    private Student $rahim;
    private Student $karim;
    private Student $paidStudent;
    private string $month;

    protected function setUp(): void
    {
        parent::setUp();
        MadrasaRoles::ensurePermissions();
        $this->month = now()->format('Y-m');
        $this->a = Madrasa::create(['name' => 'A', 'slug' => 'a', 'types' => ['hifz', 'kitab']]);
        $this->b = Madrasa::create(['name' => 'B', 'slug' => 'b', 'types' => ['hifz']]);

        $mk = fn ($email) => User::create(['name' => $email, 'email' => $email, 'password' => 'password']);
        $this->treasurer = $mk('treasurer@test');
        $this->teacher = $mk('teacher@test');
        MadrasaRoles::attach($this->a, $this->treasurer, 'treasurer');
        MadrasaRoles::attach($this->a, $this->teacher, 'teacher');

        $this->rahim = $this->student($this->a, 'মোঃ রহিম উদ্দিন', '101', 'হিফজ বিভাগ');
        $this->karim = $this->student($this->a, 'Abdul Karim', '202', 'মিশকাত');
        $this->paidStudent = $this->student($this->a, 'রহিমা খাতুন', '303', 'হিফজ বিভাগ');
        // Same searchable name/admission in another madrasa must never leak.
        $other = $this->student($this->b, 'মোঃ রহিম উদ্দিন', '101', 'হিফজ বিভাগ');
        // Guardian mobiles: same number in both madrasas, search stays isolated.
        $guardian = User::create(['name' => 'আব্দুল হক', 'email' => 'guardian@test',
            'password' => 'password', 'phone' => '01712345678']);
        $otherGuardian = User::create(['name' => 'আব্দুল হক', 'email' => 'other-guardian@test',
            'password' => 'password', 'phone' => '01712345678']);
        $this->rahim->update(['guardian_user_id' => $guardian->id]);
        $other->update(['guardian_user_id' => $otherGuardian->id]);

        $this->invoice($this->rahim, 150000);
        $this->invoice($this->karim, 200000);
        $paidInvoice = $this->invoice($this->paidStudent, 150000);
        $this->invoice($other, 990000);
        FeePayment::create([
            'madrasa_id' => $this->a->id,
            'fee_invoice_id' => $paidInvoice->id,
            'student_id' => $this->paidStudent->id,
            'amount' => 150000,
            'method' => 'cash',
            'paid_at' => now()->startOfDay()->toDateTimeString(),
            'receipt_no' => 'R-test-paid',
            'idempotency_key' => 'already-paid',
            'received_by' => $this->treasurer->id,
        ]);
    }

    private function student(Madrasa $madrasa, string $name, string $admission, string $class): Student
    {
        return Student::create([
            'madrasa_id' => $madrasa->id,
            'name' => $name,
            'admission_no' => $admission,
            'department' => $class === 'মিশকাত' ? 'kitab' : 'hifz',
            'class_name' => $class,
        ]);
    }

    private function invoice(Student $student, int $amount): FeeInvoice
    {
        return FeeInvoice::create([
            'madrasa_id' => $student->madrasa_id,
            'student_id' => $student->id,
            'title' => 'মাসিক বেতন',
            'month' => $this->month,
            'amount' => $amount,
            'fund' => 'general',
        ]);
    }

    private function search(User $user, string $search)
    {
        return $this->actingAs($user)
            ->withSession(['current_madrasa_id' => $this->a->id])
            ->get('/money?' . http_build_query(['month' => $this->month, 'search' => $search]));
    }

    public function test_search_by_bengali_name_filters_all_due_and_paid_tabs_without_leaking_other_madrasa(): void
    {
        $this->search($this->treasurer, 'রহিম')->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('search', 'রহিম')
                ->has('invoices', 2)
                ->has('defaulters', 1)
                ->where('defaulters.0.student.name', 'মোঃ রহিম উদ্দিন')
                ->where('defaulters.0.due', 150000)
                ->has('paidList', 1)
                ->where('paidList.0.student.name', 'রহিমা খাতুন')
                // Search narrows lists, never the whole-month money totals.
                ->where('report.invoice_total', 500000)
                ->where('report.collected', 150000)
                ->where('report.due_total', 350000)
                ->where('report.defaulters_count', 2));
    }

    public function test_search_by_admission_number_in_english_and_bengali_digits(): void
    {
        foreach (['202', '২০২'] as $term) {
            $this->search($this->treasurer, $term)->assertOk()
                ->assertInertia(fn ($p) => $p
                    ->has('invoices', 1)
                    ->where('invoices.0.student.name', 'Abdul Karim')
                    ->has('defaulters', 1)
                    ->has('paidList', 0));
        }
    }

    public function test_search_by_class_and_case_insensitive_english_name(): void
    {
        $this->search($this->treasurer, 'মিশকাত')->assertOk()
            ->assertInertia(fn ($p) => $p->has('invoices', 1)
                ->where('invoices.0.student.admission_no', '202'));

        $this->search($this->treasurer, 'abdul')->assertOk()
            ->assertInertia(fn ($p) => $p->has('invoices', 1)
                ->where('invoices.0.student.name', 'Abdul Karim'));
    }

    public function test_search_by_guardian_mobile_partial_and_bengali_digits(): void
    {
        foreach (['01712', '০১৭১২', '01712345678'] as $term) {
            $this->search($this->treasurer, $term)->assertOk()
                ->assertInertia(fn ($p) => $p
                    ->has('invoices', 1)
                    ->where('invoices.0.student.name', 'মোঃ রহিম উদ্দিন')
                    ->where('invoices.0.student.guardian_phone', '01712345678')
                    ->has('defaulters', 1));
        }
    }

    public function test_search_by_guardian_name_stays_inside_own_madrasa(): void
    {
        // Same guardian name exists in madrasa B: only own student may appear,
        // in the month list and in the 12-month year view alike.
        $this->search($this->treasurer, 'আব্দুল হক')->assertOk()
            ->assertInertia(fn ($p) => $p
                ->has('invoices', 1)
                ->where('invoices.0.student.name', 'মোঃ রহিম উদ্দিন')
                ->where('invoices.0.student.guardian_name', 'আব্দুল হক')
                ->has('yearInvoices', 1)
                ->where('yearInvoices.0.student.guardian_name', 'আব্দুল হক')
                ->has('defaulters', 1));
    }

    public function test_today_collected_and_recent_payments_are_reported(): void
    {
        $this->search($this->treasurer, '')->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('report.today_collected', 150000)
                ->where('report.today_count', 1)
                ->has('recentPayments', 1)
                ->where('recentPayments.0.student', 'রহিমা খাতুন')
                ->where('recentPayments.0.amount', 150000)
                ->where('recentPayments.0.receipt_no', 'R-test-paid'));
    }

    public function test_search_with_no_match_returns_empty_lists_but_keeps_month_totals(): void
    {
        $this->search($this->treasurer, 'এমন কেউ নেই')->assertOk()
            ->assertInertia(fn ($p) => $p
                ->has('invoices', 0)
                ->has('defaulters', 0)
                ->has('paidList', 0)
                ->where('report.invoice_total', 500000)
                ->where('report.due_total', 350000));
    }

    public function test_search_is_permission_checked_and_length_limited(): void
    {
        $this->search($this->teacher, 'রহিম')->assertForbidden();
        $this->search($this->treasurer, str_repeat('ক', 101))->assertSessionHasErrors('search');
    }

    public function test_confirming_the_form_records_full_due_and_clears_due(): void
    {
        $invoice = FeeInvoice::withoutGlobalScope('madrasa')
            ->where('student_id', $this->rahim->id)->firstOrFail();

        // “বেতন নিলাম” only opens the form; this is the “জমা করুন” confirm
        // with the prefilled full due left unchanged.
        $this->actingAs($this->treasurer)
            ->withSession(['current_madrasa_id' => $this->a->id])
            ->post("/money/invoices/{$invoice->id}/pay", [
                'amount' => $invoice->dueAmount() / 100,
                'method' => 'cash',
                'paid_at' => now()->toDateString(),
                'idempotency_key' => 'confirm-full-rahim',
            ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(0, $invoice->fresh()->dueAmount());
        $this->assertSame('paid', $invoice->fresh()->status());
        $this->assertDatabaseHas('fee_payments', [
            'fee_invoice_id' => $invoice->id,
            'amount' => 150000,
            'method' => 'cash',
            'paid_at' => now()->startOfDay()->toDateTimeString(),
        ]);
        $this->assertSame(1, LedgerEntry::withoutGlobalScope('madrasa')
            ->where('reference_type', 'fee_payment')
            ->where('amount', 150000)
            ->count());
    }

    public function test_confirming_the_form_with_less_money_by_bkash_leaves_the_rest_due(): void
    {
        $invoice = FeeInvoice::withoutGlobalScope('madrasa')
            ->where('student_id', $this->karim->id)->firstOrFail();

        // Guardian paid ৳500 of ৳2,000 by bKash: treasurer lowers the
        // prefilled amount and picks the method for this payment only.
        $this->actingAs($this->treasurer)
            ->withSession(['current_madrasa_id' => $this->a->id])
            ->post("/money/invoices/{$invoice->id}/pay", [
                'amount' => 500,
                'method' => 'bkash',
                'paid_at' => now()->toDateString(),
                'idempotency_key' => 'confirm-partial-karim',
            ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(150000, $invoice->fresh()->dueAmount());
        $this->assertSame('partial', $invoice->fresh()->status());
        $this->assertDatabaseHas('fee_payments', [
            'fee_invoice_id' => $invoice->id,
            'amount' => 50000,
            'method' => 'bkash',
        ]);
    }

    public function test_money_page_has_prominent_search_and_payment_form_copy(): void
    {
        $source = file_get_contents(resource_path('js/Pages/Money.jsx'));

        $this->assertStringContainsString('নাম, রোল, ভর্তি নম্বর, শ্রেণি, গার্জিয়ানের নাম বা মোবাইল', $source);
        $this->assertStringContainsString('বেতন নিলাম', $source);
        $this->assertStringContainsString('বাকি বেতন', $source);
        $this->assertStringContainsString('কত টাকা দিলো?', $source);
        $this->assertStringContainsString('কিভাবে দিলো?', $source);
        $this->assertStringContainsString('জমা করুন', $source);
        $this->assertStringContainsString('ছাড়/মওকুফ', $source);
        // The button must open the form, never record instantly.
        $this->assertStringContainsString('onClick={togglePayForm}', $source);
        $this->assertStringNotContainsString('takeFullDue', $source);
    }

    public function test_money_page_starts_with_big_paid_unpaid_and_all_menu_boxes(): void
    {
        $source = file_get_contents(resource_path('js/Pages/Money.jsx'));

        foreach (['যারা বেতন দিয়েছে', 'যারা বেতন দেয়নি', 'সব ছাত্র / সব বিল',
            'জমা হয়েছে', 'বাকি আছে', 'মোট বিল', 'aria-pressed', 'money-bill-list'] as $copy) {
            $this->assertStringContainsString($copy, $source);
        }

        // The treasurer sees the menu boxes before the search box.
        $this->assertLessThan(
            strpos($source, 'নাম, রোল, ভর্তি নম্বর, শ্রেণি, গার্জিয়ানের নাম বা মোবাইল'),
            strpos($source, 'যারা বেতন দিয়েছে')
        );
        // Box counts are students, amounts come from the filtered lists.
        $this->assertStringContainsString('studentCount(filteredPaid)', $source);
        $this->assertStringContainsString('studentCount(filteredDefaulters)', $source);
        $this->assertStringContainsString("sumBy(filteredPaid, 'paid')", $source);
        $this->assertStringContainsString("sumBy(filteredDefaulters, 'due')", $source);
        // Easy extras: department/class chips and today's collection.
        foreach (['সব বিভাগ', 'সব শ্রেণি', 'আজ কত উঠলো', 'সাম্প্রতিক জমা',
            'guardian_phone', 'today_collected', 'recentPayments'] as $copy) {
            $this->assertStringContainsString($copy, $source);
        }
    }
}
