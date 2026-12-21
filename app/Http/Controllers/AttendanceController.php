<?php
namespace App\Http\Controllers;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Madrasa;
use App\Models\Student;
use App\Services\MadrasaRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AttendanceController extends Controller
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

    public function index(Request $request)
    {
        $this->can($request, 'attendance.view');
        $m = $this->currentMadrasa();
        $data = $request->validate([
            'date' => 'nullable|date',
            'department' => 'nullable|in:hifz,kitab,alia,nurani',
            'class_name' => 'nullable|string|max:80',
        ]);
        $date = $data['date'] ?? now()->toDateString();

        $classes = Student::where('status', 'active')
            ->select('department', 'class_name')->distinct()
            ->orderBy('department')->orderBy('class_name')->get();

        $students = Student::where('status', 'active')
            ->when($data['department'] ?? null, fn ($q, $v) => $q->where('department', $v))
            ->when($data['class_name'] ?? null, fn ($q, $v) => $q->where('class_name', $v))
            ->orderBy('class_name')->orderBy('name')->get();

        $marks = AttendanceMark::where('date', $date)
            ->whereIn('student_id', $students->pluck('id'))
            ->get()->keyBy('student_id');

        $summary = ['present' => 0, 'absent' => 0, 'late' => 0, 'leave' => 0, 'unmarked' => 0];
        foreach ($students as $s) {
            $st = $marks[$s->id]->status ?? null;
            $summary[$st ?? 'unmarked']++;
        }

        return Inertia::render('Attendance', [
            'date' => $date,
            'filters' => ['department' => $data['department'] ?? '', 'class_name' => $data['class_name'] ?? ''],
            'classes' => $classes,
            'students' => $students->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name, 'admission_no' => $s->admission_no, 'roll_no' => $s->roll_no,
                'department' => $s->department, 'class_name' => $s->class_name, 'photo_url' => $s->photo_url,
                'status' => $marks[$s->id]->status ?? null,
                'note' => $marks[$s->id]->note ?? '',
            ])->values(),
            'summary' => $summary,
            'canManage' => $request->user()->is_super_admin || $request->user()->can('attendance.manage'),
        ]);
    }

    public function store(Request $request)
    {
        $this->can($request, 'attendance.manage');
        $m = $this->currentMadrasa();
        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'marks' => 'required|array|min:1',
            'marks.*.student_id' => 'required|integer|distinct',
            'marks.*.status' => ['required', Rule::in(AttendanceMark::STATUSES)],
            'marks.*.note' => 'nullable|string|max:255',
        ]);

        // Tenant isolation: every student must be an active student of the current madrasa.
        $students = Student::where('status', 'active')
            ->whereIn('id', collect($data['marks'])->pluck('student_id'))
            ->get()->keyBy('id');
        abort_unless($students->count() === collect($data['marks'])->pluck('student_id')->unique()->count(),
            422, 'কোনো ছাত্র এই মাদ্রাসার নয় বা সক্রিয় নয়।');

        DB::transaction(function () use ($data, $students, $m, $request) {
            foreach ($data['marks'] as $mark) {
                $student = $students[$mark['student_id']];
                $session = AttendanceSession::firstOrCreate(
                    ['madrasa_id' => $m->id, 'date' => $data['date'],
                     'department' => $student->department, 'class_name' => $student->class_name ?? ''],
                    ['marked_by' => $request->user()->id]
                );
                AttendanceMark::updateOrCreate(
                    ['student_id' => $student->id, 'date' => $data['date']],
                    ['madrasa_id' => $m->id, 'attendance_session_id' => $session->id,
                     'status' => $mark['status'], 'note' => $mark['note'] ?? null,
                     'marked_by' => $request->user()->id]
                );
            }
        });
        MadrasaRoles::audit($m->id, $request->user()->id, 'attendance.marked',
            ['date' => $data['date'], 'count' => count($data['marks'])]);
        return back()->with('success', 'হাজিরা সংরক্ষণ হয়েছে।');
    }
}
