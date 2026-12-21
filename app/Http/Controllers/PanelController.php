<?php
namespace App\Http\Controllers;
use App\Models\AttendanceMark;
use App\Models\FeeInvoice;
use App\Models\Exam;
use App\Models\FeePayment;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\StudyEntry;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class PanelController extends Controller
{
    private function currentMadrasa(): Madrasa
    {
        $id = app()->bound('current_madrasa_id') ? app('current_madrasa_id') : null;
        abort_unless($id, 403, 'আগে একটি মাদ্রাসা বেছে নিন।');
        return Madrasa::findOrFail($id);
    }
    private function can(Request $r, string $perm): void
    {
        abort_unless($r->user()->is_super_admin || $r->user()->can($perm), 403, 'এই কাজের অনুমতি নেই।');
    }

    /** Guardians of this madrasa, for linking a student to their guardian. */
    private function guardiansOf(Madrasa $m)
    {
        return $m->users()->wherePivot('role', 'guardian')
            ->get(['users.id', 'name', 'email', 'phone'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'phone' => $u->phone]);
    }
    private function validateStudent(Request $request, Madrasa $m, ?Student $existing = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'admission_no' => 'required|string|max:50',
            'roll_no' => 'nullable|string|max:20',
            'department' => 'required|in:hifz,kitab,alia,nurani',
            'class_name' => 'nullable|string|max:80',
            'guardian_user_id' => 'nullable|integer',
            'status' => 'nullable|in:active,inactive',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);
        $data['roll_no'] = isset($data['roll_no']) && trim($data['roll_no']) !== '' ? trim($data['roll_no']) : null;
        $data['class_name'] = isset($data['class_name']) && trim($data['class_name']) !== '' ? trim($data['class_name']) : null;
        // Duplicate admission number in the same madrasa: friendly error, not a 500.
        $dupAdmission = Student::withoutGlobalScope('madrasa')->where('madrasa_id', $m->id)
            ->where('admission_no', $data['admission_no'])
            ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->exists();
        abort_if($dupAdmission, 422, 'এই ভর্তি নম্বরের ছাত্র আগেই আছে।');
        // Roll must be unique inside the same department+class.
        if ($data['roll_no'] !== null) {
            $dupRoll = Student::withoutGlobalScope('madrasa')->where('madrasa_id', $m->id)
                ->where('department', $data['department'])
                ->where(fn ($w) => $data['class_name'] === null
                    ? $w->whereNull('class_name') : $w->where('class_name', $data['class_name']))
                ->where('roll_no', $data['roll_no'])
                ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->exists();
            abort_if($dupRoll, 422, 'এই শ্রেণিতে এই রোল নম্বরের ছাত্র আগেই আছে।');
        }
        // Guardian must be a guardian of THIS madrasa.
        if (!empty($data['guardian_user_id'])) {
            $ok = $m->users()->wherePivot('role', 'guardian')
                ->where('users.id', $data['guardian_user_id'])->exists();
            abort_unless($ok, 422, 'গার্জিয়ান এই মাদ্রাসার নন।');
        } else {
            $data['guardian_user_id'] = null;
        }
        return $data;
    }

    public function students(Request $request)
    {
        $this->can($request, 'students.view');
        $this->currentMadrasa();
        $q = trim((string) $request->query('q', ''));
        // Bengali digits typed for admission/roll numbers still match.
        $needle = strtr($q, ['০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9']);
        $m = $this->currentMadrasa();
        $students = Student::with('guardian:id,name,phone')
            ->when($needle !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('name', 'like', "%{$needle}%")
                ->orWhere('admission_no', 'like', "%{$needle}%")
                ->orWhere('roll_no', 'like', "%{$needle}%")
                ->orWhere('class_name', 'like', "%{$needle}%")
                ->orWhereHas('guardian', fn ($g) => $g->where('name', 'like', "%{$needle}%")
                    ->orWhere('phone', 'like', "%{$needle}%"))))
            ->latest()->paginate(100)->withQueryString();
        return Inertia::render('Students', ['students' => $students, 'q' => $q,
            'guardians' => $this->guardiansOf($m)]);
    }
    public function showStudent(Request $request, Student $student)
    {
        // Route binding runs before tenant middleware: enforce tenant explicitly.
        $currentId = app()->bound('current_madrasa_id') ? app('current_madrasa_id') : null;
        if (!$request->user()->is_super_admin && $student->madrasa_id !== $currentId) {
            abort(404);
        }
        $user = $request->user();
        if (!$user->is_super_admin && $user->can('guardian.view-own') && !$user->can('students.view')) {
            abort_unless($student->guardian_user_id === $user->id, 404);
        } else {
            $this->can($request, 'students.view');
        }
        $month = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m');
        return Inertia::render('StudentShow', [
            'student' => $student, 'month' => $month,
            'canManage' => $user->is_super_admin || $user->can('students.manage'),
            'guardians' => ($user->is_super_admin || $user->can('students.manage'))
                ? $this->guardiansOf(Madrasa::findOrFail($student->madrasa_id)) : [],
            'attendanceSummary' => AttendanceMark::monthlySummary($student->id, $month),
            'progressSummary' => StudyEntry::summaryForStudent($student->id, $month),
            'recentProgress' => StudyEntry::recentForStudent($student->id, 21),
            'examResults' => Exam::resultsForStudent($student->id,
                !($user->is_super_admin || $user->can('exams.view'))),
            'recentAttendance' => AttendanceMark::withoutGlobalScope('madrasa')
                ->where('student_id', $student->id)->latest('date')->limit(31)
                ->get(['date', 'status', 'note'])
                ->map(fn ($a) => ['date' => $a->date->toDateString(), 'status' => $a->status, 'note' => $a->note]),
        ]);
    }
    public function storeStudent(Request $request)
    {
        $this->can($request, 'students.manage');
        $m = $this->currentMadrasa();
        $data = $this->validateStudent($request, $m);
        unset($data['photo'], $data['status']);
        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store('students/' . $m->id, 'public');
        }
        Student::create($data + ['madrasa_id' => $m->id]);
        return back()->with('success', 'ছাত্র যোগ হয়েছে।');
    }

    public function updateStudent(Request $request, Student $student)
    {
        $this->can($request, 'students.manage');
        $m = $this->currentMadrasa();
        abort_unless($request->user()->is_super_admin || $student->madrasa_id === $m->id, 404);
        $data = $this->validateStudent($request, Madrasa::findOrFail($student->madrasa_id), $student);
        unset($data['photo']);
        if ($request->hasFile('photo')) {
            if ($student->photo_path) Storage::disk('public')->delete($student->photo_path);
            $data['photo_path'] = $request->file('photo')->store('students/' . $student->madrasa_id, 'public');
        }
        $student->update($data);
        return back()->with('success', 'ছাত্রের তথ্য বদলানো হয়েছে।');
    }

    public function updateStudentPhoto(Request $request, Student $student)
    {
        $this->can($request, 'students.manage');
        $m = $this->currentMadrasa();
        abort_unless($request->user()->is_super_admin || $student->madrasa_id === $m->id, 404);
        $request->validate(['photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048']);
        if ($student->photo_path) {
            Storage::disk('public')->delete($student->photo_path);
        }
        $student->update(['photo_path' => $request->file('photo')->store('students/' . $student->madrasa_id, 'public')]);
        return back()->with('success', 'ছাত্রের ছবি বদলানো হয়েছে।');
    }

    public function staff(Request $request)
    {
        $this->can($request, 'staff.manage');
        $m = $this->currentMadrasa();
        return Inertia::render('Staff', [
            'staff' => $m->users()->get(['users.id', 'name', 'email', 'phone']),
            'roleLabels' => MadrasaRoles::ROLE_LABELS,
        ]);
    }
    public function storeStaff(Request $request)
    {
        $this->can($request, 'staff.manage');
        $m = $this->currentMadrasa();
        $existing = User::where('email', $request->input('email'))->first();
        abort_if($existing?->is_super_admin, 422, 'সুপার অ্যাডমিনকে স্টাফ হিসেবে যোগ করা যাবে না।');
        $data = $request->validate([
            'name' => 'required|string|max:150', 'email' => 'required|email',
            'phone' => 'nullable|string|max:30',
            // New account: strong password. Existing account: password field is
            // ignored (never reset by a principal), so role changes still work.
            'password' => $existing ? 'required|string|min:6'
                : ['required', 'string', 'min:10', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
            'role' => 'required|in:madrasa_admin,treasurer,teacher,office,guardian',
        ], ['password.regex' => 'পাসওয়ার্ডে অক্ষর ও সংখ্যা দুটোই থাকতে হবে (কমপক্ষে ১০ অক্ষর)।']);
        $user = User::firstOrCreate(['email' => $data['email']], [
            'name' => $data['name'], 'password' => Hash::make($data['password']),
            'phone' => $data['phone'] ?? null,
        ]);
        // Mobile number powers treasurer search by guardian phone.
        if (!empty($data['phone']) && $user->phone !== $data['phone']) {
            $user->update(['phone' => $data['phone']]);
        }
        MadrasaRoles::attach($m, $user, $data['role']);
        MadrasaRoles::audit($m->id, $request->user()->id, 'staff.added', ['user' => $user->email, 'role' => $data['role']]);
        return back()->with('success', 'অ্যাক্সেস দেওয়া হয়েছে।');
    }

    public function guardian(Request $request)
    {
        $this->can($request, 'guardian.view-own');
        $validated = $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'year' => 'nullable|integer|min:2000|max:2100',
        ]);
        $month = $validated['month'] ?? now()->format('Y-m');
        $year = (int) ($validated['year'] ?? now()->year);
        $children = Student::where('guardian_user_id', $request->user()->id)->get()
            ->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name, 'admission_no' => $s->admission_no, 'roll_no' => $s->roll_no, 'photo_url' => $s->photo_url,
                'department' => $s->department, 'class_name' => $s->class_name,
                'today_status' => AttendanceMark::withoutGlobalScope('madrasa')
                    ->where('student_id', $s->id)->where('date', now()->toDateString())->value('status'),
                'attendance_summary' => AttendanceMark::monthlySummary($s->id, $month),
                'fee_due_total' => FeeInvoice::withoutGlobalScope('madrasa')->withSum('payments', 'amount')
                    ->where('student_id', $s->id)->get()->sum(fn ($i) => $i->dueAmount()),
                'fee_invoices' => FeeInvoice::withoutGlobalScope('madrasa')->withSum('payments', 'amount')
                    ->where('student_id', $s->id)->latest('month')->limit(12)->get()
                    ->map(fn ($i) => ['id' => $i->id, 'title' => $i->title, 'month' => $i->month,
                        'amount' => $i->amount, 'discount_amount' => $i->discount_amount,
                        'paid' => $i->paidAmount(), 'due' => $i->dueAmount(), 'status' => $i->status()]),
                'fee_year_invoices' => FeeInvoice::withoutGlobalScope('madrasa')->withSum('payments', 'amount')
                    ->where('student_id', $s->id)->where('month', 'like', $year . '-%')
                    ->orderBy('month')->orderBy('id')->get()
                    ->map(fn ($i) => ['id' => $i->id, 'title' => $i->title, 'month' => $i->month,
                        'fund' => $i->fund, 'amount' => $i->amount,
                        'discount_amount' => $i->discount_amount,
                        'discount_reason' => $i->discount_reason,
                        'paid' => $i->paidAmount(), 'due' => $i->dueAmount(), 'status' => $i->status(),
                        'student' => ['id' => $s->id, 'name' => $s->name,
                            'admission_no' => $s->admission_no, 'roll_no' => $s->roll_no, 'class_name' => $s->class_name,
                            'department' => $s->department]]),
                'fee_payments' => FeePayment::withoutGlobalScope('madrasa')
                    ->where('student_id', $s->id)->latest('paid_at')->limit(12)->get()
                    ->map(fn ($p) => ['id' => $p->id, 'amount' => $p->amount, 'method' => $p->method,
                        'paid_at' => $p->paid_at->toDateString(), 'receipt_no' => $p->receipt_no]),
                'progress_summary' => StudyEntry::summaryForStudent($s->id, $month),
                'exam_results' => Exam::resultsForStudent($s->id, true),
                'recent_progress' => StudyEntry::recentForStudent($s->id, 14),
                'recent_attendance' => AttendanceMark::withoutGlobalScope('madrasa')
                    ->where('student_id', $s->id)->latest('date')->limit(14)
                    ->get(['date', 'status', 'note'])
                    ->map(fn ($a) => ['date' => $a->date->toDateString(), 'status' => $a->status, 'note' => $a->note]),
            ]);
        return Inertia::render('Guardian', ['children' => $children, 'month' => $month, 'year' => $year]);
    }
}
