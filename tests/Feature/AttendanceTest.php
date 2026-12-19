<?php
namespace Tests\Feature;
use App\Models\AttendanceMark;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a; private Madrasa $b;
    private User $principal; private User $teacher; private User $treasurer; private User $guardian;
    private Student $child; private Student $other; private Student $childB;

    protected function setUp(): void
    {
        parent::setUp();
        MadrasaRoles::ensurePermissions();
        $this->a = Madrasa::create(['name' => 'A', 'slug' => 'a', 'types' => ['hifz']]);
        $this->b = Madrasa::create(['name' => 'B', 'slug' => 'b', 'types' => ['kitab']]);
        $mk = fn ($e) => User::create(['name' => $e, 'email' => $e, 'password' => 'password']);
        $this->principal = $mk('pa@test'); $this->teacher = $mk('te@test');
        $this->treasurer = $mk('tr@test'); $this->guardian = $mk('gu@test');
        MadrasaRoles::attach($this->a, $this->principal, 'madrasa_admin');
        MadrasaRoles::attach($this->a, $this->teacher, 'teacher');
        MadrasaRoles::attach($this->a, $this->treasurer, 'treasurer');
        MadrasaRoles::attach($this->a, $this->guardian, 'guardian');
        $this->child = Student::create(['madrasa_id' => $this->a->id, 'name' => 'ChildA', 'admission_no' => '1',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'guardian_user_id' => $this->guardian->id]);
        $this->other = Student::create(['madrasa_id' => $this->a->id, 'name' => 'OtherA', 'admission_no' => '2',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ']);
        $this->childB = Student::create(['madrasa_id' => $this->b->id, 'name' => 'ChildB', 'admission_no' => '1',
            'department' => 'kitab', 'class_name' => 'মিশকাত']);
    }
    private function as(User $u) { return $this->actingAs($u)->withSession(['current_madrasa_id' => $this->a->id]); }
    private function mark(User $u, array $marks, ?string $date = null)
    {
        return $this->as($u)->post('/attendance', ['date' => $date ?? now()->toDateString(), 'marks' => $marks]);
    }

    public function test_teacher_can_view_and_mark_attendance(): void
    {
        $this->as($this->teacher)->get('/attendance')->assertOk()
            ->assertInertia(fn ($p) => $p->has('students', 2)->where('summary.unmarked', 2));
        $this->mark($this->teacher, [
            ['student_id' => $this->child->id, 'status' => 'present'],
            ['student_id' => $this->other->id, 'status' => 'absent', 'note' => 'অসুস্থ'],
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('attendance_marks', ['student_id' => $this->child->id, 'status' => 'present', 'madrasa_id' => $this->a->id]);
        $this->assertDatabaseHas('attendance_marks', ['student_id' => $this->other->id, 'status' => 'absent', 'note' => 'অসুস্থ']);
        $this->as($this->teacher)->get('/attendance')->assertInertia(fn ($p) => $p
            ->where('summary.present', 1)->where('summary.absent', 1)->where('summary.unmarked', 0));
    }

    public function test_principal_can_mark_and_remark_updates_without_duplicate(): void
    {
        $this->mark($this->principal, [['student_id' => $this->child->id, 'status' => 'late']])->assertRedirect();
        $this->mark($this->principal, [['student_id' => $this->child->id, 'status' => 'present']])->assertRedirect();
        $this->assertSame(1, AttendanceMark::withoutGlobalScope('madrasa')->where('student_id', $this->child->id)->count());
        $this->assertDatabaseHas('attendance_marks', ['student_id' => $this->child->id, 'status' => 'present']);
    }

    public function test_treasurer_cannot_view_or_mark_attendance(): void
    {
        $this->as($this->treasurer)->get('/attendance')->assertForbidden();
        $this->mark($this->treasurer, [['student_id' => $this->child->id, 'status' => 'present']])->assertForbidden();
        $this->assertDatabaseCount('attendance_marks', 0);
    }

    public function test_guardian_cannot_mark_but_sees_own_child_monthly_summary(): void
    {
        $this->travelTo(now()->setDay(15)->setTime(12, 0));
        $month = now()->format('Y-m');
        foreach (['present', 'present', 'absent', 'late'] as $i => $status) {
            $this->mark($this->teacher, [['student_id' => $this->child->id, 'status' => $status]],
                now()->startOfMonth()->addDays($i)->toDateString())->assertRedirect();
        }
        $this->mark($this->teacher, [['student_id' => $this->other->id, 'status' => 'present']])->assertRedirect();

        $this->as($this->guardian)->get('/attendance')->assertForbidden();
        $this->mark($this->guardian, [['student_id' => $this->child->id, 'status' => 'present']])->assertForbidden();

        $this->as($this->guardian)->get('/guardian?month=' . $month)->assertOk()
            ->assertInertia(fn ($p) => $p->has('children', 1)
                ->where('children.0.id', $this->child->id)
                ->where('children.0.attendance_summary.present', 2)
                ->where('children.0.attendance_summary.absent', 1)
                ->where('children.0.attendance_summary.late', 1)
                ->where('children.0.attendance_summary.total', 4)
                ->has('children.0.recent_attendance', 4));
    }

    public function test_madrasa_isolation_in_attendance(): void
    {
        // Index of A never lists B's student.
        $this->as($this->principal)->get('/attendance')->assertOk()
            ->assertInertia(fn ($p) => $p->has('students', 2)
                ->where('students.0.name', 'ChildA')->where('students.1.name', 'OtherA'));
        // Marking B's student from A is rejected, nothing written.
        $this->mark($this->principal, [['student_id' => $this->childB->id, 'status' => 'present']])
            ->assertStatus(422);
        $this->assertDatabaseCount('attendance_marks', 0);
        // Mixed batch with one foreign student writes nothing at all.
        $this->mark($this->teacher, [
            ['student_id' => $this->child->id, 'status' => 'present'],
            ['student_id' => $this->childB->id, 'status' => 'present'],
        ])->assertStatus(422);
        $this->assertDatabaseCount('attendance_marks', 0);
    }

    public function test_class_filter_and_invalid_status(): void
    {
        Student::create(['madrasa_id' => $this->a->id, 'name' => 'NuraniKid', 'admission_no' => '3',
            'department' => 'nurani', 'class_name' => 'নূরানি ১']);
        $this->as($this->teacher)->get('/attendance?department=nurani')->assertOk()
            ->assertInertia(fn ($p) => $p->has('students', 1)->where('students.0.name', 'NuraniKid'));
        $this->mark($this->teacher, [['student_id' => $this->child->id, 'status' => 'holiday']])
            ->assertSessionHasErrors();
        $this->assertDatabaseCount('attendance_marks', 0);
    }
}
