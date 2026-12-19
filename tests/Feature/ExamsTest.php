<?php
namespace Tests\Feature;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamsTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a; private Madrasa $b;
    private User $principal; private User $teacher; private User $treasurer; private User $guardian;
    private Student $child; private Student $other; private Student $third; private Student $kitab;
    private Student $inactive; private Student $childB;

    protected function setUp(): void
    {
        parent::setUp();
        MadrasaRoles::ensurePermissions();
        $this->a = Madrasa::create(['name' => 'A', 'slug' => 'a', 'types' => ['hifz', 'kitab']]);
        $this->b = Madrasa::create(['name' => 'B', 'slug' => 'b', 'types' => ['kitab']]);
        $mk = fn ($e) => User::create(['name' => $e, 'email' => $e, 'password' => 'password']);
        $this->principal = $mk('pa@test'); $this->teacher = $mk('te@test');
        $this->treasurer = $mk('tr@test'); $this->guardian = $mk('gu@test');
        MadrasaRoles::attach($this->a, $this->principal, 'madrasa_admin');
        MadrasaRoles::attach($this->a, $this->teacher, 'teacher');
        MadrasaRoles::attach($this->a, $this->treasurer, 'treasurer');
        MadrasaRoles::attach($this->a, $this->guardian, 'guardian');
        $mkStudent = fn ($m, $name, $no, $dept, $class, $extra = []) => Student::create(array_merge([
            'madrasa_id' => $m->id, 'name' => $name, 'admission_no' => $no,
            'department' => $dept, 'class_name' => $class], $extra));
        $this->child = $mkStudent($this->a, 'ChildA', '1', 'hifz', 'হিফজ বিভাগ', ['guardian_user_id' => $this->guardian->id]);
        $this->other = $mkStudent($this->a, 'OtherA', '2', 'hifz', 'হিফজ বিভাগ');
        $this->third = $mkStudent($this->a, 'ThirdA', '3', 'hifz', 'হিফজ বিভাগ');
        $this->kitab = $mkStudent($this->a, 'KitabA', '4', 'kitab', 'মিশকাত');
        $this->inactive = $mkStudent($this->a, 'LeftA', '5', 'hifz', 'হিফজ বিভাগ', ['status' => 'inactive']);
        $this->childB = $mkStudent($this->b, 'ChildB', '1', 'kitab', 'মিশকাত');
    }
    private function as(User $u) { return $this->actingAs($u)->withSession(['current_madrasa_id' => $this->a->id]); }
    private function createExam(User $u, array $over = [])
    {
        return $this->as($u)->post('/exams', array_merge([
            'name' => 'প্রথম সাময়িক', 'term' => '২০২৬', 'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ',
            'subjects' => [
                ['name' => 'হিফজ', 'total_marks' => 100, 'pass_marks' => 33],
                ['name' => 'তাজবিদ', 'total_marks' => 50],
            ],
        ], $over));
    }
    private function exam(): Exam { return Exam::withoutGlobalScope('madrasa')->latest('id')->firstOrFail(); }
    private function marks(User $u, Exam $exam, int $subjectId, array $rows)
    {
        return $this->as($u)->post("/exams/{$exam->id}/marks",
            ['exam_subject_id' => $subjectId, 'marks' => $rows]);
    }
    private function fillAll(Exam $exam): void
    {
        [$s1, $s2] = $exam->subjects()->get()->all();
        $this->marks($this->teacher, $exam, $s1->id, [
            ['student_id' => $this->child->id, 'marks' => 90],
            ['student_id' => $this->other->id, 'marks' => 90],
            ['student_id' => $this->third->id, 'marks' => 20],
        ])->assertRedirect();
        $this->marks($this->teacher, $exam, $s2->id, [
            ['student_id' => $this->child->id, 'marks' => 45],
            ['student_id' => $this->other->id, 'marks' => 45],
            ['student_id' => $this->third->id, 'marks' => 40],
        ])->assertRedirect();
    }

    public function test_teacher_creates_exam_with_subjects_default_pass_and_unpublished(): void
    {
        $this->createExam($this->teacher)->assertRedirect()->assertSessionHas('success');
        $exam = $this->exam();
        $this->assertFalse($exam->is_published);
        $this->assertSame($this->a->id, $exam->madrasa_id);
        $subjects = $exam->subjects()->get();
        $this->assertSame([100, 50], $subjects->pluck('total_marks')->all());
        $this->assertSame(33, $subjects[0]->pass_marks);
        $this->assertSame(17, $subjects[1]->pass_marks); // ceil(50*33%)
        $this->as($this->teacher)->get('/exams')->assertOk()->assertInertia(fn ($p) => $p
            ->has('exams', 1)->where('detail.exam.name', 'প্রথম সাময়িক')
            ->has('detail.students', 3)); // inactive + kitab excluded
    }

    public function test_exam_validation_duplicate_subject_pass_over_total_bad_dates(): void
    {
        $this->createExam($this->teacher, ['subjects' => [
            ['name' => 'হিফজ', 'total_marks' => 100], ['name' => ' হিফজ ', 'total_marks' => 50],
        ]])->assertSessionHasErrors('subjects.1.name');
        $this->createExam($this->teacher, ['subjects' => [
            ['name' => 'হিফজ', 'total_marks' => 50, 'pass_marks' => 60],
        ]])->assertSessionHasErrors('subjects.0.pass_marks');
        $this->createExam($this->teacher, ['subjects' => [
            ['name' => 'হিফজ', 'total_marks' => 0],
        ]])->assertSessionHasErrors('subjects.0.total_marks');
        $this->createExam($this->teacher, ['subjects' => []])->assertSessionHasErrors('subjects');
        $this->createExam($this->teacher, ['starts_on' => '2026-12-10', 'ends_on' => '2026-12-01'])
            ->assertSessionHasErrors('ends_on');
        $this->assertDatabaseCount('exams', 0);
    }

    public function test_marks_entry_grade_division_merit_tie_and_fail(): void
    {
        $this->createExam($this->principal)->assertRedirect();
        $exam = $this->exam();
        $this->fillAll($exam);
        $cards = collect($exam->reportCards())->keyBy('student_id');
        // child & other: 135/150 = 90% A+ মুমতাজ, tied position 1
        foreach ([$this->child->id, $this->other->id] as $id) {
            $this->assertSame(135, $cards[$id]['obtained']);
            $this->assertSame(90.0, $cards[$id]['percent']);
            $this->assertSame('A+', $cards[$id]['grade']);
            $this->assertSame('মুমতাজ', $cards[$id]['division']);
            $this->assertSame(1, $cards[$id]['position']);
            $this->assertTrue($cards[$id]['passed']);
        }
        // third: 60/150=40% but failed হিফজ (20<33) => F অকৃতকার্য, position 3
        $this->assertSame('F', $cards[$this->third->id]['grade']);
        $this->assertSame('অকৃতকার্য', $cards[$this->third->id]['division']);
        $this->assertFalse($cards[$this->third->id]['passed']);
        $this->assertSame(3, $cards[$this->third->id]['position']);
        $this->assertCount(3, $exam->meritList());
        $this->as($this->teacher)->get('/exams')->assertOk()->assertInertia(fn ($p) => $p
            ->has('detail.merit', 3)->where('detail.merit.0.position', 1)
            ->where('detail.merit.2.grade', 'F'));
    }

    public function test_marks_edge_cases_reject_whole_batch_and_write_nothing(): void
    {
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam();
        $s1 = $exam->subjects()->first();
        $bad = [
            [['student_id' => $this->child->id, 'marks' => 101]],           // over total
            [['student_id' => $this->child->id, 'marks' => -1]],            // negative
            [['student_id' => $this->child->id]],                           // no marks, not absent
            [['student_id' => $this->childB->id, 'marks' => 50]],           // other madrasa
            [['student_id' => $this->inactive->id, 'marks' => 50]],         // inactive
            [['student_id' => $this->kitab->id, 'marks' => 50]],            // wrong department/class
            [['student_id' => 99999, 'marks' => 50]],                       // nonexistent
            [['student_id' => $this->child->id, 'marks' => 50],
             ['student_id' => $this->child->id, 'marks' => 60]],            // duplicate in batch
            [['student_id' => $this->child->id, 'marks' => 50],
             ['student_id' => $this->childB->id, 'marks' => 50]],           // mixed batch
        ];
        foreach ($bad as $rows) {
            $this->marks($this->teacher, $exam, $s1->id, $rows)->assertStatus(422);
            $this->assertDatabaseCount('exam_marks', 0);
        }
        // subject of another exam
        $this->createExam($this->teacher, ['name' => 'দ্বিতীয়'])->assertRedirect();
        $otherSubject = $this->exam()->subjects()->first();
        $this->marks($this->teacher, $exam, $otherSubject->id,
            [['student_id' => $this->child->id, 'marks' => 50]])->assertStatus(422);
        $this->assertDatabaseCount('exam_marks', 0);
        // boundary marks 0 and full are fine
        $this->marks($this->teacher, $exam, $s1->id, [
            ['student_id' => $this->child->id, 'marks' => 0],
            ['student_id' => $this->other->id, 'marks' => 100],
        ])->assertRedirect();
        $this->assertDatabaseCount('exam_marks', 2);
    }

    public function test_duplicate_marks_update_not_duplicate_and_absent(): void
    {
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam();
        $s1 = $exam->subjects()->first();
        $this->marks($this->teacher, $exam, $s1->id,
            [['student_id' => $this->child->id, 'marks' => 50]])->assertRedirect();
        $this->marks($this->principal, $exam, $s1->id,
            [['student_id' => $this->child->id, 'marks' => 80]])->assertRedirect();
        $this->assertSame(1, ExamMark::withoutGlobalScope('madrasa')->count());
        $this->assertDatabaseHas('exam_marks', ['student_id' => $this->child->id, 'marks' => 80,
            'madrasa_id' => $this->a->id]);
        // absent clears marks and counts as fail
        $this->marks($this->teacher, $exam, $s1->id,
            [['student_id' => $this->child->id, 'is_absent' => true, 'marks' => 80]])->assertRedirect();
        $this->assertDatabaseHas('exam_marks', ['student_id' => $this->child->id,
            'marks' => null, 'is_absent' => true]);
        $card = collect($exam->reportCards())->firstWhere('student_id', $this->child->id);
        $this->assertSame(0, $card['obtained']);
        $this->assertFalse($card['subjects'][0]['passed']);
    }

    public function test_treasurer_and_guardian_cannot_access_exams_page(): void
    {
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam();
        $s1 = $exam->subjects()->first();
        foreach ([$this->treasurer, $this->guardian] as $u) {
            $this->as($u)->get('/exams')->assertForbidden();
            $this->createExam($u)->assertForbidden();
            $this->marks($u, $exam, $s1->id,
                [['student_id' => $this->child->id, 'marks' => 50]])->assertForbidden();
            $this->as($u)->post("/exams/{$exam->id}/publish")->assertForbidden();
        }
        $this->assertDatabaseCount('exam_marks', 0);
        $this->assertFalse($exam->fresh()->is_published);
    }

    public function test_publish_unpublish_controls_guardian_visibility_teacher_cannot_publish(): void
    {
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam();
        $this->fillAll($exam);
        // unpublished: guardian sees nothing
        $this->as($this->guardian)->get('/guardian')->assertOk()->assertInertia(fn ($p) => $p
            ->has('children', 1)->has('children.0.exam_results', 0));
        $this->as($this->guardian)->get("/students/{$this->child->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->has('examResults', 0));
        // teacher cannot publish
        $this->as($this->teacher)->post("/exams/{$exam->id}/publish")->assertForbidden();
        $this->assertFalse($exam->fresh()->is_published);
        // principal publishes: guardian sees own child only, with grade/position
        $this->as($this->principal)->post("/exams/{$exam->id}/publish")
            ->assertRedirect()->assertSessionHas('success');
        $this->assertTrue($exam->fresh()->is_published);
        $this->as($this->guardian)->get('/guardian')->assertOk()->assertInertia(fn ($p) => $p
            ->has('children.0.exam_results', 1)
            ->where('children.0.exam_results.0.obtained', 135)
            ->where('children.0.exam_results.0.grade', 'A+')
            ->where('children.0.exam_results.0.position', 1)
            ->where('children.0.exam_results.0.student_id', $this->child->id));
        // guardian cannot open another student's page
        $this->as($this->guardian)->get("/students/{$this->other->id}")->assertNotFound();
        $this->as($this->guardian)->get("/students/{$this->childB->id}")->assertNotFound();
        // unpublish hides again
        $this->as($this->principal)->post("/exams/{$exam->id}/publish")->assertRedirect();
        $this->assertFalse($exam->fresh()->is_published);
        $this->as($this->guardian)->get('/guardian')->assertOk()
            ->assertInertia(fn ($p) => $p->has('children.0.exam_results', 0));
        // staff still see unpublished result on student page
        $this->as($this->teacher)->get("/students/{$this->child->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->has('examResults', 1)
                ->where('examResults.0.is_published', false));
    }

    public function test_other_madrasa_exam_isolation(): void
    {
        // Exam in B, created directly
        $examB = Exam::create(['madrasa_id' => $this->b->id, 'name' => 'B Exam', 'term' => '২০২৬',
            'department' => 'kitab', 'class_name' => 'মিশকাত', 'is_published' => true]);
        $subB = $examB->subjects()->create(['madrasa_id' => $this->b->id, 'name' => 'মিশকাত',
            'name_key' => 'মিশকাত', 'total_marks' => 100, 'pass_marks' => 33]);
        $this->createExam($this->teacher)->assertRedirect();
        // list shows only A's exam; asking for B's exam 404
        $this->as($this->teacher)->get('/exams')->assertOk()
            ->assertInertia(fn ($p) => $p->has('exams', 1)->where('exams.0.name', 'প্রথম সাময়িক'));
        $this->as($this->teacher)->get("/exams?exam_id={$examB->id}")->assertNotFound();
        // marks/publish on B's exam 404, nothing written
        $this->marks($this->teacher, $examB, $subB->id,
            [['student_id' => $this->childB->id, 'marks' => 50]])->assertNotFound();
        $this->as($this->principal)->post("/exams/{$examB->id}/publish")->assertNotFound();
        $this->assertDatabaseCount('exam_marks', 0);
        $this->assertTrue($examB->fresh()->is_published);
    }

    public function test_incomplete_result_has_no_position_and_grade_boundaries(): void
    {
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam();
        $s1 = $exam->subjects()->first();
        $this->marks($this->teacher, $exam, $s1->id,
            [['student_id' => $this->child->id, 'marks' => 100]])->assertRedirect();
        $card = collect($exam->reportCards())->firstWhere('student_id', $this->child->id);
        $this->assertFalse($card['complete']);
        $this->assertNull($card['position']);
        $this->assertCount(0, $exam->meritList());
        foreach ([[80, 'A+', 'মুমতাজ'], [79.9, 'A', 'জায়্যিদ জিদ্দান'], [70, 'A', 'জায়্যিদ জিদ্দান'],
                  [60, 'A-', 'জায়্যিদ'], [50, 'B', 'মাকবুল'], [40, 'C', 'মাকবুল'],
                  [33, 'D', 'মাকবুল'], [32.9, 'F', 'অকৃতকার্য']] as [$pct, $grade, $div]) {
            $this->assertSame(['grade' => $grade, 'division' => $div], Exam::gradeFor($pct), "percent $pct");
        }
    }
}
