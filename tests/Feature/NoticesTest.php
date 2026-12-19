<?php
namespace Tests\Feature;
use App\Models\Madrasa;
use App\Models\Notice;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NoticesTest extends TestCase
{
    use RefreshDatabase;
    private Madrasa $a; private Madrasa $b;
    private User $super; private User $principal; private User $principalB;
    private User $teacher; private User $treasurer; private User $guardian; private User $guardianKitab;

    protected function setUp(): void
    {
        parent::setUp();
        MadrasaRoles::ensurePermissions();
        $this->a = Madrasa::create(['name' => 'A', 'slug' => 'a', 'types' => ['hifz', 'kitab']]);
        $this->b = Madrasa::create(['name' => 'B', 'slug' => 'b', 'types' => ['kitab']]);
        $mk = fn ($e, $super = false) => User::create(['name' => $e, 'email' => $e, 'password' => 'password', 'is_super_admin' => $super]);
        $this->super = $mk('sa@test', true); $this->principal = $mk('pa@test');
        $this->principalB = $mk('pb@test'); $this->teacher = $mk('te@test');
        $this->treasurer = $mk('tr@test'); $this->guardian = $mk('gu@test');
        $this->guardianKitab = $mk('gk@test');
        MadrasaRoles::attach($this->a, $this->principal, 'madrasa_admin');
        MadrasaRoles::attach($this->b, $this->principalB, 'madrasa_admin');
        MadrasaRoles::attach($this->a, $this->teacher, 'teacher');
        MadrasaRoles::attach($this->a, $this->treasurer, 'treasurer');
        MadrasaRoles::attach($this->a, $this->guardian, 'guardian');
        MadrasaRoles::attach($this->a, $this->guardianKitab, 'guardian');
        Student::create(['madrasa_id' => $this->a->id, 'name' => 'ChildHifz', 'admission_no' => '1',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'guardian_user_id' => $this->guardian->id]);
        Student::create(['madrasa_id' => $this->a->id, 'name' => 'ChildKitab', 'admission_no' => '2',
            'department' => 'kitab', 'class_name' => 'মিশকাত', 'guardian_user_id' => $this->guardianKitab->id]);
    }
    private function as(User $u, ?Madrasa $m = null)
    {
        return $this->actingAs($u)->withSession(['current_madrasa_id' => ($m ?? $this->a)->id]);
    }
    private function postNotice(User $u, array $over = [], ?Madrasa $m = null)
    {
        return $this->as($u, $m)->post('/notices', array_merge([
            'title' => 'নোটিশ', 'body' => 'বিস্তারিত', 'audience' => 'all',
        ], $over));
    }
    private function titles(User $u, ?Madrasa $m = null): array
    {
        $res = $this->as($u, $m)->get('/notices');
        $res->assertOk();
        return collect($res->viewData('page')['props']['notices'])->pluck('title')->all();
    }

    public function test_principal_posts_and_everyone_sees_all_notice(): void
    {
        $this->postNotice($this->principal, ['title' => 'সবার নোটিশ'])->assertRedirect();
        foreach ([$this->principal, $this->teacher, $this->treasurer, $this->guardian] as $u) {
            $this->assertContains('সবার নোটিশ', $this->titles($u));
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'notice.created']);
    }

    public function test_teacher_treasurer_guardian_cannot_post(): void
    {
        foreach ([$this->teacher, $this->treasurer, $this->guardian] as $u) {
            $this->postNotice($u)->assertForbidden();
        }
        $this->assertSame(0, Notice::count());
    }

    public function test_audience_filtering(): void
    {
        $this->postNotice($this->principal, ['title' => 'গার্জিয়ান নোটিশ', 'audience' => 'guardians']);
        $this->postNotice($this->principal, ['title' => 'শিক্ষক নোটিশ', 'audience' => 'teachers']);
        $this->assertContains('গার্জিয়ান নোটিশ', $this->titles($this->guardian));
        $this->assertNotContains('গার্জিয়ান নোটিশ', $this->titles($this->teacher));
        $this->assertNotContains('গার্জিয়ান নোটিশ', $this->titles($this->treasurer));
        $this->assertContains('শিক্ষক নোটিশ', $this->titles($this->teacher));
        $this->assertContains('শিক্ষক নোটিশ', $this->titles($this->treasurer));
        $this->assertNotContains('শিক্ষক নোটিশ', $this->titles($this->guardian));
        // Principal sees everything in own madrasa.
        $this->assertContains('গার্জিয়ান নোটিশ', $this->titles($this->principal));
        $this->assertContains('শিক্ষক নোটিশ', $this->titles($this->principal));
    }

    public function test_class_notice_only_matching_guardian(): void
    {
        $this->postNotice($this->principal, ['title' => 'হিফজ ছুটি', 'audience' => 'class',
            'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ']);
        $this->postNotice($this->principal, ['title' => 'কিতাব সবার', 'audience' => 'class',
            'department' => 'kitab']); // whole department
        $this->assertContains('হিফজ ছুটি', $this->titles($this->guardian));
        $this->assertNotContains('হিফজ ছুটি', $this->titles($this->guardianKitab));
        $this->assertContains('কিতাব সবার', $this->titles($this->guardianKitab));
        $this->assertNotContains('কিতাব সবার', $this->titles($this->guardian));
        // Class notice without department rejected.
        $this->postNotice($this->principal, ['audience' => 'class'])->assertStatus(422);
    }

    public function test_other_madrasa_notice_hidden(): void
    {
        $this->postNotice($this->principalB, ['title' => 'B নোটিশ'], $this->b);
        $this->assertNotContains('B নোটিশ', $this->titles($this->principal));
        $this->assertNotContains('B নোটিশ', $this->titles($this->guardian));
        $this->assertContains('B নোটিশ', $this->titles($this->principalB, $this->b));
        // Principal of A cannot delete B's notice (404, still exists).
        $notice = Notice::where('title', 'B নোটিশ')->firstOrFail();
        $this->as($this->principal)->delete("/notices/{$notice->id}")->assertNotFound();
        $this->assertDatabaseHas('notices', ['id' => $notice->id]);
    }

    public function test_expired_hidden_but_principal_manages(): void
    {
        Notice::create(['madrasa_id' => $this->a->id, 'created_by' => $this->principal->id,
            'title' => 'মেয়াদ শেষ', 'body' => 'x', 'audience' => 'all',
            'expires_on' => now()->subDay()->toDateString()]);
        Notice::create(['madrasa_id' => $this->a->id, 'created_by' => $this->principal->id,
            'title' => 'আজ শেষ দিন', 'body' => 'x', 'audience' => 'all',
            'expires_on' => now()->toDateString()]);
        $this->assertNotContains('মেয়াদ শেষ', $this->titles($this->guardian));
        $this->assertNotContains('মেয়াদ শেষ', $this->titles($this->teacher));
        $this->assertContains('আজ শেষ দিন', $this->titles($this->guardian));
        $this->assertContains('মেয়াদ শেষ', $this->titles($this->principal));
        // Past expiry rejected at creation.
        $this->postNotice($this->principal, ['expires_on' => now()->subDay()->toDateString()])
            ->assertSessionHasErrors('expires_on');
    }

    public function test_super_admin_global_notice_and_principal_cannot(): void
    {
        $this->postNotice($this->super, ['title' => 'সব মাদ্রাসা', 'scope' => 'global']);
        $this->assertContains('সব মাদ্রাসা', $this->titles($this->guardian));
        $this->assertContains('সব মাদ্রাসা', $this->titles($this->principalB, $this->b));
        // Principal cannot post global, cannot delete global.
        $this->postNotice($this->principal, ['title' => 'ভুয়া গ্লোবাল', 'scope' => 'global'])->assertForbidden();
        $global = Notice::where('title', 'সব মাদ্রাসা')->firstOrFail();
        $this->assertNull($global->madrasa_id);
        $this->as($this->principal)->delete("/notices/{$global->id}")->assertNotFound();
        $this->as($this->super)->delete("/notices/{$global->id}")->assertRedirect();
        $this->assertDatabaseMissing('notices', ['id' => $global->id]);
    }

    public function test_duplicate_submit_idempotent_and_pin_order(): void
    {
        $payload = ['title' => 'ডাবল', 'idempotency_key' => 'key-1'];
        $this->postNotice($this->principal, $payload)->assertRedirect();
        $this->postNotice($this->principal, $payload)->assertRedirect();
        $this->assertSame(1, Notice::where('title', 'ডাবল')->count());
        // Same key from another madrasa/principal rejected, nothing created.
        $this->postNotice($this->principalB, ['title' => 'অন্য', 'idempotency_key' => 'key-1'], $this->b)
            ->assertStatus(422);
        $this->assertSame(0, Notice::where('title', 'অন্য')->count());

        $this->postNotice($this->principal, ['title' => 'নতুন সাধারণ']);
        $this->postNotice($this->principal, ['title' => 'পিন করা', 'is_pinned' => true]);
        $this->postNotice($this->principal, ['title' => 'সবার শেষে']);
        $titles = $this->titles($this->guardian);
        $this->assertSame('পিন করা', $titles[0]);
    }

    public function test_validation_and_delete_own(): void
    {
        $this->postNotice($this->principal, ['title' => ''])->assertSessionHasErrors('title');
        $this->postNotice($this->principal, ['audience' => 'everybody'])->assertSessionHasErrors('audience');
        $this->postNotice($this->principal, ['title' => 'মুছবো']);
        $notice = Notice::where('title', 'মুছবো')->firstOrFail();
        $this->as($this->teacher)->delete("/notices/{$notice->id}")->assertForbidden();
        $this->as($this->principal)->delete("/notices/{$notice->id}")->assertRedirect();
        $this->assertDatabaseMissing('notices', ['id' => $notice->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'notice.deleted']);
    }
}
