<?php
namespace Tests\Feature;
use App\Models\AdmissionApplication;
use App\Models\FeeInvoice;
use App\Models\LedgerEntry;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdmissionsTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a; private Madrasa $b;
    private User $principal; private User $treasurer; private User $office;
    private User $teacher; private User $guardian; private User $principalB;

    protected function setUp(): void
    {
        parent::setUp();
        MadrasaRoles::ensurePermissions();
        $this->a = Madrasa::create(['name' => 'A', 'slug' => 'a', 'types' => ['hifz']]);
        $this->b = Madrasa::create(['name' => 'B', 'slug' => 'b', 'types' => ['kitab']]);
        $mk = fn ($e) => User::create(['name' => $e, 'email' => $e, 'password' => 'password']);
        $this->principal = $mk('pa@test'); $this->treasurer = $mk('tr@test');
        $this->office = $mk('of@test'); $this->teacher = $mk('te@test');
        $this->guardian = $mk('gu@test'); $this->principalB = $mk('pb@test');
        MadrasaRoles::attach($this->a, $this->principal, 'madrasa_admin');
        MadrasaRoles::attach($this->a, $this->treasurer, 'treasurer');
        MadrasaRoles::attach($this->a, $this->office, 'office');
        MadrasaRoles::attach($this->a, $this->teacher, 'teacher');
        MadrasaRoles::attach($this->a, $this->guardian, 'guardian');
        MadrasaRoles::attach($this->b, $this->principalB, 'madrasa_admin');
    }
    private function as(User $u, ?Madrasa $m = null)
    {
        return $this->actingAs($u)->withSession(['current_madrasa_id' => ($m ?? $this->a)->id]);
    }
    private function apply(array $extra = []): AdmissionApplication
    {
        $this->as($this->office)->post('/admissions', array_merge([
            'name' => 'নতুন ছাত্র', 'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ',
            'guardian_name' => 'অভিভাবক', 'guardian_phone' => '01899999999',
            'guardian_email' => 'newguardian@test',
        ], $extra))->assertRedirect()->assertSessionHasNoErrors();
        return AdmissionApplication::latest('id')->firstOrFail();
    }
    private function primaryApproved(int $feeTaka = 2000): AdmissionApplication
    {
        $app = $this->apply();
        $this->as($this->principal)->post("/admissions/{$app->id}/primary-approve",
            ['fee_amount' => $feeTaka])->assertRedirect()->assertSessionHasNoErrors();
        return $app->fresh();
    }
    private function pay(AdmissionApplication $app, $amount = 2000, string $key = 'k1')
    {
        return $this->as($this->treasurer)->post("/admissions/{$app->id}/pay", [
            'amount' => $amount, 'method' => 'bkash',
            'paid_at' => now()->toDateString(), 'idempotency_key' => $key,
        ]);
    }

    public function test_full_flow_application_to_student_with_guardian_and_accounts(): void
    {
        Storage::fake('public');
        $app = $this->apply(['photo' => UploadedFile::fake()->image('kid.jpg', 200, 200),
            'date_of_birth' => '2016-05-01', 'previous_madrasa' => 'পুরনো মাদ্রাসা']);
        $this->assertSame('submitted', $app->status);
        $this->assertNotNull($app->photo_path);
        // Not a student yet.
        $this->assertSame(0, Student::count());

        $this->as($this->principal)->post("/admissions/{$app->id}/primary-approve",
            ['fee_amount' => 2000])->assertRedirect()->assertSessionHasNoErrors();
        $app->refresh();
        $this->assertSame('primary_approved', $app->status);
        $this->assertSame(200000, $app->fee_amount);
        $this->assertSame('awaiting_payment', $app->stage());

        // Partial payment: 1200 of 2000.
        $this->pay($app, 1200)->assertRedirect()->assertSessionHasNoErrors();
        $app->refresh();
        $this->assertSame(120000, $app->paidAmount());
        $this->assertSame(80000, $app->dueAmount());
        $this->assertTrue($app->readyForFinal());

        $this->as($this->principal)->post("/admissions/{$app->id}/final-approve", [
            'admission_no' => 'A-101', 'roll_no' => '9',
            'guardian_email' => 'newguardian@test', 'guardian_password' => 'guardian123',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $app->refresh();
        $this->assertSame('final_approved', $app->status);
        $student = Student::findOrFail($app->student_id);
        $this->assertSame('নতুন ছাত্র', $student->name);
        $this->assertSame('A-101', $student->admission_no);
        $this->assertSame('9', $student->roll_no);
        $this->assertNotNull($student->photo_path);
        Storage::disk('public')->assertExists($student->photo_path);

        // Guardian account created, linked, can see own child.
        $guardian = User::where('email', 'newguardian@test')->firstOrFail();
        $this->assertSame($guardian->id, $student->guardian_user_id);
        $this->assertSame('guardian', $guardian->roleIn($this->a->id));
        $this->as($guardian)->get('/guardian')
            ->assertInertia(fn ($p) => $p->where('children.0.name', 'নতুন ছাত্র'));
        $this->post('/logout');
        $this->post('/login', ['email' => 'newguardian@test', 'password' => 'guardian123'])
            ->assertRedirect();

        // Fee in accounts: bill 2000, paid 1200, dues 800, ledger income.
        $invoice = FeeInvoice::where('student_id', $student->id)->firstOrFail();
        $this->assertSame('ভর্তি ফি', $invoice->title);
        $this->assertSame(200000, $invoice->amount);
        $this->assertSame(120000, $invoice->paidAmount());
        $this->assertSame(80000, $invoice->dueAmount());
        $this->assertSame(120000, (int) LedgerEntry::where('type', 'income')
            ->where('category', 'ফি আদায়')->sum('amount'));
    }

    public function test_final_approval_blocked_before_payment_and_before_primary(): void
    {
        $app = $this->apply();
        // Before primary approval.
        $this->as($this->principal)->post("/admissions/{$app->id}/final-approve", [
            'admission_no' => 'A-1', 'guardian_email' => 'g@test', 'guardian_password' => 'guardian123',
        ])->assertStatus(422);
        // After primary, before any payment.
        $this->as($this->principal)->post("/admissions/{$app->id}/primary-approve",
            ['fee_amount' => 2000])->assertRedirect();
        $this->as($this->principal)->post("/admissions/{$app->id}/final-approve", [
            'admission_no' => 'A-1', 'guardian_email' => 'g@test', 'guardian_password' => 'guardian123',
        ])->assertStatus(422);
        $this->assertSame(0, Student::count());
        // Payment before primary approval is also blocked.
        $app2 = $this->apply(['guardian_phone' => '01888888888']);
        $this->pay($app2, 100, 'early')->assertStatus(422);
    }

    public function test_zero_fee_does_not_deadlock(): void
    {
        $app = $this->primaryApproved(0);
        $this->assertTrue($app->readyForFinal());
        $this->as($this->principal)->post("/admissions/{$app->id}/final-approve", [
            'admission_no' => 'A-7', 'guardian_email' => 'newguardian@test',
            'guardian_password' => 'guardian123',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Student::count());
        $this->assertSame(0, FeeInvoice::count());
    }

    public function test_role_limits(): void
    {
        $app = $this->apply();
        // Teacher and guardian cannot even see the admission page.
        $this->as($this->teacher)->get('/admissions')->assertForbidden();
        $this->as($this->guardian)->get('/admissions')->assertForbidden();
        $this->as($this->teacher)->post('/admissions', [
            'name' => 'x', 'department' => 'hifz',
            'guardian_name' => 'y', 'guardian_phone' => '01',
        ])->assertForbidden();
        // Treasurer can view + pay, cannot approve or enter applications.
        $this->as($this->treasurer)->get('/admissions')->assertOk();
        $this->as($this->treasurer)->post("/admissions/{$app->id}/primary-approve",
            ['fee_amount' => 100])->assertForbidden();
        $this->as($this->treasurer)->post("/admissions/{$app->id}/reject", [])->assertForbidden();
        $this->as($this->treasurer)->post("/admissions/{$app->id}/final-approve", [
            'admission_no' => 'A-1', 'guardian_email' => 'g@test', 'guardian_password' => 'guardian123',
        ])->assertForbidden();
        // Office can enter, cannot approve or take money.
        $this->as($this->office)->post("/admissions/{$app->id}/primary-approve",
            ['fee_amount' => 100])->assertForbidden();
        $this->as($this->principal)->post("/admissions/{$app->id}/primary-approve",
            ['fee_amount' => 1000])->assertRedirect();
        $this->as($this->office)->post("/admissions/{$app->id}/pay", [
            'amount' => 100, 'method' => 'cash', 'paid_at' => now()->toDateString(),
            'idempotency_key' => 'office-pay',
        ])->assertForbidden();
        $this->pay($app->fresh(), 1000)->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_cross_madrasa_isolation(): void
    {
        $app = $this->apply();
        $this->as($this->principalB, $this->b)->get("/admissions/{$app->id}")->assertNotFound();
        $this->as($this->principalB, $this->b)
            ->post("/admissions/{$app->id}/primary-approve", ['fee_amount' => 100])->assertNotFound();
        $this->as($this->principalB, $this->b)->get('/admissions')
            ->assertInertia(fn ($p) => $p->has('applications', 0));
    }

    public function test_double_submit_protection(): void
    {
        $app = $this->primaryApproved();
        // Primary approval twice.
        $this->as($this->principal)->post("/admissions/{$app->id}/primary-approve",
            ['fee_amount' => 500])->assertStatus(422);
        $this->assertSame(200000, $app->fresh()->fee_amount);
        // Same payment key twice counts once.
        $this->pay($app, 2000, 'dup')->assertRedirect();
        $this->pay($app, 2000, 'dup')->assertRedirect()->assertSessionHas('success');
        $this->assertSame(200000, $app->fresh()->paidAmount());
        // Overpayment blocked.
        $this->pay($app, 1, 'over')->assertStatus(422);
        // Finalize twice: one student only.
        $payload = ['admission_no' => 'A-55', 'roll_no' => '3',
            'guardian_email' => 'newguardian@test', 'guardian_password' => 'guardian123'];
        $this->as($this->principal)->post("/admissions/{$app->id}/final-approve", $payload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->as($this->principal)->post("/admissions/{$app->id}/final-approve", $payload)
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1, Student::count());
        $this->assertSame(1, FeeInvoice::count());
    }

    public function test_dakhila_and_roll_conflicts_are_friendly(): void
    {
        Student::create(['madrasa_id' => $this->a->id, 'name' => 'পুরনো',
            'admission_no' => 'A-1', 'roll_no' => '5', 'department' => 'hifz',
            'class_name' => 'হিফজ বিভাগ']);
        $app = $this->primaryApproved();
        $this->pay($app)->assertRedirect();
        $base = ['guardian_email' => 'newguardian@test', 'guardian_password' => 'guardian123'];
        $this->as($this->principal)->post("/admissions/{$app->id}/final-approve",
            $base + ['admission_no' => 'A-1', 'roll_no' => '6'])->assertStatus(422);
        $this->as($this->principal)->post("/admissions/{$app->id}/final-approve",
            $base + ['admission_no' => 'A-2', 'roll_no' => '5'])->assertStatus(422);
        $this->assertSame(1, Student::count());
        $this->as($this->principal)->post("/admissions/{$app->id}/final-approve",
            $base + ['admission_no' => 'A-2', 'roll_no' => '6'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, Student::count());
    }

    public function test_reject_with_reason_and_no_further_steps(): void
    {
        $app = $this->apply();
        $this->as($this->principal)->post("/admissions/{$app->id}/reject",
            ['reason' => 'আসন নেই'])->assertRedirect()->assertSessionHasNoErrors();
        $app->refresh();
        $this->assertSame('rejected', $app->status);
        $this->assertSame('আসন নেই', $app->reject_reason);
        $this->as($this->principal)->post("/admissions/{$app->id}/primary-approve",
            ['fee_amount' => 100])->assertStatus(422);
        // Rejected stays listed separately.
        $this->as($this->principal)->get('/admissions')
            ->assertInertia(fn ($p) => $p->where('counts.rejected', 1)
                ->where('applications.0.stage', 'rejected'));
    }

    public function test_existing_guardian_account_is_linked_not_duplicated(): void
    {
        $app = $this->primaryApproved();
        $this->pay($app)->assertRedirect();
        // guardian@test already exists as guardian of this madrasa.
        $this->as($this->principal)->post("/admissions/{$app->id}/final-approve", [
            'admission_no' => 'A-9', 'guardian_email' => 'gu@test',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $student = Student::firstOrFail();
        $this->assertSame($this->guardian->id, $student->guardian_user_id);
        $this->assertSame('01899999999', $this->guardian->fresh()->phone);
    }

    public function test_list_counts_and_search(): void
    {
        $this->apply();
        $paid = $this->primaryApproved();
        $this->pay($paid)->assertRedirect();
        $this->as($this->principal)->get('/admissions')
            ->assertInertia(fn ($p) => $p->where('counts.submitted', 1)
                ->where('counts.paid', 1)->where('counts.awaiting_payment', 0));
        $this->as($this->principal)->get('/admissions?q=01899999999')
            ->assertInertia(fn ($p) => $p->has('applications', 2));
        $this->as($this->principal)->get('/admissions?q=' . urlencode('নেই'))
            ->assertInertia(fn ($p) => $p->has('applications', 0));
    }
}
