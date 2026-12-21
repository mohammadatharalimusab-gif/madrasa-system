<?php
namespace Tests\Feature;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\StudyEntry;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgressTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a; private Madrasa $b;
    private User $principal; private User $teacher; private User $treasurer; private User $guardian;
    private Student $child; private Student $other; private Student $kitab; private Student $childB; private Student $inactive;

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
        $this->child = Student::create(['madrasa_id' => $this->a->id, 'name' => 'ChildA', 'admission_no' => '1',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'guardian_user_id' => $this->guardian->id]);
        $this->other = Student::create(['madrasa_id' => $this->a->id, 'name' => 'OtherA', 'admission_no' => '2',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ']);
        $this->kitab = Student::create(['madrasa_id' => $this->a->id, 'name' => 'KitabA', 'admission_no' => '3',
            'department' => 'kitab', 'class_name' => 'মিশকাত']);
        $this->inactive = Student::create(['madrasa_id' => $this->a->id, 'name' => 'LeftA', 'admission_no' => '4',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'status' => 'inactive']);
        $this->childB = Student::create(['madrasa_id' => $this->b->id, 'name' => 'ChildB', 'admission_no' => '1',
            'department' => 'kitab', 'class_name' => 'মিশকাত']);
    }
    private function as(User $u) { return $this->actingAs($u)->withSession(['current_madrasa_id' => $this->a->id]); }
    private function entry(User $u, array $over = [])
    {
        return $this->as($u)->post('/progress', array_merge([
            'student_id' => $this->child->id, 'date' => now()->toDateString(), 'type' => 'sabak',
            'para' => 5, 'page_from' => 82, 'page_to' => 83, 'ayah_from' => 1, 'ayah_to' => 20,
            'quality' => 'good', 'mistakes' => 2,
        ], $over));
    }

    public function test_teacher_records_sabak_sabqi_amukhta_and_sees_list(): void
    {
        $this->entry($this->teacher)->assertRedirect()->assertSessionHas('success');
        $this->entry($this->teacher, ['type' => 'sabqi', 'para' => 4, 'quality' => 'excellent', 'mistakes' => 0])->assertRedirect();
        $this->entry($this->teacher, ['type' => 'amukhta', 'para' => 1, 'quality' => 'weak', 'mistakes' => 5])->assertRedirect();
        $this->assertDatabaseCount('study_entries', 3);
        $this->as($this->teacher)->get('/progress')->assertOk()->assertInertia(fn ($p) => $p
            ->has('students', 3) // inactive excluded
            ->where('summary.entered', 1)->where('summary.remaining', 2)
            ->where('students.0.entries.0.type', 'sabak')
            ->where('students.0.entries.0.range', 'পারা ৫ · পৃষ্ঠা ৮২–৮৩ · আয়াত ১–২০'));
    }

    public function test_principal_can_record_and_same_day_same_type_updates_not_duplicates(): void
    {
        $this->entry($this->principal, ['quality' => 'weak', 'mistakes' => 9])->assertRedirect();
        $this->entry($this->principal, ['quality' => 'excellent', 'mistakes' => 0, 'para' => 6])->assertRedirect();
        $this->assertSame(1, StudyEntry::withoutGlobalScope('madrasa')->count());
        $this->assertDatabaseHas('study_entries', ['student_id' => $this->child->id, 'type' => 'sabak',
            'para' => 6, 'quality' => 'excellent', 'mistakes' => 0, 'madrasa_id' => $this->a->id]);
    }

    public function test_kitab_subject_progress_and_multiple_subjects_same_day(): void
    {
        $base = ['student_id' => $this->kitab->id, 'type' => 'subject', 'para' => null,
            'page_from' => null, 'page_to' => null, 'ayah_from' => null, 'ayah_to' => null];
        $this->entry($this->teacher, $base + ['subject' => 'মিশকাত', 'lesson' => 'কিতাবুল ঈমান'])->assertRedirect();
        $this->entry($this->teacher, $base + ['subject' => 'হেদায়া', 'lesson' => 'কিতাবুত তাহারাত'])->assertRedirect();
        // same subject again same day (different case/spacing) updates
        $this->entry($this->teacher, $base + ['subject' => 'মিশকাত', 'lesson' => 'কিতাবুল ইলম', 'quality' => 'excellent'])->assertRedirect();
        $this->assertSame(2, StudyEntry::withoutGlobalScope('madrasa')->where('student_id', $this->kitab->id)->count());
        $this->assertDatabaseHas('study_entries', ['subject' => 'মিশকাত', 'lesson' => 'কিতাবুল ইলম', 'quality' => 'excellent']);
    }

    public function test_treasurer_and_guardian_cannot_view_or_record_progress(): void
    {
        foreach ([$this->treasurer, $this->guardian] as $u) {
            $this->as($u)->get('/progress')->assertForbidden();
            $this->entry($u)->assertForbidden();
        }
        $this->assertDatabaseCount('study_entries', 0);
    }

    public function test_invalid_para_page_ayah_and_ranges_rejected(): void
    {
        foreach ([
            ['para' => 0], ['para' => 31], ['para' => null],
            ['page_from' => 0], ['page_from' => 605], ['page_to' => 605],
            ['page_from' => 90, 'page_to' => 89],
            ['page_from' => null, 'page_to' => 90],
            ['ayah_from' => 0], ['ayah_from' => 287], ['ayah_to' => 287],
            ['ayah_from' => 50, 'ayah_to' => 49],
            ['ayah_from' => null, 'ayah_to' => 10],
            ['quality' => 'perfect'], ['type' => 'revision'],
            ['mistakes' => -1], ['mistakes' => 1000],
            ['subject' => 'মিশকাত'], // subject name on sabak
        ] as $bad) {
            $this->entry($this->teacher, $bad)->assertSessionHasErrors();
        }
        // subject type: missing subject, or para mixed in
        $this->entry($this->teacher, ['type' => 'subject', 'para' => null, 'page_from' => null,
            'page_to' => null, 'ayah_from' => null, 'ayah_to' => null])->assertSessionHasErrors('subject');
        $this->entry($this->teacher, ['type' => 'subject', 'subject' => 'মিশকাত'])->assertSessionHasErrors('para');
        $this->assertDatabaseCount('study_entries', 0);
    }

    public function test_future_date_other_madrasa_and_inactive_rejected(): void
    {
        $this->entry($this->teacher, ['date' => now()->addDay()->toDateString()])->assertSessionHasErrors('date');
        $this->entry($this->teacher, ['student_id' => $this->childB->id])->assertStatus(422);
        $this->entry($this->teacher, ['student_id' => $this->inactive->id])->assertStatus(422);
        $this->entry($this->teacher, ['student_id' => 999999])->assertStatus(422);
        $this->assertDatabaseCount('study_entries', 0);
        // list never shows other madrasa / inactive students
        $this->as($this->teacher)->get('/progress')->assertInertia(fn ($p) => $p->has('students', 3)
            ->where('students.0.name', 'ChildA'));
    }

    public function test_guardian_sees_only_own_child_progress_and_summary(): void
    {
        $this->travelTo(now()->setDay(15)->setTime(12, 0));
        foreach ([1, 2, 3] as $d) {
            $this->entry($this->teacher, ['date' => now()->startOfMonth()->addDays($d)->toDateString(),
                'para' => 4 + $d, 'mistakes' => $d])->assertRedirect();
        }
        $this->entry($this->teacher, ['student_id' => $this->other->id, 'para' => 30])->assertRedirect();

        $this->as($this->guardian)->get('/guardian')->assertOk()->assertInertia(fn ($p) => $p
            ->has('children', 1)
            ->where('children.0.id', $this->child->id)
            ->where('children.0.progress_summary.current_para', 7)
            ->where('children.0.progress_summary.month_entries', 3)
            ->where('children.0.progress_summary.month_mistakes', 6)
            ->has('children.0.recent_progress', 3));
        // other child page is 404 for guardian, own child page shows progress
        $this->as($this->guardian)->get('/students/' . $this->other->id)->assertNotFound();
        $this->as($this->guardian)->get('/students/' . $this->child->id)->assertOk()
            ->assertInertia(fn ($p) => $p->where('progressSummary.current_para', 7)->has('recentProgress', 3));
        // other madrasa child page also 404
        $this->as($this->guardian)->get('/students/' . $this->childB->id)->assertNotFound();
    }

    public function test_class_filter_and_audit_log(): void
    {
        $this->entry($this->teacher)->assertRedirect();
        $this->as($this->teacher)->get('/progress?department=kitab')->assertInertia(fn ($p) => $p
            ->has('students', 1)->where('students.0.name', 'KitabA'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'progress.recorded', 'madrasa_id' => $this->a->id]);
    }
}
