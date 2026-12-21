<?php
namespace App\Http\Controllers;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\StudyEntry;
use App\Services\MadrasaRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ProgressController extends Controller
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
        $this->can($request, 'progress.view');
        $this->currentMadrasa();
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
            ->orderBy('department')->orderBy('class_name')->orderBy('name')->get();

        $entries = StudyEntry::where('date', $date)
            ->whereIn('student_id', $students->pluck('id'))
            ->orderBy('id')->get()->groupBy('student_id');

        return Inertia::render('Progress', [
            'date' => $date,
            'filters' => ['department' => $data['department'] ?? '', 'class_name' => $data['class_name'] ?? ''],
            'classes' => $classes,
            'students' => $students->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name, 'admission_no' => $s->admission_no, 'roll_no' => $s->roll_no,
                'department' => $s->department, 'class_name' => $s->class_name, 'photo_url' => $s->photo_url,
                'entries' => ($entries[$s->id] ?? collect())->map(fn ($e) => $e->toApi())->values(),
            ])->values(),
            'summary' => [
                'students' => $students->count(),
                'entered' => $entries->count(),
                'remaining' => $students->count() - $entries->count(),
            ],
            'canManage' => $request->user()->is_super_admin || $request->user()->can('progress.manage'),
        ]);
    }

    public function store(Request $request)
    {
        $this->can($request, 'progress.manage');
        $m = $this->currentMadrasa();

        $validator = Validator::make($request->all(), [
            'student_id' => 'required|integer',
            'date' => 'required|date|before_or_equal:today',
            'type' => ['required', Rule::in(StudyEntry::TYPES)],
            'subject' => 'nullable|string|max:80',
            'lesson' => 'nullable|string|max:150',
            'para' => 'nullable|integer|between:1,30',
            'page_from' => 'nullable|integer|between:1,604',
            'page_to' => 'nullable|integer|between:1,604',
            'ayah_from' => 'nullable|integer|between:1,286',
            'ayah_to' => 'nullable|integer|between:1,286',
            'quality' => ['required', Rule::in(StudyEntry::QUALITIES)],
            'mistakes' => 'nullable|integer|between:0,999',
            'note' => 'nullable|string|max:255',
        ]);
        $validator->after(function ($v) use ($request) {
            $type = $request->input('type');
            if (in_array($type, StudyEntry::HIFZ_TYPES, true)) {
                if (!$request->filled('para')) {
                    $v->errors()->add('para', 'পারা নম্বর দিতে হবে (১–৩০)।');
                }
                if ($request->filled('subject') || $request->filled('lesson')) {
                    $v->errors()->add('subject', 'সবক/সবকি/আমুখতায় বিষয়ের নাম দেওয়া যাবে না।');
                }
            } elseif ($type === 'subject') {
                if (!$request->filled('subject')) {
                    $v->errors()->add('subject', 'বিষয়ের নাম দিতে হবে।');
                }
                foreach (['para', 'page_from', 'page_to', 'ayah_from', 'ayah_to'] as $f) {
                    if ($request->filled($f)) {
                        $v->errors()->add($f, 'বিষয়ের পড়ায় পারা/পৃষ্ঠা/আয়াত দেওয়া যাবে না।');
                    }
                }
            }
            foreach ([['page_from', 'page_to'], ['ayah_from', 'ayah_to']] as [$from, $to]) {
                if ($request->filled($to) && !$request->filled($from)) {
                    $v->errors()->add($from, 'শুরুর নম্বর দিতে হবে।');
                } elseif ($request->filled($from) && $request->filled($to)
                    && (int) $request->input($to) < (int) $request->input($from)) {
                    $v->errors()->add($to, 'শেষের নম্বর শুরুর চেয়ে ছোট হতে পারে না।');
                }
            }
        });
        $data = $validator->validate();

        // Tenant isolation + active only: another madrasa's / inactive student is rejected.
        $student = Student::where('status', 'active')->find($data['student_id']);
        abort_unless($student, 422, 'ছাত্রটি এই মাদ্রাসার নয় বা সক্রিয় নয়।');

        $subject = $data['type'] === 'subject' ? trim($data['subject']) : null;
        $entry = StudyEntry::updateOrCreate(
            ['student_id' => $student->id, 'date' => $data['date'], 'type' => $data['type'],
             'subject_key' => $subject ? mb_strtolower($subject) : ''],
            ['madrasa_id' => $m->id, 'subject' => $subject,
             'lesson' => $data['type'] === 'subject' ? ($data['lesson'] ?? null) : null,
             'para' => $data['para'] ?? null, 'page_from' => $data['page_from'] ?? null,
             'page_to' => $data['page_to'] ?? null, 'ayah_from' => $data['ayah_from'] ?? null,
             'ayah_to' => $data['ayah_to'] ?? null, 'quality' => $data['quality'],
             'mistakes' => $data['mistakes'] ?? 0, 'note' => $data['note'] ?? null,
             'recorded_by' => $request->user()->id]
        );
        MadrasaRoles::audit($m->id, $request->user()->id, 'progress.recorded',
            ['student_id' => $student->id, 'date' => $data['date'], 'type' => $data['type'],
             'entry_id' => $entry->id]);
        return back()->with('success', 'পড়ার হিসাব সংরক্ষণ হয়েছে।');
    }
}
