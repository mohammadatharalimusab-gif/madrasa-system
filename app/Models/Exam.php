<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;

class Exam extends Model
{
    use BelongsToMadrasa;
    protected $guarded = [];
    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d',
        'is_published' => 'boolean', 'published_at' => 'datetime'];

    /** Binding must not depend on tenant scope/middleware order;
     *  ExamController::tenantExam enforces the tenant explicitly. */
    public function resolveRouteBinding($value, $field = null)
    {
        return static::withoutGlobalScope('madrasa')
            ->where($field ?? $this->getRouteKeyName(), $value)->first();
    }
    public function subjects() { return $this->hasMany(ExamSubject::class)->orderBy('sort')->orderBy('id'); }
    public function marks() { return $this->hasMany(ExamMark::class); }

    /** Active students this exam applies to (same madrasa via global scope). */
    public function eligibleStudents()
    {
        return Student::where('status', 'active')->where('department', $this->department)
            ->when($this->class_name, fn ($q) => $q->where('class_name', $this->class_name))
            ->orderBy('name')->get();
    }

    public static function gradeFor(float $percent): array
    {
        return match (true) {
            $percent >= 80 => ['grade' => 'A+', 'division' => 'মুমতাজ'],
            $percent >= 70 => ['grade' => 'A', 'division' => 'জায়্যিদ জিদ্দান'],
            $percent >= 60 => ['grade' => 'A-', 'division' => 'জায়্যিদ'],
            $percent >= 50 => ['grade' => 'B', 'division' => 'মাকবুল'],
            $percent >= 40 => ['grade' => 'C', 'division' => 'মাকবুল'],
            $percent >= 33 => ['grade' => 'D', 'division' => 'মাকবুল'],
            default => ['grade' => 'F', 'division' => 'অকৃতকার্য'],
        };
    }

    /**
     * Report cards for every eligible student + merit positions.
     * Position only among students with ALL subjects entered; ties share a position.
     */
    public function reportCards(): array
    {
        $subjects = $this->subjects()->get();
        $students = $this->eligibleStudents();
        $marks = ExamMark::withoutGlobalScope('madrasa')->where('exam_id', $this->id)
            ->get()->groupBy('student_id');
        // Students who left / were promoted after entry keep their card and
        // merit position; dropping them would reshuffle published results.
        $missingIds = $marks->keys()->diff($students->pluck('id'));
        if ($missingIds->isNotEmpty()) {
            $students = $students->concat(Student::withoutGlobalScope('madrasa')
                ->where('madrasa_id', $this->madrasa_id)->whereIn('id', $missingIds)
                ->orderBy('name')->get());
        }
        $totalPossible = (int) $subjects->sum('total_marks');

        $cards = $students->map(function ($s) use ($subjects, $marks, $totalPossible) {
            $mine = ($marks[$s->id] ?? collect())->keyBy('exam_subject_id');
            $rows = $subjects->map(function ($sub) use ($mine) {
                $m = $mine[$sub->id] ?? null;
                return [
                    'subject_id' => $sub->id, 'subject' => $sub->name,
                    'total_marks' => $sub->total_marks, 'pass_marks' => $sub->pass_marks,
                    'marks' => $m?->marks, 'is_absent' => (bool) ($m?->is_absent),
                    'entered' => $m !== null,
                    'passed' => $m !== null && !$m->is_absent && $m->marks >= $sub->pass_marks,
                ];
            })->values();
            $entered = $rows->where('entered', true)->count();
            $obtained = (int) $rows->sum(fn ($r) => $r['is_absent'] ? 0 : ($r['marks'] ?? 0));
            $complete = $subjects->count() > 0 && $entered === $subjects->count();
            $rawPercent = $totalPossible > 0 ? $obtained / $totalPossible * 100 : 0.0;
            $percent = round($rawPercent, 2); // display only; grade uses true percent
            $failed = $rows->contains(fn ($r) => $r['entered'] && !$r['passed']);
            // Overall below 33% is a fail even if a low custom pass mark was met.
            $overallFail = $complete && ($failed || $rawPercent < 33);
            $g = $complete ? ($overallFail ? ['grade' => 'F', 'division' => 'অকৃতকার্য']
                : self::gradeFor($rawPercent))
                : ['grade' => '—', 'division' => 'অসম্পূর্ণ'];
            return [
                'student_id' => $s->id, 'student_name' => $s->name, 'admission_no' => $s->admission_no, 'roll_no' => $s->roll_no,
                'department' => $s->department, 'class_name' => $s->class_name,
                'subjects' => $rows->all(), 'obtained' => $obtained, 'total_possible' => $totalPossible,
                'percent' => $percent, 'complete' => $complete, 'entered_subjects' => $entered,
                'total_subjects' => $subjects->count(),
                'passed' => $complete && !$overallFail,
                'grade' => $g['grade'],
                'division' => $g['division'],
                'position' => null,
            ];
        })->values();

        // Merit: complete cards sorted by obtained desc; equal obtained = same position.
        $ranked = $cards->where('complete', true)->sortByDesc('obtained')->values();
        $positions = [];
        foreach ($ranked as $i => $card) {
            $positions[$card['student_id']] = ($i > 0 && $ranked[$i - 1]['obtained'] === $card['obtained'])
                ? $positions[$ranked[$i - 1]['student_id']] : $i + 1;
        }
        return $cards->map(fn ($c) => array_merge($c, ['position' => $positions[$c['student_id']] ?? null]))->all();
    }

    public function meritList(): array
    {
        return collect($this->reportCards())->where('complete', true)
            ->sortBy([['position', 'asc'], ['student_name', 'asc']])->values()->all();
    }

    /** Published (or all, for staff) results for one student. Caller authorizes student. */
    public static function resultsForStudent(int $studentId, bool $publishedOnly = true): array
    {
        $student = Student::withoutGlobalScope('madrasa')->find($studentId);
        if (!$student) return [];
        // An exam the student actually sat (has marks) stays visible even
        // after promotion/department change/departure.
        $satExamIds = ExamMark::withoutGlobalScope('madrasa')
            ->where('student_id', $studentId)->pluck('exam_id')->flip();
        return static::withoutGlobalScope('madrasa')
            ->where('madrasa_id', $student->madrasa_id)
            ->when($publishedOnly, fn ($q) => $q->where('is_published', true))
            ->orderByDesc('id')->get()
            ->filter(fn ($e) => isset($satExamIds[$e->id])
                || ($e->department === $student->department
                    && (!$e->class_name || $e->class_name === $student->class_name)))
            ->map(function ($e) use ($studentId) {
                $card = collect($e->reportCards())->firstWhere('student_id', $studentId);
                if (!$card || $card['entered_subjects'] === 0) return null;
                return array_merge($card, [
                    'exam_id' => $e->id, 'exam_name' => $e->name, 'term' => $e->term,
                    'is_published' => (bool) $e->is_published,
                ]);
            })->filter()->values()->all();
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'term' => $this->term,
            'department' => $this->department, 'class_name' => $this->class_name,
            'starts_on' => $this->starts_on?->toDateString(), 'ends_on' => $this->ends_on?->toDateString(),
            'is_published' => (bool) $this->is_published,
            'subjects' => $this->subjects()->get()->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name, 'total_marks' => $s->total_marks,
                'pass_marks' => $s->pass_marks,
            ])->all(),
        ];
    }
}
