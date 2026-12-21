<?php
namespace Tests\Feature;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\Madrasa;
use App\Models\Notice;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GapsAuditTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a; private Madrasa $b;
    private User $principal; private User $treasurer; private User $office; private User $guardian;

    protected function setUp(): void
    {
        parent::setUp();
        MadrasaRoles::ensurePermissions();
        $this->a = Madrasa::create(['name' => 'A', 'slug' => 'a', 'types' => ['hifz']]);
        $this->b = Madrasa::create(['name' => 'B', 'slug' => 'b', 'types' => ['kitab']]);
        $mk = fn ($e) => User::create(['name' => $e, 'email' => $e, 'password' => 'password']);
        $this->principal = $mk('pa@test'); $this->treasurer = $mk('tr@test');
        $this->office = $mk('of@test'); $this->guardian = $mk('gu@test');
        MadrasaRoles::attach($this->a, $this->principal, 'madrasa_admin');
        MadrasaRoles::attach($this->a, $this->treasurer, 'treasurer');
        MadrasaRoles::attach($this->a, $this->office, 'office');
        MadrasaRoles::attach($this->a, $this->guardian, 'guardian');
    }
    private function as(User $u, ?Madrasa $m = null)
    {
        return $this->actingAs($u)->withSession(['current_madrasa_id' => ($m ?? $this->a)->id]);
    }
    private function student(array $extra = []): Student
    {
        return Student::create(array_merge(['madrasa_id' => $this->a->id, 'name' => 'আব্দুল্লাহ',
            'admission_no' => 'A-1', 'roll_no' => '5', 'department' => 'hifz',
            'class_name' => 'হিফজ বিভাগ'], $extra));
    }

    public function test_roll_saved_shown_and_searchable_everywhere(): void
    {
        $this->as($this->principal)->post('/students', [
            'name' => 'রোলওয়ালা', 'admission_no' => 'A-9', 'roll_no' => '17',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ',
            'guardian_user_id' => $this->guardian->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $s = Student::where('admission_no', 'A-9')->firstOrFail();
        $this->assertSame('17', $s->roll_no);
        $this->assertSame($this->guardian->id, $s->guardian_user_id);

        // Student search by roll, English and Bengali digits.
        foreach (['17', '১৭'] as $q) {
            $this->as($this->principal)->get('/students?q=' . urlencode($q))
                ->assertInertia(fn ($p) => $p->has('students.data', 1)
                    ->where('students.data.0.roll_no', '17'));
        }
        // Treasurer single search box by roll.
        FeeInvoice::create(['madrasa_id' => $this->a->id, 'student_id' => $s->id,
            'title' => 'মাসিক বেতন', 'month' => now()->format('Y-m'), 'amount' => 150000, 'fund' => 'general']);
        $this->as($this->treasurer)->get('/money?search=' . urlencode('১৭'))
            ->assertInertia(fn ($p) => $p->has('invoices', 1)
                ->where('invoices.0.student.roll_no', '17'));
        // Guardian home + dashboard child carry roll.
        $this->as($this->guardian)->get('/guardian')
            ->assertInertia(fn ($p) => $p->where('children.0.roll_no', '17'));
        $this->as($this->guardian)->get('/dashboard')
            ->assertInertia(fn ($p) => $p->where('child.roll_no', '17'));
    }

    public function test_duplicate_admission_and_roll_are_friendly_errors_not_500(): void
    {
        $this->student();
        $this->as($this->principal)->post('/students', [
            'name' => 'দ্বিতীয়', 'admission_no' => 'A-1', 'department' => 'hifz',
        ])->assertStatus(422);
        // Same roll, same class -> rejected. Same roll, other class -> fine.
        $this->as($this->principal)->post('/students', [
            'name' => 'দ্বিতীয়', 'admission_no' => 'A-2', 'roll_no' => '5',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ',
        ])->assertStatus(422);
        $this->as($this->principal)->post('/students', [
            'name' => 'দ্বিতীয়', 'admission_no' => 'A-2', 'roll_no' => '5',
            'department' => 'kitab', 'class_name' => 'মিশকাত',
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_student_update_and_cross_madrasa_guardian_rejected(): void
    {
        $s = $this->student();
        $otherGuardian = User::create(['name' => 'X', 'email' => 'x@test', 'password' => 'password']);
        MadrasaRoles::attach($this->b, $otherGuardian, 'guardian');
        $this->as($this->principal)->post("/students/{$s->id}", [
            'name' => 'আব্দুল্লাহ', 'admission_no' => 'A-1', 'roll_no' => '6',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ',
            'guardian_user_id' => $otherGuardian->id, 'status' => 'active',
        ])->assertStatus(422);
        $this->as($this->principal)->post("/students/{$s->id}", [
            'name' => 'আব্দুল্লাহ হোসেন', 'admission_no' => 'A-1', 'roll_no' => '6',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ',
            'guardian_user_id' => $this->guardian->id, 'status' => 'inactive',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertSame('6', $s->roll_no);
        $this->assertSame('inactive', $s->status);
        $this->assertSame($this->guardian->id, $s->guardian_user_id);
    }

    public function test_staff_phone_saved_for_guardian_search(): void
    {
        $this->as($this->principal)->post('/staff', [
            'name' => 'নতুন গার্জিয়ান', 'email' => 'newg@test', 'phone' => '01812345678',
            'password' => 'password123', 'role' => 'guardian',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('01812345678', User::where('email', 'newg@test')->value('phone'));
    }

    public function test_office_can_post_notice_but_not_global(): void
    {
        $this->as($this->office)->post('/notices', [
            'title' => 'অফিস নোটিশ', 'body' => 'বিস্তারিত', 'audience' => 'all',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('notices', ['title' => 'অফিস নোটিশ', 'madrasa_id' => $this->a->id]);
        $this->as($this->office)->post('/notices', [
            'title' => 'গ্লোবাল', 'body' => 'x', 'audience' => 'all', 'scope' => 'global',
        ])->assertForbidden();
    }

    public function test_disabled_madrasa_falls_back_to_active_one(): void
    {
        MadrasaRoles::attach($this->b, $this->principal, 'madrasa_admin');
        $this->a->update(['status' => 'suspended']);
        // Session points at the suspended madrasa: user lands in active B.
        $this->as($this->principal, $this->a)->get('/dashboard')->assertOk();
        // Only suspended membership: still blocked.
        $only = User::create(['name' => 'Only', 'email' => 'only@test', 'password' => 'password']);
        MadrasaRoles::attach($this->a, $only, 'teacher');
        $this->as($only, $this->a)->get('/dashboard')->assertForbidden();
    }

    public function test_super_admin_cannot_switch_to_nonexistent_madrasa(): void
    {
        $super = User::create(['name' => 'S', 'email' => 's@test', 'password' => 'password',
            'is_super_admin' => true]);
        $this->actingAs($super)->post('/switch-madrasa', ['madrasa_id' => 99999])->assertNotFound();
        $this->actingAs($super)->post('/switch-madrasa', ['madrasa_id' => $this->a->id])->assertRedirect();
    }

    public function test_dashboard_money_uses_bengali_numerals(): void
    {
        $s = $this->student();
        $inv = FeeInvoice::create(['madrasa_id' => $this->a->id, 'student_id' => $s->id,
            'title' => 'মাসিক বেতন', 'month' => now()->format('Y-m'), 'amount' => 150000, 'fund' => 'general']);
        FeePayment::create(['madrasa_id' => $this->a->id, 'fee_invoice_id' => $inv->id,
            'student_id' => $s->id, 'amount' => 150000, 'method' => 'cash',
            'paid_at' => now()->toDateString(), 'receipt_no' => 'R-1',
            'idempotency_key' => 'k1', 'received_by' => $this->treasurer->id]);
        $this->as($this->principal)->get('/dashboard')
            ->assertInertia(fn ($p) => $p->where('stats.collected_month', '৳১,৫০০'));
    }
}
