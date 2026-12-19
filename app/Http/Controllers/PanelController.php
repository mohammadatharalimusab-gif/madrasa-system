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

    public function students(Request $request)
    {
        $this->can($request, 'students.view');
        $this->currentMadrasa();
        $q = trim((string) $request->query('q', ''));
        $students = Student::when($q !== '', fn ($query) => $query->where(
                fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('admission_no', 'like', "%{$q}%")))
            ->latest()->paginate(100)->withQueryString();
        return Inertia::render('Students', ['students' => $students, 'q' => $q]);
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
        $data = $request->validate([
            'name' => 'required|string|max:150', 'admission_no' => 'required|string|max:50',
            'department' => 'required|in:hifz,kitab,alia,nurani', 'class_name' => 'nullable|string|max:80',
        ]);
        Student::create($data + ['madrasa_id' => $m->id]);
        return back()->with('success', 'ছাত্র যোগ হয়েছে।');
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
            // New account: strong password. Existing account: password field is
            // ignored (never reset by a principal), so role changes still work.
            'password' => $existing ? 'required|string|min:6'
                : ['required', 'string', 'min:10', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
            'role' => 'required|in:madrasa_admin,treasurer,teacher,office,guardian',
        ], ['password.regex' => 'পাসওয়ার্ডে অক্ষর ও সংখ্যা দুটোই থাকতে হবে (কমপক্ষে ১০ অক্ষর)।']);
        $user = User::firstOrCreate(['email' => $data['email']], [
            'name' => $data['name'], 'password' => Hash::make($data['password']),
        ]);
        MadrasaRoles::attach($m, $user, $data['role']);
        MadrasaRoles::audit($m->id, $request->user()->id, 'staff.added', ['user' => $user->email, 'role' => $data['role']]);
        return back()->with('success', 'অ্যাক্সেস দেওয়া হয়েছে।');
    }

    public function guardian(Request $request)
    {
        $this->can($request, 'guardian.view-own');
        $month = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m');
        $children = Student::where('guardian_user_id', $request->user()->id)->get()
            ->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name, 'admission_no' => $s->admission_no,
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
        return Inertia::render('Guardian', ['children' => $children, 'month' => $month]);
    }
}
