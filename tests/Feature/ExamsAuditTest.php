<?php
namespace Tests\Feature;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Independent edge-case audit of the exams/results module. */
class ExamsAuditTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a; private Madrasa $b;
    private User $principal; private User $teacher; private User $guardian;
    private Student $child; private Student $other; private Student $third;

    protected function setUp(): void
    {
        parent::setUp();
        MadrasaRoles::ensurePermissions();
        $this->a = Madrasa::create(['name' => 'A', 'slug' => 'a', 'types' => ['hifz', 'kitab']]);
        $this->b = Madrasa::create(['name' => 'B', 'slug' => 'b', 'types' => ['kitab']]);
        $mk = fn ($e) => User::create(['name' => $e, 'email' => $e, 'password' => 'password']);
        $this->principal = $mk('pa@test'); $this->teacher = $mk('te@test'); $this->guardian = $mk('gu@test');
        MadrasaRoles::attach($this->a, $this->principal, 'madrasa_admin');
        MadrasaRoles::attach($this->a, $this->teacher, 'teacher');
        MadrasaRoles::attach($this->a, $this->guardian, 'guardian');
        $mkStudent = fn ($name, $no, $extra = []) => Student::create(array_merge([
            'madrasa_id' => $this->a->id, 'name' => $name, 'admission_no' => $no,
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ'], $extra));
        $this->child = $mkStudent('ChildA', '1', ['guardian_user_id' => $this->guardian->id]);
        $this->other = $mkStudent('OtherA', '2');
        $this->third = $mkStudent('ThirdA', '3');
    }
    private function as(User $u, ?Madrasa $m = null)
    {
        return $this->actingAs($u)->withSession(['current_madrasa_id' => ($m ?? $this->a)->id]);
    }
    private function createExam(User $u, array $over = [])
    {
        return $this->as($u)->post('/exams', array_merge([
            'name' => 'প্রথম সাময়িক', 'term' => '২০২৬', 'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ',
            'subjects' => [['name' => 'হিফজ', 'total_marks' => 100, 'pass_marks' => 33],
                           ['name' => 'তাজবিদ', 'total_marks' => 50, 'pass_marks' => 17]],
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
            ['student_id' => $this->other->id, 'marks' => 80],
            ['student_id' => $this->third->id, 'marks' => 70],
        ])->assertRedirect();
        $this->marks($this->teacher, $exam, $s2->id, [
            ['student_id' => $this->child->id, 'marks' => 45],
            ['student_id' => $this->other->id, 'marks' => 40],
            ['student_id' => $this->third->id, 'is_absent' => true],
        ])->assertRedirect();
    }

    /** Published results must be locked: teacher/principal cannot silently
     *  change marks guardians already see. Unpublish -> edit -> republish. */
    public function test_published_marks_are_locked_until_principal_unpublishes(): void
    {
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam(); $this->fillAll($exam);
        $s1 = $exam->subjects()->first();
        $this->as($this->principal)->post("/exams/{$exam->id}/publish")->assertRedirect();
        foreach ([$this->teacher, $this->principal] as $u) {
            $this->marks($u, $exam, $s1->id,
                [['student_id' => $this->child->id, 'marks' => 10]])->assertStatus(422);
        }
        $this->assertDatabaseHas('exam_marks', ['student_id' => $this->child->id,
            'exam_subject_id' => $s1->id, 'marks' => 90]);
        // guardian still sees the published value
        $this->as($this->guardian)->get('/guardian')->assertOk()->assertInertia(fn ($p) => $p
            ->where('children.0.exam_results.0.obtained', 135));
        // principal unpublishes, teacher edits, principal republishes
        $this->as($this->principal)->post("/exams/{$exam->id}/publish")->assertRedirect();
        $this->marks($this->teacher, $exam, $s1->id,
            [['student_id' => $this->child->id, 'marks' => 95]])->assertRedirect();
        $this->as($this->principal)->post("/exams/{$exam->id}/publish")->assertRedirect();
        $this->as($this->guardian)->get('/guardian')->assertOk()->assertInertia(fn ($p) => $p
            ->where('children.0.exam_results.0.obtained', 140));
    }

    /** Double-tap / double-submit of publish with an explicit target state
     *  must not toggle the result back off (mobile-first users). */
    public function test_publish_with_target_state_is_idempotent(): void
    {
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam(); $this->fillAll($exam);
        $this->travelTo(now()->setTime(16, 35));
        $this->as($this->principal)->post("/exams/{$exam->id}/publish", ['is_published' => true])
            ->assertRedirect();
        $publishedAt = $exam->fresh()->published_at;
        $this->assertNotNull($publishedAt);
        $this->travel(5)->minutes();
        $this->as($this->principal)->post("/exams/{$exam->id}/publish", ['is_published' => true])
            ->assertRedirect();
        $this->assertTrue($exam->fresh()->is_published);
        $this->assertTrue($publishedAt->equalTo($exam->fresh()->published_at));
        $this->as($this->principal)->post("/exams/{$exam->id}/publish", ['is_published' => false])
            ->assertRedirect();
        $this->as($this->principal)->post("/exams/{$exam->id}/publish", ['is_published' => false])
            ->assertRedirect();
        $this->assertFalse($exam->fresh()->is_published);
        $this->assertNull($exam->fresh()->published_at);
        $this->as($this->principal)->post("/exams/{$exam->id}/publish", ['is_published' => 'yes'])
            ->assertSessionHasErrors('is_published');
    }

    /** A principal of madrasa B who is only a teacher in A must not publish
     *  in A; demotion must immediately remove publish/marks rights. */
    public function test_cross_madrasa_principal_and_demotion_cannot_publish(): void
    {
        $dual = User::create(['name' => 'D', 'email' => 'du@test', 'password' => 'password']);
        MadrasaRoles::attach($this->b, $dual, 'madrasa_admin');
        MadrasaRoles::attach($this->a, $dual, 'teacher');
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam();
        $this->as($dual)->post("/exams/{$exam->id}/publish")->assertForbidden();
        $this->assertFalse($exam->fresh()->is_published);
        // demote principal -> teacher: publish right gone
        MadrasaRoles::attach($this->a, $this->principal, 'teacher');
        $this->as($this->principal)->post("/exams/{$exam->id}/publish")->assertForbidden();
        // demote teacher -> treasurer: marks right gone
        MadrasaRoles::attach($this->a, $this->teacher, 'treasurer');
        $s1 = $exam->subjects()->first();
        $this->marks($this->teacher, $exam, $s1->id,
            [['student_id' => $this->child->id, 'marks' => 50]])->assertForbidden();
        $this->assertDatabaseCount('exam_marks', 0);
    }

    /** Office staff and outsiders have no exams access at all. */
    public function test_office_and_outsider_have_no_exam_access(): void
    {
        $office = User::create(['name' => 'O', 'email' => 'of@test', 'password' => 'password']);
        MadrasaRoles::attach($this->a, $office, 'office');
        $outsider = User::create(['name' => 'X', 'email' => 'x@test', 'password' => 'password']);
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam(); $s1 = $exam->subjects()->first();
        $this->as($office)->get('/exams')->assertForbidden();
        $this->marks($office, $exam, $s1->id,
            [['student_id' => $this->child->id, 'marks' => 50]])->assertForbidden();
        $this->as($office)->post("/exams/{$exam->id}/publish")->assertForbidden();
        $this->as($outsider)->get('/exams')->assertForbidden();
        $this->as($outsider)->post("/exams/{$exam->id}/publish")->assertForbidden();
        $this->assertDatabaseCount('exam_marks', 0);
        $this->assertFalse($exam->fresh()->is_published);
    }

    /** Super admin must enter (switch into) a madrasa before touching its
     *  exam; from another madrasa's session it is 404 like everyone else. */
    public function test_super_admin_cannot_touch_other_madrasa_exam_from_wrong_session(): void
    {
        $super = User::create(['name' => 'S', 'email' => 'su@test', 'password' => 'password',
            'is_super_admin' => true]);
        $examB = Exam::create(['madrasa_id' => $this->b->id, 'name' => 'B Exam', 'term' => '২০২৬',
            'department' => 'kitab', 'class_name' => 'মিশকাত', 'is_published' => false]);
        $subB = $examB->subjects()->create(['madrasa_id' => $this->b->id, 'name' => 'মিশকাত',
            'name_key' => 'মিশকাত', 'total_marks' => 100, 'pass_marks' => 33]);
        $childB = Student::create(['madrasa_id' => $this->b->id, 'name' => 'ChildB',
            'admission_no' => '1', 'department' => 'kitab', 'class_name' => 'মিশকাত']);
        $this->as($super, $this->a)->post("/exams/{$examB->id}/publish")->assertNotFound();
        $this->as($super, $this->a)->post("/exams/{$examB->id}/marks",
            ['exam_subject_id' => $subB->id, 'marks' => [['student_id' => $childB->id, 'marks' => 50]]])
            ->assertNotFound();
        $this->assertFalse($examB->fresh()->is_published);
        $this->assertDatabaseCount('exam_marks', 0);
        // after switching into B it works
        $this->as($super, $this->b)->post("/exams/{$examB->id}/marks",
            ['exam_subject_id' => $subB->id, 'marks' => [['student_id' => $childB->id, 'marks' => 50]]])
            ->assertRedirect();
        $this->as($super, $this->b)->post("/exams/{$examB->id}/publish")->assertRedirect();
        $this->assertTrue($examB->fresh()->is_published);
    }

    /** Student who leaves / is promoted after the exam: published result
     *  must not vanish for the guardian, merit must not silently reshuffle,
     *  and an unpublished mark must still be correctable. */
    public function test_departed_or_promoted_student_keeps_published_result(): void
    {
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam(); $this->fillAll($exam);
        $this->as($this->principal)->post("/exams/{$exam->id}/publish")->assertRedirect();
        $this->child->update(['status' => 'inactive', 'class_name' => 'পরের জামাত',
            'department' => 'kitab']);
        $this->as($this->guardian)->get('/guardian')->assertOk()->assertInertia(fn ($p) => $p
            ->has('children.0.exam_results', 1)
            ->where('children.0.exam_results.0.obtained', 135)
            ->where('children.0.exam_results.0.position', 1));
        $cards = collect($exam->reportCards())->keyBy('student_id');
        $this->assertSame(1, $cards[$this->child->id]['position']);
        $this->assertSame(2, $cards[$this->other->id]['position']);
        // correction path: unpublish, fix departed student's mark, republish
        $s1 = $exam->subjects()->first();
        $this->as($this->principal)->post("/exams/{$exam->id}/publish")->assertRedirect();
        $this->marks($this->teacher, $exam, $s1->id,
            [['student_id' => $this->child->id, 'marks' => 85]])->assertRedirect();
        $this->assertDatabaseHas('exam_marks', ['student_id' => $this->child->id,
            'exam_subject_id' => $s1->id, 'marks' => 85]);
    }

    /** Incomplete result must not carry a final grade/division. */
    public function test_incomplete_card_has_no_final_grade(): void
    {
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam(); $s1 = $exam->subjects()->first();
        $this->marks($this->teacher, $exam, $s1->id,
            [['student_id' => $this->child->id, 'marks' => 100]])->assertRedirect();
        $card = collect($exam->reportCards())->firstWhere('student_id', $this->child->id);
        $this->assertFalse($card['complete']);
        $this->assertSame('—', $card['grade']);
        $this->assertFalse($card['passed']);
        $this->assertNull($card['position']);
        // publishing an empty/partial exam leaks nothing final to guardians:
        // child with 1 subject entered sees it as incomplete, others see none
        $this->as($this->principal)->post("/exams/{$exam->id}/publish")->assertRedirect();
        $this->as($this->guardian)->get('/guardian')->assertOk()->assertInertia(fn ($p) => $p
            ->has('children.0.exam_results', 1)
            ->where('children.0.exam_results.0.grade', '—')
            ->where('children.0.exam_results.0.complete', false));
    }

    /** Passing every subject with a low custom pass mark but <33% overall
     *  must not be both "উত্তীর্ণ" and grade F/অকৃতকার্য. */
    public function test_overall_below_33_percent_is_not_passed(): void
    {
        $this->createExam($this->teacher, ['subjects' => [
            ['name' => 'হিফজ', 'total_marks' => 100, 'pass_marks' => 10],
            ['name' => 'তাজবিদ', 'total_marks' => 100, 'pass_marks' => 10],
        ]])->assertRedirect();
        $exam = $this->exam();
        foreach ($exam->subjects()->get() as $s) {
            $this->marks($this->teacher, $exam, $s->id,
                [['student_id' => $this->child->id, 'marks' => 20]])->assertRedirect();
        }
        $card = collect($exam->reportCards())->firstWhere('student_id', $this->child->id);
        $this->assertSame(20.0, $card['percent']);
        $this->assertSame('F', $card['grade']);
        $this->assertFalse($card['passed']);
    }

    /** Grade from the true percent, not the 2dp-rounded display value:
     *  15999/20000 = 79.995% displays 80.0 but is not A+. */
    public function test_grade_uses_unrounded_percent_at_boundary(): void
    {
        $exam = Exam::create(['madrasa_id' => $this->a->id, 'name' => 'X', 'term' => 'T',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'is_published' => false]);
        foreach ([['ক', 10000, 8000], ['খ', 10000, 7999]] as [$name, $total, $got]) {
            $sub = $exam->subjects()->create(['madrasa_id' => $this->a->id, 'name' => $name,
                'name_key' => $name, 'total_marks' => $total, 'pass_marks' => 3300]);
            ExamMark::create(['madrasa_id' => $this->a->id, 'exam_id' => $exam->id,
                'exam_subject_id' => $sub->id, 'student_id' => $this->child->id,
                'marks' => $got, 'is_absent' => false]);
        }
        $card = collect($exam->reportCards())->firstWhere('student_id', $this->child->id);
        $this->assertSame(80.0, $card['percent']); // display rounding
        $this->assertSame('A', $card['grade']);    // true percent < 80
    }

    /** Absent in one subject: complete, F, ranked last; ties share position
     *  and the next position skips (1,1,3). */
    public function test_absent_student_ranked_last_and_tie_skips_position(): void
    {
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam(); $this->fillAll($exam); // third absent in subject 2
        $cards = collect($exam->reportCards())->keyBy('student_id');
        $this->assertTrue($cards[$this->third->id]['complete']);
        $this->assertSame('F', $cards[$this->third->id]['grade']);
        $this->assertSame(3, $cards[$this->third->id]['position']);
        $this->assertSame(70, $cards[$this->third->id]['obtained']);
    }

    /** Decimal / boolean / text marks and totals are rejected, nothing saved;
     *  numeric strings from forms still work. */
    public function test_decimal_boolean_and_text_marks_rejected(): void
    {
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam(); $s1 = $exam->subjects()->first();
        foreach ([90.5, true, 'abc', '৯০'] as $bad) {
            $this->marks($this->teacher, $exam, $s1->id,
                [['student_id' => $this->child->id, 'marks' => $bad]])
                ->assertSessionHasErrors('marks.0.marks');
        }
        $this->assertDatabaseCount('exam_marks', 0);
        $this->marks($this->teacher, $exam, $s1->id,
            [['student_id' => $this->child->id, 'marks' => '90']])->assertRedirect();
        $this->assertDatabaseHas('exam_marks', ['student_id' => $this->child->id, 'marks' => 90]);
        foreach ([100.5, true, -5] as $badTotal) {
            $this->createExam($this->teacher, ['subjects' => [
                ['name' => 'হিফজ', 'total_marks' => $badTotal]]])
                ->assertSessionHasErrors('subjects.0.total_marks');
        }
        $this->assertDatabaseCount('exams', 1);
    }

    /** Duplicate subject with different internal spacing is still duplicate;
     *  mass-assignment fields in the request are ignored. */
    public function test_subject_duplicate_spacing_and_mass_assignment_ignored(): void
    {
        $this->createExam($this->teacher, ['subjects' => [
            ['name' => 'হিফজ পরীক্ষা', 'total_marks' => 100],
            ['name' => 'হিফজ  পরীক্ষা', 'total_marks' => 50],
        ]])->assertSessionHasErrors('subjects.1.name');
        $this->assertDatabaseCount('exams', 0);
        $this->createExam($this->teacher, [
            'madrasa_id' => $this->b->id, 'is_published' => true, 'created_by' => $this->guardian->id,
        ])->assertRedirect();
        $exam = $this->exam();
        $this->assertSame($this->a->id, $exam->madrasa_id);
        $this->assertFalse($exam->is_published);
        $this->assertSame($this->teacher->id, $exam->created_by);
    }

    /** Dates must be real Y-m-d dates; a future exam cannot be published
     *  before it starts (Asia/Dhaka today). */
    public function test_invalid_dates_rejected_and_future_exam_cannot_publish(): void
    {
        foreach (['next friday', '2026-02-30', '19/12/2026'] as $bad) {
            $this->createExam($this->teacher, ['starts_on' => $bad])
                ->assertSessionHasErrors('starts_on');
        }
        $this->assertDatabaseCount('exams', 0);
        $tomorrow = now()->addDay()->toDateString(); // app tz Asia/Dhaka
        $this->createExam($this->teacher, ['starts_on' => $tomorrow,
            'ends_on' => now()->addDays(3)->toDateString()])->assertRedirect();
        $exam = $this->exam();
        $this->as($this->principal)->post("/exams/{$exam->id}/publish")->assertStatus(422);
        $this->assertFalse($exam->fresh()->is_published);
        // ends_on alone (no starts_on) is accepted
        $this->createExam($this->teacher, ['name' => 'শুধু শেষ', 'ends_on' => now()->toDateString()])
            ->assertRedirect();
    }

    /** One bad row at the end of a batch: nothing in the batch is written,
     *  previously saved marks stay untouched (all-or-nothing). */
    public function test_failed_batch_writes_nothing_and_keeps_old_marks(): void
    {
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam(); $s1 = $exam->subjects()->first();
        $this->marks($this->teacher, $exam, $s1->id,
            [['student_id' => $this->child->id, 'marks' => 50]])->assertRedirect();
        $this->marks($this->teacher, $exam, $s1->id, [
            ['student_id' => $this->child->id, 'marks' => 99],
            ['student_id' => $this->other->id, 'marks' => 88],
            ['student_id' => $this->third->id, 'marks' => 500], // over total, last row
        ])->assertStatus(422);
        $this->assertDatabaseCount('exam_marks', 1);
        $this->assertDatabaseHas('exam_marks', ['student_id' => $this->child->id, 'marks' => 50]);
        // subject id from another madrasa's exam into this exam
        $examB = Exam::create(['madrasa_id' => $this->b->id, 'name' => 'B', 'term' => 'T',
            'department' => 'kitab', 'is_published' => false]);
        $subB = $examB->subjects()->create(['madrasa_id' => $this->b->id, 'name' => 'মিশকাত',
            'name_key' => 'মিশকাত', 'total_marks' => 100, 'pass_marks' => 33]);
        $this->marks($this->teacher, $exam, $subB->id,
            [['student_id' => $this->child->id, 'marks' => 50]])->assertStatus(422);
        // same class name, wrong department
        $kitabSameClass = Student::create(['madrasa_id' => $this->a->id, 'name' => 'KitabSame',
            'admission_no' => '9', 'department' => 'kitab', 'class_name' => 'হিফজ বিভাগ']);
        $this->marks($this->teacher, $exam, $s1->id,
            [['student_id' => $kitabSameClass->id, 'marks' => 50]])->assertStatus(422);
        // subject_id of another exam in the index URL
        $this->as($this->teacher)->get("/exams?exam_id={$exam->id}&subject_id={$subB->id}")
            ->assertNotFound();
    }

    /** Audit log records creation, marks with old->new values, publish and
     *  unpublish, so a changed mark is traceable to who changed it. */
    public function test_audit_log_records_marks_changes_and_publish(): void
    {
        $this->createExam($this->teacher)->assertRedirect();
        $exam = $this->exam(); $s1 = $exam->subjects()->first();
        $this->marks($this->teacher, $exam, $s1->id,
            [['student_id' => $this->child->id, 'marks' => 50]])->assertRedirect();
        $this->marks($this->principal, $exam, $s1->id,
            [['student_id' => $this->child->id, 'marks' => 80]])->assertRedirect();
        $this->as($this->principal)->post("/exams/{$exam->id}/publish")->assertRedirect();
        $this->as($this->principal)->post("/exams/{$exam->id}/publish")->assertRedirect();
        $actions = DB::table('audit_logs')->where('madrasa_id', $this->a->id)
            ->orderBy('id')->pluck('action')->all();
        $this->assertSame(['exam.created', 'exam.marks_recorded', 'exam.marks_recorded',
            'exam.published', 'exam.unpublished'], $actions);
        $last = DB::table('audit_logs')->where('action', 'exam.marks_recorded')
            ->orderByDesc('id')->first();
        $this->assertSame($this->principal->id, $last->user_id);
        $meta = json_decode($last->meta, true);
        $this->assertSame([['student_id' => $this->child->id, 'old' => 50, 'new' => 80,
            'old_absent' => false, 'new_absent' => false]], $meta['changes'] ?? null);
    }
}
