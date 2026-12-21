<?php
namespace App\Http\Controllers;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Madrasa;
use App\Models\Student;
use App\Services\MadrasaRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

class ExamController extends Controller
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
    /** Route binding runs before tenant middleware: enforce tenant explicitly. */
    private function tenantExam(Request $r, Exam $exam): Exam
    {
        $m = $this->currentMadrasa();
        // Even super admin must switch into the madrasa first.
        abort_unless($exam->madrasa_id === $m->id, 404);
        return $exam;
    }
    private function isPrincipal(Request $r): bool
    {
        return $r->user()->is_super_admin || $r->user()->hasRole('madrasa_admin');
    }
    /** Integer rule alone accepts true (=1); marks/totals must be real integers. */
    private function strictInt(): \Closure
    {
        return function ($attr, $value, $fail) {
            if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', $value))) {
                $fail('পূর্ণ সংখ্যা দিতে হবে।');
            }
        };
    }
    private function normalizeName(string $name): string
    {
        return preg_replace('/\s+/u', ' ', trim($name));
    }

    public function index(Request $request)
    {
        $this->can($request, 'exams.view');
        $this->currentMadrasa();
        $data = $request->validate(['exam_id' => 'nullable|integer', 'subject_id' => 'nullable|integer']);
        $exams = Exam::latest('id')->get();
        $exam = isset($data['exam_id']) ? $exams->firstWhere('id', $data['exam_id']) : $exams->first();
        abort_if(isset($data['exam_id']) && !$exam, 404);

        $detail = null;
        if ($exam) {
            $subjects = $exam->subjects()->get();
            $subject = isset($data['subject_id'])
                ? $subjects->firstWhere('id', $data['subject_id']) : $subjects->first();
            abort_if(isset($data['subject_id']) && !$subject, 404);
            $students = $exam->eligibleStudents();
            $marks = $subject ? ExamMark::where('exam_subject_id', $subject->id)->get()->keyBy('student_id') : collect();
            // Departed/promoted students with an existing mark stay visible/correctable.
            $missingIds = $marks->keys()->diff($students->pluck('id'));
            if ($missingIds->isNotEmpty()) {
                $students = $students->concat(Student::withoutGlobalScope('madrasa')
                    ->where('madrasa_id', $exam->madrasa_id)->whereIn('id', $missingIds)
                    ->orderBy('name')->get());
            }
            $detail = [
                'exam' => $exam->toApi(),
                'subject_id' => $subject?->id,
                'students' => $students->map(fn ($s) => [
                    'id' => $s->id, 'name' => $s->name, 'admission_no' => $s->admission_no, 'roll_no' => $s->roll_no,
                    'marks' => isset($marks[$s->id]) ? $marks[$s->id]->marks : null,
                    'is_absent' => isset($marks[$s->id]) ? (bool) $marks[$s->id]->is_absent : false,
                    'entered' => isset($marks[$s->id]),
                ])->values(),
                'merit' => $exam->meritList(),
                'report_cards' => $exam->reportCards(),
            ];
        }
        $classes = Student::where('status', 'active')->select('department', 'class_name')
            ->distinct()->orderBy('department')->orderBy('class_name')->get();
        return Inertia::render('Exams', [
            'exams' => $exams->map(fn ($e) => $e->toApi())->values(),
            'detail' => $detail, 'classes' => $classes,
            'canManage' => $request->user()->is_super_admin || $request->user()->can('exams.manage'),
            'canPublish' => $this->isPrincipal($request),
        ]);
    }

    public function store(Request $request)
    {
        $this->can($request, 'exams.manage');
        $m = $this->currentMadrasa();
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:150',
            'term' => 'required|string|max:80',
            'department' => 'required|in:hifz,kitab,alia,nurani',
            'class_name' => 'nullable|string|max:80',
            'starts_on' => 'nullable|date_format:Y-m-d',
            'ends_on' => array_filter(['nullable', 'date_format:Y-m-d',
                $request->filled('starts_on') ? 'after_or_equal:starts_on' : null]),
            'subjects' => 'required|array|min:1|max:30',
            'subjects.*.name' => 'required|string|max:80',
            'subjects.*.total_marks' => ['required', 'integer', $this->strictInt(), 'between:1,1000'],
            'subjects.*.pass_marks' => ['nullable', 'integer', $this->strictInt(), 'between:0,1000'],
        ]);
        $validator->after(function ($v) use ($request) {
            $seen = [];
            foreach ((array) $request->input('subjects', []) as $i => $s) {
                $key = mb_strtolower($this->normalizeName((string) ($s['name'] ?? '')));
                if ($key !== '' && isset($seen[$key])) {
                    $v->errors()->add("subjects.$i.name", 'একই বিষয় দুইবার দেওয়া যাবে না।');
                }
                $seen[$key] = true;
                $total = $s['total_marks'] ?? null;
                $pass = $s['pass_marks'] ?? null;
                if (is_numeric($total) && is_numeric($pass) && (int) $pass > (int) $total) {
                    $v->errors()->add("subjects.$i.pass_marks", 'পাস নম্বর মোট নম্বরের বেশি হতে পারে না।');
                }
            }
        });
        $data = $validator->validate();

        $exam = DB::transaction(function () use ($data, $m, $request) {
            $exam = Exam::create([
                'madrasa_id' => $m->id, 'name' => trim($data['name']), 'term' => trim($data['term']),
                'department' => $data['department'], 'class_name' => $data['class_name'] ?? null,
                'starts_on' => $data['starts_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null,
                'is_published' => false, 'created_by' => $request->user()->id,
            ]);
            foreach ($data['subjects'] as $i => $s) {
                $exam->subjects()->create([
                    'madrasa_id' => $m->id, 'name' => $this->normalizeName($s['name']),
                    'name_key' => mb_strtolower($this->normalizeName($s['name'])),
                    'total_marks' => (int) $s['total_marks'],
                    // Default pass = 33% of total when not given.
                    'pass_marks' => isset($s['pass_marks']) && $s['pass_marks'] !== ''
                        ? (int) $s['pass_marks'] : (int) ceil($s['total_marks'] * 0.33),
                    'sort' => $i,
                ]);
            }
            return $exam;
        });
        MadrasaRoles::audit($m->id, $request->user()->id, 'exam.created',
            ['exam_id' => $exam->id, 'name' => $exam->name, 'term' => $exam->term]);
        return back()->with('success', 'পরীক্ষা তৈরি হয়েছে। নম্বর দিয়ে প্রধান প্রকাশ করলে গার্জিয়ান দেখতে পাবেন।');
    }

    /** Bulk marks for one subject. All-or-nothing; re-entry updates, never duplicates. */
    public function storeMarks(Request $request, Exam $exam)
    {
        $this->can($request, 'exams.manage');
        $exam = $this->tenantExam($request, $exam);
        // Published results are locked; principal unpublishes to allow edits.
        abort_if($exam->is_published, 422,
            'ফলাফল প্রকাশিত আছে — নম্বর বদলাতে প্রধানকে আগে অপ্রকাশিত করতে হবে।');
        $data = $request->validate([
            'exam_subject_id' => 'required|integer',
            'marks' => 'required|array|min:1|max:500',
            'marks.*.student_id' => 'required|integer',
            'marks.*.marks' => ['nullable', 'integer', $this->strictInt()],
            'marks.*.is_absent' => 'nullable|boolean',
        ]);
        $subject = $exam->subjects()->find($data['exam_subject_id']);
        abort_unless($subject, 422, 'বিষয়টি এই পরীক্ষার নয়।');

        $eligible = $exam->eligibleStudents()->keyBy('id');
        // A student who left/was promoted after entry may still be corrected.
        $alreadyEntered = ExamMark::withoutGlobalScope('madrasa')
            ->where('exam_subject_id', $subject->id)->pluck('student_id')->flip();
        $seen = [];
        foreach ($data['marks'] as $row) {
            $sid = (int) $row['student_id'];
            abort_if(isset($seen[$sid]), 422, 'একই ছাত্র দুইবার দেওয়া হয়েছে।');
            $seen[$sid] = true;
            // Other madrasa / inactive / wrong class-department: reject whole batch.
            abort_unless(isset($eligible[$sid]) || isset($alreadyEntered[$sid]), 422, 'ছাত্রটি এই পরীক্ষার জন্য যোগ্য নয় (অন্য মাদ্রাসা/শ্রেণি বা নিষ্ক্রিয়)।');
            $absent = !empty($row['is_absent']);
            if (!$absent) {
                abort_unless(isset($row['marks']) && $row['marks'] !== null, 422, 'নম্বর দিতে হবে অথবা অনুপস্থিত চিহ্ন দিতে হবে।');
                abort_if($row['marks'] < 0, 422, 'নম্বর ঋণাত্মক হতে পারে না।');
                abort_if($row['marks'] > $subject->total_marks, 422,
                    "নম্বর মোট {$subject->total_marks}-এর বেশি হতে পারে না।");
            }
        }
        $old = ExamMark::withoutGlobalScope('madrasa')->where('exam_subject_id', $subject->id)
            ->get()->keyBy('student_id');
        $changes = collect($data['marks'])->map(fn ($row) => [
            'student_id' => (int) $row['student_id'],
            'old' => $old[(int) $row['student_id']]->marks ?? null,
            'new' => !empty($row['is_absent']) ? null : (int) $row['marks'],
            'old_absent' => (bool) ($old[(int) $row['student_id']]->is_absent ?? false),
            'new_absent' => !empty($row['is_absent']),
        ])->all();
        DB::transaction(function () use ($data, $exam, $subject, $request) {
            foreach ($data['marks'] as $row) {
                $absent = !empty($row['is_absent']);
                ExamMark::updateOrCreate(
                    ['exam_subject_id' => $subject->id, 'student_id' => (int) $row['student_id']],
                    ['madrasa_id' => $exam->madrasa_id, 'exam_id' => $exam->id,
                     'marks' => $absent ? null : (int) $row['marks'], 'is_absent' => $absent,
                     'recorded_by' => $request->user()->id]
                );
            }
        });
        MadrasaRoles::audit($exam->madrasa_id, $request->user()->id, 'exam.marks_recorded',
            ['exam_id' => $exam->id, 'subject_id' => $subject->id,
             'count' => count($data['marks']), 'changes' => $changes]);
        return back()->with('success', 'নম্বর সংরক্ষণ হয়েছে।');
    }

    /** Only the madrasa principal (or super admin) publishes/unpublishes results.
     *  Explicit target state is idempotent (double-tap safe); no target = toggle. */
    public function togglePublish(Request $request, Exam $exam)
    {
        $exam = $this->tenantExam($request, $exam);
        abort_unless($this->isPrincipal($request), 403, 'ফলাফল প্রকাশ শুধু মাদ্রাসা প্রধান করতে পারেন।');
        $data = $request->validate(['is_published' => 'nullable|boolean']);
        $target = array_key_exists('is_published', $data) && $data['is_published'] !== null
            ? (bool) $data['is_published'] : !$exam->is_published;
        if ($target && $exam->starts_on && $exam->starts_on->isFuture()) {
            abort(422, 'পরীক্ষা শুরুর আগেই ফলাফল প্রকাশ করা যাবে না।');
        }
        if ($target !== (bool) $exam->is_published) {
            $exam->forceFill([
                'is_published' => $target,
                'published_at' => $target ? now() : null,
            ])->save();
            MadrasaRoles::audit($exam->madrasa_id, $request->user()->id,
                $target ? 'exam.published' : 'exam.unpublished', ['exam_id' => $exam->id]);
        }
        return back()->with('success', $exam->is_published
            ? 'ফলাফল প্রকাশ হয়েছে — গার্জিয়ান এখন দেখতে পাবেন।'
            : 'ফলাফল অপ্রকাশিত করা হয়েছে — গার্জিয়ান আর দেখতে পাবেন না।');
    }
}
