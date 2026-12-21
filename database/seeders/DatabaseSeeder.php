<?php
namespace Database\Seeders;
use App\Models\AdmissionApplication;
use App\Models\AdmissionPayment;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\FeeStructure;
use App\Models\LedgerEntry;
use App\Models\Madrasa;
use App\Models\Notice;
use App\Models\Student;
use App\Models\StudyEntry;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        MadrasaRoles::ensurePermissions();
        $mk = fn ($name, $email, $super = false) => User::updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => Hash::make('password'), 'is_super_admin' => $super]
        );
        $mk('মুসাব (সুপার অ্যাডমিন)', 'admin@demo.test', true);

        $a = Madrasa::updateOrCreate(['slug' => 'demo-hifz'], [
            'name' => 'ডেমো হিফজ মাদ্রাসা', 'types' => ['hifz', 'nurani'],
            'address' => 'ঢাকা', 'status' => 'active',
        ]);
        $b = Madrasa::updateOrCreate(['slug' => 'demo-kitab'], [
            'name' => 'ডেমো কিতাব মাদ্রাসা', 'types' => ['kitab', 'alia'],
            'address' => 'চট্টগ্রাম', 'status' => 'active',
        ]);
        $principal = $mk('মাদ্রাসা প্রধান', 'principal@demo.test');
        $treasurer = $mk('কোষাধ্যক্ষ', 'treasurer@demo.test');
        $teacher = $mk('উস্তাদ', 'teacher@demo.test');
        $guardian = $mk('গার্জিয়ান', 'guardian@demo.test');
        $guardian->update(['phone' => '01712345678']);
        $principalB = $mk('প্রধান (কিতাব)', 'principal-b@demo.test');
        MadrasaRoles::attach($a, $principal, 'madrasa_admin');
        MadrasaRoles::attach($a, $treasurer, 'treasurer');
        MadrasaRoles::attach($a, $teacher, 'teacher');
        MadrasaRoles::attach($a, $guardian, 'guardian');
        MadrasaRoles::attach($b, $principalB, 'madrasa_admin');

        $names = ['আব্দুল্লাহ', 'ইউসুফ', 'মরিয়ম', 'ফাতিমা', 'হাসান'];
        foreach ($names as $i => $n) {
            Student::updateOrCreate(
                ['madrasa_id' => $a->id, 'admission_no' => 'A-' . ($i + 1)],
                ['name' => $n, 'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ',
                 'roll_no' => (string) ($i + 1),
                 'guardian_user_id' => $i === 0 ? $guardian->id : null]
            );
        }
        foreach (['ইব্রাহিম', 'খাদিজা'] as $i => $n) {
            Student::updateOrCreate(
                ['madrasa_id' => $b->id, 'admission_no' => 'B-' . ($i + 1)],
                ['name' => $n, 'department' => 'kitab', 'class_name' => 'মিশকাত',
                 'roll_no' => (string) ($i + 1)]
            );
        }

        // Demo student photo so guardian/list/profile show a real photo.
        $demoPhoto = public_path('images/demo-student.svg');
        if (is_file($demoPhoto)) {
            $path = 'students/' . $a->id . '/demo-student.svg';
            Storage::disk('public')->put($path, file_get_contents($demoPhoto));
            Student::withoutGlobalScope('madrasa')
                ->where('madrasa_id', $a->id)->where('guardian_user_id', $guardian->id)
                ->update(['photo_path' => $path]);
        }

        // Demo attendance: last 7 days, varied statuses.
        $pattern = ['present', 'present', 'late', 'present', 'absent', 'present', 'leave'];
        foreach ([[$a, $teacher], [$b, $principalB]] as [$madrasa, $marker]) {
            $students = Student::withoutGlobalScope('madrasa')->where('madrasa_id', $madrasa->id)->get();
            for ($d = 6; $d >= 0; $d--) {
                $date = now()->subDays($d)->toDateString();
                foreach ($students as $i => $student) {
                    $session = AttendanceSession::updateOrCreate(
                        ['madrasa_id' => $madrasa->id, 'date' => $date,
                         'department' => $student->department, 'class_name' => $student->class_name ?? ''],
                        ['marked_by' => $marker->id]
                    );
                    AttendanceMark::updateOrCreate(
                        ['student_id' => $student->id, 'date' => $date],
                        ['madrasa_id' => $madrasa->id, 'attendance_session_id' => $session->id,
                         'status' => $pattern[($i + $d) % count($pattern)], 'marked_by' => $marker->id]
                    );
                }
            }
        }
        // Demo fees: structure + this month invoices, one paid, one partial+discount, funds separate.
        $month = now()->format('Y-m');
        foreach ([[$a, 'hifz', 'হিফজ বিভাগ', 150000, $treasurer], [$b, 'kitab', 'মিশকাত', 200000, $principalB]] as [$madrasa, $dept, $class, $amt, $receiver]) {
            $structure = FeeStructure::updateOrCreate(
                ['madrasa_id' => $madrasa->id, 'department' => $dept, 'class_name' => $class, 'name' => 'মাসিক বেতন'],
                ['amount' => $amt, 'fund' => 'general', 'is_active' => true]);
            $students = Student::withoutGlobalScope('madrasa')->where('madrasa_id', $madrasa->id)->get();
            foreach ($students as $i => $student) {
                $inv = FeeInvoice::updateOrCreate(
                    ['student_id' => $student->id, 'month' => $month, 'title' => 'মাসিক বেতন'],
                    ['madrasa_id' => $madrasa->id, 'fee_structure_id' => $structure->id, 'amount' => $amt,
                     'fund' => 'general', 'discount_amount' => $i === 1 ? 50000 : 0,
                     'discount_reason' => $i === 1 ? 'আর্থিক অসচ্ছলতা' : null]);
                if ($i === 0) {
                    $pay = FeePayment::updateOrCreate(
                        ['madrasa_id' => $madrasa->id, 'idempotency_key' => 'seed-' . $inv->id],
                        ['fee_invoice_id' => $inv->id, 'student_id' => $student->id, 'amount' => $amt,
                         'method' => 'bkash', 'paid_at' => now()->toDateString(),
                         'receipt_no' => 'R-' . $madrasa->id . '-SEED1', 'received_by' => $receiver->id]);
                    LedgerEntry::updateOrCreate(
                        ['reference_type' => 'fee_payment', 'reference_id' => $pay->id],
                        ['madrasa_id' => $madrasa->id, 'fund' => 'general', 'type' => 'income',
                         'category' => 'ফি আদায়', 'amount' => $amt, 'date' => now()->toDateString(),
                         'note' => 'মাসিক বেতন · রসিদ ' . $pay->receipt_no, 'created_by' => $receiver->id]);
                }
            }
            foreach ([['zakat', 'income', 'যাকাত দান', 1000000], ['lillah', 'income', 'লিল্লাহ দান', 500000],
                      ['general', 'expense', 'বাজার', 30000]] as [$fund, $type, $cat, $amount]) {
                LedgerEntry::updateOrCreate(
                    ['madrasa_id' => $madrasa->id, 'fund' => $fund, 'category' => $cat, 'date' => now()->toDateString()],
                    ['type' => $type, 'amount' => $amount, 'created_by' => $receiver->id]);
            }
        }
        // Demo study progress: last 7 days sabak/sabqi/amukhta (hifz) + subjects (kitab).
        $qualities = ['good', 'excellent', 'good', 'weak', 'good', 'excellent', 'good'];
        foreach ([[$a, $teacher], [$b, $principalB]] as [$madrasa, $recorder]) {
            $students = Student::withoutGlobalScope('madrasa')->where('madrasa_id', $madrasa->id)->get();
            foreach ($students as $i => $student) {
                for ($d = 6; $d >= 0; $d--) {
                    $date = now()->subDays($d)->toDateString();
                    if ($student->department === 'hifz') {
                        $para = min(30, 1 + $i + intdiv(6 - $d, 3));
                        foreach (['sabak', 'sabqi', 'amukhta'] as $t => $type) {
                            StudyEntry::updateOrCreate(
                                ['student_id' => $student->id, 'date' => $date, 'type' => $type, 'subject_key' => ''],
                                ['madrasa_id' => $madrasa->id, 'para' => max(1, $para - $t),
                                 'page_from' => 1 + (($i * 3 + (6 - $d)) % 18), 'page_to' => 2 + (($i * 3 + (6 - $d)) % 18),
                                 'quality' => $qualities[($i + $d + $t) % count($qualities)],
                                 'mistakes' => ($i + $d + $t) % 4, 'recorded_by' => $recorder->id]);
                        }
                    } else {
                        foreach (['মিশকাত', 'হেদায়া'] as $t => $subject) {
                            StudyEntry::updateOrCreate(
                                ['student_id' => $student->id, 'date' => $date, 'type' => 'subject',
                                 'subject_key' => mb_strtolower($subject)],
                                ['madrasa_id' => $madrasa->id, 'subject' => $subject,
                                 'lesson' => 'পাঠ ' . (1 + (6 - $d)), 'quality' => $qualities[($i + $d + $t) % count($qualities)],
                                 'mistakes' => ($i + $d) % 3, 'recorded_by' => $recorder->id]);
                        }
                    }
                }
            }
        }

        // Demo exams: A published (guardian sees), A second unpublished, B published.
        foreach ([[$a, $principal, 'hifz', 'হিফজ বিভাগ', ['হিফজ', 'তাজবিদ', 'আরবি'], true],
                  [$b, $principalB, 'kitab', 'মিশকাত', ['মিশকাত', 'হেদায়া', 'আরবি সাহিত্য'], true]] as
                 [$madrasa, $creator, $dept, $class, $subjectNames, $published]) {
            $exam = Exam::updateOrCreate(
                ['madrasa_id' => $madrasa->id, 'name' => 'প্রথম সাময়িক পরীক্ষা', 'term' => '২০২৬ প্রথম সাময়িক'],
                ['department' => $dept, 'class_name' => $class, 'starts_on' => now()->subDays(10)->toDateString(),
                 'ends_on' => now()->subDays(7)->toDateString(), 'is_published' => $published,
                 'published_at' => $published ? now()->subDays(6) : null, 'created_by' => $creator->id]);
            $students = Student::withoutGlobalScope('madrasa')->where('madrasa_id', $madrasa->id)
                ->where('status', 'active')->orderBy('id')->get();
            foreach ($subjectNames as $si => $name) {
                $subject = $exam->subjects()->updateOrCreate(
                    ['name_key' => mb_strtolower($name)],
                    ['madrasa_id' => $madrasa->id, 'name' => $name, 'total_marks' => 100,
                     'pass_marks' => 33, 'sort' => $si]);
                foreach ($students as $i => $student) {
                    ExamMark::updateOrCreate(
                        ['exam_subject_id' => $subject->id, 'student_id' => $student->id],
                        ['madrasa_id' => $madrasa->id, 'exam_id' => $exam->id,
                         'marks' => 55 + (($i * 13 + $si * 7) % 45), 'is_absent' => false,
                         'recorded_by' => $creator->id]);
                }
            }
        }
        Exam::updateOrCreate(
            ['madrasa_id' => $a->id, 'name' => 'দ্বিতীয় সাময়িক পরীক্ষা', 'term' => '২০২৬ দ্বিতীয় সাময়িক'],
            ['department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'is_published' => false,
             'published_at' => null, 'created_by' => $principal->id])
            ->subjects()->updateOrCreate(['name_key' => 'হিফজ'],
                ['madrasa_id' => $a->id, 'name' => 'হিফজ', 'total_marks' => 100, 'pass_marks' => 33, 'sort' => 0]);

        // Demo ভর্তি: one per stage so the flow is visible in the demo.
        FeeStructure::updateOrCreate(
            ['madrasa_id' => $a->id, 'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ', 'name' => 'ভর্তি ফি'],
            ['amount' => 200000, 'fund' => 'general', 'is_active' => true]);
        $office = $mk('অফিস স্টাফ', 'office@demo.test');
        MadrasaRoles::attach($a, $office, 'office');
        $admSeed = [
            ['মুহাম্মদ রাফি', '01811111111', 'submitted', null, 0],
            ['আব্দুর রহমান', '01822222222', 'primary_approved', 200000, 0],
            ['ইসমাইল হোসেন', '01833333333', 'primary_approved', 200000, 200000],
        ];
        foreach ($admSeed as [$name, $phone, $status, $fee, $paid]) {
            $app = AdmissionApplication::updateOrCreate(
                ['madrasa_id' => $a->id, 'guardian_phone' => $phone],
                ['name' => $name, 'department' => 'hifz', 'class_name' => 'হিফজ বিভাগ',
                 'guardian_name' => 'অভিভাবক', 'status' => $status, 'fee_amount' => $fee,
                 'primary_approved_by' => $status === 'submitted' ? null : $principal->id,
                 'primary_approved_at' => $status === 'submitted' ? null : now(),
                 'created_by' => $office->id]);
            if ($paid > 0) {
                AdmissionPayment::updateOrCreate(
                    ['madrasa_id' => $a->id, 'idempotency_key' => 'seed-admission-' . $app->id],
                    ['admission_application_id' => $app->id, 'amount' => $paid, 'method' => 'cash',
                     'paid_at' => now()->toDateString(), 'receipt_no' => 'R-' . $a->id . '-SEEDA1',
                     'received_by' => $treasurer->id]);
            }
        }

        // Demo notices: pinned all, guardians, teachers, class, global, expired.
        $noticeSeed = [
            [$a->id, $principal->id, 'আগামী শুক্রবার অভিভাবক সভা', 'সকাল ১০টায় মাদ্রাসা প্রাঙ্গণে অভিভাবক সভা হবে। সবাইকে উপস্থিত থাকতে অনুরোধ করা হলো।', 'all', null, null, true, now()->addDays(14)->toDateString()],
            [$a->id, $principal->id, 'গার্জিয়ানদের জন্য', 'সন্তানের মাসিক বেতন মাসের ১০ তারিখের মধ্যে পরিশোধ করুন।', 'guardians', null, null, false, null],
            [$a->id, $principal->id, 'শিক্ষকদের জন্য', 'আগামীকাল সকাল ৮টায় শিক্ষক বৈঠক।', 'teachers', null, null, false, now()->addDays(3)->toDateString()],
            [$a->id, $principal->id, 'হিফজ বিভাগের ছুটি', 'হিফজ বিভাগের ছাত্রদের আগামী রবিবার ছুটি।', 'class', 'hifz', 'হিফজ বিভাগ', false, now()->addDays(7)->toDateString()],
            [$b->id, $principalB->id, 'কিতাব বিভাগের নোটিশ', 'মিশকাত জামাতের পরীক্ষার রুটিন প্রকাশ হয়েছে।', 'all', null, null, false, null],
            [null, null, 'সিস্টেম রক্ষণাবেক্ষণ', 'সব মাদ্রাসার জন্য: আগামী মাসে নতুন ফিচার আসছে।', 'all', null, null, false, null],
            [$a->id, $principal->id, 'পুরনো নোটিশ', 'এই নোটিশের মেয়াদ শেষ।', 'all', null, null, false, now()->subDay()->toDateString()],
        ];
        foreach ($noticeSeed as [$mid, $by, $title, $body, $aud, $dept, $class, $pin, $exp]) {
            Notice::updateOrCreate(['madrasa_id' => $mid, 'title' => $title],
                ['created_by' => $by, 'body' => $body, 'audience' => $aud, 'department' => $dept,
                 'class_name' => $class, 'is_pinned' => $pin, 'expires_on' => $exp]);
        }

    }
}