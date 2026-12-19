<?php
namespace Tests\Feature;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenancyIsolationTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a; private Madrasa $b;
    private User $principalA; private User $treasurer; private User $guardian;
    private Student $studentA; private Student $studentB;

    protected function setUp(): void
    {
        parent::setUp();
        MadrasaRoles::ensurePermissions();
        $this->a = Madrasa::create(['name' => 'A', 'slug' => 'a', 'types' => ['hifz']]);
        $this->b = Madrasa::create(['name' => 'B', 'slug' => 'b', 'types' => ['kitab']]);
        $mk = fn ($e) => User::create(['name' => $e, 'email' => $e, 'password' => 'password']);
        $this->principalA = $mk('pa@test'); $this->treasurer = $mk('tr@test'); $this->guardian = $mk('gu@test');
        MadrasaRoles::attach($this->a, $this->principalA, 'madrasa_admin');
        MadrasaRoles::attach($this->a, $this->treasurer, 'treasurer');
        MadrasaRoles::attach($this->a, $this->guardian, 'guardian');
        $this->studentA = Student::create(['madrasa_id' => $this->a->id, 'name' => 'ChildA', 'admission_no' => '1', 'guardian_user_id' => $this->guardian->id]);
        $this->studentB = Student::create(['madrasa_id' => $this->b->id, 'name' => 'ChildB', 'admission_no' => '1']);
    }
    private function as(User $u) { return $this->actingAs($u)->withSession(['current_madrasa_id' => $this->a->id]); }

    public function test_madrasa_a_cannot_see_madrasa_b_students(): void
    {
        $this->as($this->principalA)->get('/students')
            ->assertOk()->assertInertia(fn ($p) => $p->has('students.data', 1)
                ->where('students.data.0.name', 'ChildA'));
    }
    public function test_direct_id_of_other_madrasa_student_is_404(): void
    {
        $this->as($this->principalA)->get('/students/' . $this->studentB->id)->assertNotFound();
    }
    public function test_created_student_belongs_to_current_madrasa(): void
    {
        $this->as($this->principalA)->post('/students', [
            'name' => 'New', 'admission_no' => '99', 'department' => 'hifz', 'madrasa_id' => $this->b->id,
        ])->assertRedirect();
        $this->assertDatabaseHas('students', ['name' => 'New', 'madrasa_id' => $this->a->id]);
    }
    public function test_treasurer_money_only(): void
    {
        $this->as($this->treasurer)->get('/money')->assertOk();
        $this->as($this->treasurer)->get('/students')->assertForbidden();
        $this->as($this->treasurer)->get('/staff')->assertForbidden();
    }
    public function test_guardian_only_own_child(): void
    {
        $this->as($this->guardian)->get('/guardian')->assertOk()
            ->assertInertia(fn ($p) => $p->has('children', 1));
        $other = Student::create(['madrasa_id' => $this->a->id, 'name' => 'Other', 'admission_no' => '2']);
        $this->as($this->guardian)->get('/students/' . $other->id)->assertNotFound();
        $this->as($this->guardian)->get('/students/' . $this->studentB->id)->assertNotFound();
    }
    public function test_non_super_admin_cannot_manage_madrasas(): void
    {
        $this->as($this->principalA)->get('/madrasas')->assertForbidden();
    }
}
