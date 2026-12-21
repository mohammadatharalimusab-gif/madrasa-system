<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;

class StudyEntry extends Model
{
    use BelongsToMadrasa;
    protected $guarded = [];
    protected $casts = ['date' => 'date:Y-m-d'];
    public const TYPES = ['sabak', 'sabqi', 'amukhta', 'subject'];
    public const HIFZ_TYPES = ['sabak', 'sabqi', 'amukhta'];
    public const TYPE_LABELS = [
        'sabak' => 'সবক', 'sabqi' => 'সবকি', 'amukhta' => 'আমুখতা', 'subject' => 'বিষয়',
    ];
    public const QUALITIES = ['excellent', 'good', 'weak', 'not_done'];
    public const QUALITY_LABELS = [
        'excellent' => 'চমৎকার', 'good' => 'ভালো', 'weak' => 'দুর্বল', 'not_done' => 'শোনায়নি',
    ];

    public function student() { return $this->belongsTo(Student::class); }
    public function recorder() { return $this->belongsTo(User::class, 'recorded_by'); }

    public function rangeLabel(): string
    {
        if ($this->type === 'subject') {
            return trim(($this->subject ?? '') . ($this->lesson ? ' · ' . $this->lesson : ''));
        }
        $parts = ['পারা ' . $this->para];
        if ($this->page_from) {
            $parts[] = 'পৃষ্ঠা ' . $this->page_from . ($this->page_to && $this->page_to !== $this->page_from ? '–' . $this->page_to : '');
        }
        if ($this->ayah_from) {
            $parts[] = 'আয়াত ' . $this->ayah_from . ($this->ayah_to && $this->ayah_to !== $this->ayah_from ? '–' . $this->ayah_to : '');
        }
        return strtr(implode(' · ', $parts), ['0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯']);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id, 'date' => $this->date->toDateString(), 'type' => $this->type,
            'type_label' => self::TYPE_LABELS[$this->type] ?? $this->type,
            'range' => $this->rangeLabel(), 'subject' => $this->subject, 'lesson' => $this->lesson,
            'para' => $this->para, 'page_from' => $this->page_from, 'page_to' => $this->page_to,
            'ayah_from' => $this->ayah_from, 'ayah_to' => $this->ayah_to,
            'quality' => $this->quality, 'quality_label' => self::QUALITY_LABELS[$this->quality] ?? $this->quality,
            'mistakes' => $this->mistakes, 'note' => $this->note,
        ];
    }

    /**
     * Progress summary for one student (guardian + student page).
     * Caller must already have authorized access to this student.
     */
    public static function summaryForStudent(int $studentId, string $month): array
    {
        $base = static::withoutGlobalScope('madrasa')->where('student_id', $studentId);
        $monthEntries = (clone $base)
            ->whereBetween('date', [$month . '-01', date('Y-m-t', strtotime($month . '-01'))])->get();
        $latestSabak = (clone $base)->where('type', 'sabak')
            ->orderByDesc('date')->orderByDesc('id')->first();
        $qualityCounts = [];
        foreach (self::QUALITIES as $q) {
            $qualityCounts[$q] = $monthEntries->where('quality', $q)->count();
        }
        return [
            'current_para' => $latestSabak?->para,
            'month_entries' => $monthEntries->count(),
            'month_days' => $monthEntries->pluck('date')->map(fn ($d) => $d->toDateString())->unique()->count(),
            'month_mistakes' => (int) $monthEntries->sum('mistakes'),
            'quality_counts' => $qualityCounts,
            'subjects' => (clone $base)->where('type', 'subject')
                ->orderByDesc('date')->orderByDesc('id')->get()
                ->unique('subject_key')->take(8)
                ->map(fn ($e) => ['subject' => $e->subject, 'lesson' => $e->lesson,
                    'date' => $e->date->toDateString(), 'quality' => $e->quality])->values()->all(),
        ];
    }

    public static function recentForStudent(int $studentId, int $limit = 21): array
    {
        return static::withoutGlobalScope('madrasa')->where('student_id', $studentId)
            ->orderByDesc('date')->orderByDesc('id')->limit($limit)->get()
            ->map(fn ($e) => $e->toApi())->all();
    }
}
