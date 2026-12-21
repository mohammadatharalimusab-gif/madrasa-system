<?php
namespace Tests\Feature;
use App\Models\Madrasa;
use App\Models\Notice;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentPhotoTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a; private Madrasa $b;
    private User $principal; private User $guardian; private Student $child;

    protected function setUp(): void
    {
        parent::setUp();
        MadrasaRoles::ensurePermissions();
        $this->a = Madrasa::create(['name' => 'নূরুল কুরআন মাদ্রাসা', 'slug' => 'a', 'types' => ['hifz']]);
        $this->b = Madrasa::create(['name' => 'B', 'slug' => 'b', 'types' => ['kitab']]);
        $mk = fn ($e) => User::create(['name' => $e, 'email' => $e, 'password' => 'password']);
        $this->principal = $mk('pa@test'); $this->guardian = $mk('gu@test');
        MadrasaRoles::attach($this->a, $this->principal, 'madrasa_admin');
        MadrasaRoles::attach($this->a, $this->guardian, 'guardian');
        $this->child = Student::create(['madrasa_id' => $this->a->id, 'name' => 'ChildA',
            'admission_no' => '1', 'guardian_user_id' => $this->guardian->id]);
    }
    private function as(User $u) { return $this->actingAs($u)->withSession(['current_madrasa_id' => $this->a->id]); }

    public function test_student_can_be_created_with_photo(): void
    {
        Storage::fake('public');
        $this->as($this->principal)->post('/students', [
            'name' => 'Photo Kid', 'admission_no' => '7', 'department' => 'hifz',
            'photo' => UploadedFile::fake()->image('kid.jpg', 200, 200),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $student = Student::where('name', 'Photo Kid')->firstOrFail();
        $this->assertNotNull($student->photo_path);
        Storage::disk('public')->assertExists($student->photo_path);
        $this->assertStringContainsString('/storage/', $student->photo_url);
        $this->as($this->principal)->get('/students')
            ->assertInertia(fn ($p) => $p->where('students.data',
                fn ($rows) => collect($rows)->firstWhere('name', 'Photo Kid')['photo_url'] === $student->photo_url));
    }

    public function test_non_image_and_oversize_photo_rejected(): void
    {
        Storage::fake('public');
        $this->as($this->principal)->post('/students', [
            'name' => 'Bad', 'admission_no' => '8', 'department' => 'hifz',
            'photo' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('photo');
        $this->as($this->principal)->post('/students', [
            'name' => 'Big', 'admission_no' => '9', 'department' => 'hifz',
            'photo' => UploadedFile::fake()->image('big.jpg')->size(3000),
        ])->assertSessionHasErrors('photo');
        $this->assertDatabaseMissing('students', ['name' => 'Bad']);
        $this->assertDatabaseMissing('students', ['name' => 'Big']);
    }

    public function test_photo_can_be_replaced_and_other_madrasa_blocked(): void
    {
        Storage::fake('public');
        $this->as($this->principal)->post('/students/' . $this->child->id . '/photo', [
            'photo' => UploadedFile::fake()->image('one.jpg'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $first = $this->child->fresh()->photo_path;
        $this->assertNotNull($first);
        $this->as($this->principal)->post('/students/' . $this->child->id . '/photo', [
            'photo' => UploadedFile::fake()->image('two.png'),
        ])->assertRedirect();
        $second = $this->child->fresh()->photo_path;
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $other = Student::create(['madrasa_id' => $this->b->id, 'name' => 'ChildB', 'admission_no' => '1']);
        $this->as($this->principal)->post('/students/' . $other->id . '/photo', [
            'photo' => UploadedFile::fake()->image('x.jpg'),
        ])->assertNotFound();
        $this->assertNull($other->fresh()->photo_path);
        // Guardian cannot change photos.
        $this->as($this->guardian)->post('/students/' . $this->child->id . '/photo', [
            'photo' => UploadedFile::fake()->image('y.jpg'),
        ])->assertForbidden();
    }

    public function test_dashboard_props_for_admin_and_guardian(): void
    {
        Notice::create(['madrasa_id' => $this->a->id, 'title' => 'ছুটির নোটিশ', 'body' => 'আগামীকাল ছুটি',
            'audience' => 'all', 'created_by' => $this->principal->id]);
        $this->child->update(['photo_path' => 'students/1/kid.jpg']);
        $this->as($this->principal)->get('/dashboard')->assertOk()
            ->assertInertia(fn ($p) => $p->where('madrasaName', 'নূরুল কুরআন মাদ্রাসা')
                ->where('latestNotice.title', 'ছুটির নোটিশ')
                ->where('stats.students', 1));
        $this->as($this->guardian)->get('/dashboard')->assertOk()
            ->assertInertia(fn ($p) => $p->where('child.name', 'ChildA')
                ->where('child.photo_url', fn ($v) => str_contains($v, 'students/1/kid.jpg'))
                ->where('latestNotice.title', 'ছুটির নোটিশ'));
        $this->as($this->guardian)->get('/guardian')->assertOk()
            ->assertInertia(fn ($p) => $p->where('children.0.photo_url',
                fn ($v) => str_contains($v, 'students/1/kid.jpg')));
    }
}
