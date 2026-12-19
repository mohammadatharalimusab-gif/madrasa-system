<?php
namespace Tests\Feature;
use App\Models\FeeInvoice;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SecurityBackupTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a; private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        MadrasaRoles::ensurePermissions();
        $this->a = Madrasa::create(['name' => 'A', 'slug' => 'a', 'types' => ['hifz']]);
        $this->principal = User::create(['name' => 'P', 'email' => 'p@test', 'password' => 'password']);
        MadrasaRoles::attach($this->a, $this->principal, 'madrasa_admin');
    }
    private function as(User $u) { return $this->actingAs($u)->withSession(['current_madrasa_id' => $this->a->id]); }

    public function test_security_headers_on_pages(): void
    {
        $this->get('/login')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'same-origin');
        $csp = $this->get('/login')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        // Authenticated pages are never cacheable.
        $this->as($this->principal)->get('/dashboard')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_csrf_token_required_for_posts(): void
    {
        // Laravel test client bypasses CSRF by default; assert the middleware
        // is registered in the web group so real browsers are protected.
        $kernel = app(\Illuminate\Contracts\Http\Kernel::class);
        $ref = new \ReflectionClass($kernel);
        $prop = $ref->getProperty('middlewareGroups'); $prop->setAccessible(true);
        $groups = $prop->getValue($kernel);
        $this->assertContains(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, $groups['web'] ?? []);
    }

    public function test_new_staff_needs_strong_password_existing_role_change_still_works(): void
    {
        $this->as($this->principal)->post('/staff', ['name' => 'T', 'email' => 'new@test',
            'password' => 'short1', 'role' => 'teacher'])->assertSessionHasErrors('password');
        $this->as($this->principal)->post('/staff', ['name' => 'T', 'email' => 'new@test',
            'password' => 'onlyletters', 'role' => 'teacher'])->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'new@test']);
        $this->as($this->principal)->post('/staff', ['name' => 'T', 'email' => 'new@test',
            'password' => 'strongpass123', 'role' => 'teacher'])->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'new@test']);
        // Role change for existing user: password field ignored, not reset.
        $hash = User::where('email', 'new@test')->value('password');
        $this->as($this->principal)->post('/staff', ['name' => 'T', 'email' => 'new@test',
            'password' => 'whatever', 'role' => 'office'])->assertRedirect();
        $this->assertSame($hash, User::where('email', 'new@test')->value('password'));
    }

    public function test_principal_cannot_attach_super_admin_as_staff(): void
    {
        $super = User::create(['name' => 'S', 'email' => 's@test', 'password' => 'password', 'is_super_admin' => true]);
        $this->as($this->principal)->post('/staff', ['name' => 'S', 'email' => 's@test',
            'password' => 'strongpass123', 'role' => 'teacher'])->assertStatus(422);
        $this->assertDatabaseMissing('madrasa_user', ['madrasa_id' => $this->a->id, 'user_id' => $super->id]);
    }

    public function test_login_and_failed_login_are_audited_without_password(): void
    {
        $this->post('/login', ['email' => 'p@test', 'password' => 'wrongpass']);
        $this->post('/login', ['email' => 'p@test', 'password' => 'password'])->assertRedirect('/dashboard');
        $actions = DB::table('audit_logs')->pluck('action')->all();
        $this->assertContains('auth.login_failed', $actions);
        $this->assertContains('auth.login', $actions);
        $meta = DB::table('audit_logs')->pluck('meta')->implode(' ');
        $this->assertStringNotContainsString('wrongpass', $meta);
    }

    public function test_money_page_does_not_n_plus_one(): void
    {
        $month = now()->format('Y-m');
        for ($i = 1; $i <= 30; $i++) {
            $s = Student::create(['madrasa_id' => $this->a->id, 'name' => "S$i",
                'admission_no' => "$i", 'department' => 'hifz', 'class_name' => 'C1']);
            FeeInvoice::create(['madrasa_id' => $this->a->id, 'student_id' => $s->id,
                'title' => 'Fee', 'month' => $month, 'amount' => 100000]);
        }
        DB::enableQueryLog();
        $this->as($this->principal)->get('/money')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        // 30 invoices: with N+1 this was 90+ queries; eager sums keep it small.
        $this->assertLessThan(40, $count, "Money page ran $count queries");
    }

    public function test_due_summary_matches_manual_calc(): void
    {
        $month = now()->format('Y-m');
        foreach ([[100000, 0, 100000], [100000, 20000, 30000], [50000, 50000, 0]] as $i => [$amt, $disc, $paid]) {
            $s = Student::create(['madrasa_id' => $this->a->id, 'name' => "S$i",
                'admission_no' => "x$i", 'department' => 'hifz', 'class_name' => 'C1']);
            $inv = FeeInvoice::create(['madrasa_id' => $this->a->id, 'student_id' => $s->id,
                'title' => 'Fee', 'month' => $month, 'amount' => $amt, 'discount_amount' => $disc]);
            if ($paid) DB::table('fee_payments')->insert([
                'madrasa_id' => $this->a->id, 'fee_invoice_id' => $inv->id, 'student_id' => $s->id,
                'amount' => $paid, 'method' => 'cash', 'paid_at' => now()->toDateString(),
                'receipt_no' => "R$i", 'idempotency_key' => "k$i",
                'created_at' => now(), 'updated_at' => now()]);
        }
        app()->instance('current_madrasa_id', $this->a->id);
        $summary = FeeInvoice::dueSummary();
        $this->assertSame(50000, $summary['due_total']); // 0 + (100000-20000-30000) + 0
        $this->assertSame(1, $summary['defaulters']);
    }

    public function test_backup_and_restore_sqlite_with_checksum(): void
    {
        // Subprocess against a temp file DB: switching the in-process
        // connection would leak into other tests (RefreshDatabase).
        $tmp = tempnam(sys_get_temp_dir(), 'madrasa-test-') . '.sqlite';
        touch($tmp);
        $php = PHP_BINARY;
        $run = function (string $cmd) use ($php, $tmp) {
            $full = 'DB_DATABASE=' . escapeshellarg($tmp) . ' ' . escapeshellarg($php)
                . ' artisan ' . $cmd . ' 2>&1';
            exec('cd ' . escapeshellarg(base_path()) . ' && ' . $full, $out, $code);
            return [$code, implode("\n", $out)];
        };
        [$code, $out] = $run('migrate:fresh --force');
        $this->assertSame(0, $code, $out);
        $pdo = new \PDO('sqlite:' . $tmp);
        $pdo->exec("INSERT INTO madrasas (name, slug, types, status, created_at, updated_at)
            VALUES ('BackupCheck','bc','[\"hifz\"]','active',datetime('now'),datetime('now'))");
        $pdo = null;

        [$code, $out] = $run('madrasa:backup');
        $this->assertSame(0, $code, $out);
        $this->assertMatchesRegularExpression('/Backup: (\S+\.sqlite)/', $out);
        preg_match('/Backup: (\S+\.sqlite)/', $out, $m);
        $file = $m[1];
        $this->assertFileExists("$file.json");

        $pdo = new \PDO('sqlite:' . $tmp);
        $pdo->exec('DELETE FROM madrasas'); $pdo = null;
        [$code, $out] = $run('madrasa:restore ' . escapeshellarg($file) . ' --force');
        $this->assertSame(0, $code, $out);
        $pdo = new \PDO('sqlite:' . $tmp);
        $this->assertSame('BackupCheck', $pdo->query('SELECT name FROM madrasas')->fetchColumn());
        $pdo = null;

        // Corrupted backup must be refused by checksum.
        file_put_contents($file, 'corrupted', FILE_APPEND);
        [$code, $out] = $run('madrasa:restore ' . escapeshellarg($file) . ' --force');
        $this->assertSame(1, $code, $out);
        $this->assertStringContainsString('Checksum mismatch', $out);
        @unlink($tmp); @unlink($file); @unlink("$file.json");
    }

    public function test_students_pagination_and_search(): void
    {
        for ($i = 1; $i <= 105; $i++) {
            Student::create(['madrasa_id' => $this->a->id, 'name' => "Student $i",
                'admission_no' => "A$i", 'department' => 'hifz', 'class_name' => 'C1']);
        }
        $this->as($this->principal)->get('/students')
            ->assertInertia(fn ($p) => $p->has('students.data', 100)->where('students.total', 105));
        $this->as($this->principal)->get('/students?q=A105')
            ->assertInertia(fn ($p) => $p->has('students.data', 1)
                ->where('students.data.0.admission_no', 'A105'));
    }
}
