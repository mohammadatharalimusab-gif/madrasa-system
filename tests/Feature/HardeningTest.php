<?php
namespace Tests\Feature;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Edge cases Musab asked to be caught in testing, not after delivery. */
class HardeningTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a;
    private User $principal; private User $teacher; private User $guardian;
    private Student $child;

    protected function setUp(): void
    {
        parent::setUp();
        MadrasaRoles::ensurePermissions();
        $this->a = Madrasa::create(['name' => 'A', 'slug' => 'a', 'types' => ['hifz']]);
        $mk = fn ($e) => User::create(['name' => $e, 'email' => $e, 'password' => 'password']);
        $this->principal = $mk('pa@test'); $this->teacher = $mk('te@test'); $this->guardian = $mk('gu@test');
        MadrasaRoles::attach($this->a, $this->principal, 'madrasa_admin');
        MadrasaRoles::attach($this->a, $this->teacher, 'teacher');
        MadrasaRoles::attach($this->a, $this->guardian, 'guardian');
        $this->child = Student::create(['madrasa_id' => $this->a->id, 'name' => 'ChildA', 'admission_no' => '1',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'guardian_user_id' => $this->guardian->id]);
    }
    private function as(User $u) { return $this->actingAs($u)->withSession(['current_madrasa_id' => $this->a->id]); }

    public function test_future_attendance_is_rejected(): void
    {
        $this->as($this->teacher)->post('/attendance', [
            'date' => now()->addDay()->toDateString(),
            'marks' => [['student_id' => $this->child->id, 'status' => 'present']],
        ])->assertSessionHasErrors('date');
        $this->assertDatabaseCount('attendance_marks', 0);
    }

    public function test_inactive_student_cannot_be_marked(): void
    {
        $left = Student::create(['madrasa_id' => $this->a->id, 'name' => 'Left', 'admission_no' => '9',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'status' => 'inactive']);
        $this->as($this->teacher)->post('/attendance', [
            'date' => now()->toDateString(),
            'marks' => [['student_id' => $left->id, 'status' => 'present']],
        ])->assertStatus(422);
        $this->assertDatabaseCount('attendance_marks', 0);
    }

    public function test_duplicate_student_in_one_batch_is_rejected(): void
    {
        $this->as($this->teacher)->post('/attendance', [
            'date' => now()->toDateString(),
            'marks' => [
                ['student_id' => $this->child->id, 'status' => 'present'],
                ['student_id' => $this->child->id, 'status' => 'absent'],
            ],
        ])->assertSessionHasErrors();
        $this->assertDatabaseCount('attendance_marks', 0);
    }

    public function test_suspended_madrasa_blocks_all_its_users(): void
    {
        $this->a->update(['status' => 'suspended']);
        $this->as($this->principal)->get('/dashboard')->assertForbidden();
        $this->as($this->teacher)->get('/attendance')->assertForbidden();
        $this->as($this->guardian)->get('/guardian')->assertForbidden();
    }

    public function test_login_is_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'pa@test', 'password' => 'wrong'])->assertSessionHasErrors();
        }
        $this->post('/login', ['email' => 'pa@test', 'password' => 'wrong'])->assertStatus(429);
    }
}
