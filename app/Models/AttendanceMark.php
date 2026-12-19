<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;

class AttendanceMark extends Model
{
    use BelongsToMadrasa;
    protected $guarded = [];
    protected $casts = ['date' => 'date:Y-m-d'];
    public const STATUSES = ['present', 'absent', 'late', 'leave'];
    public const LABELS = [
        'present' => 'উপস্থিত', 'absent' => 'অনুপস্থিত',
        'late' => 'দেরি', 'leave' => 'ছুটি',
    ];
    public function student() { return $this->belongsTo(Student::class); }
    public function session() { return $this->belongsTo(AttendanceSession::class, 'attendance_session_id'); }
    public function marker() { return $this->belongsTo(User::class, 'marked_by'); }

    /** Monthly counts for one student: ['present'=>n,'absent'=>n,'late'=>n,'leave'=>n,'total'=>n] */
    public static function monthlySummary(int $studentId, string $month): array
    {
        $counts = static::withoutGlobalScope('madrasa')
            ->where('student_id', $studentId)
            ->whereBetween('date', [$month . '-01', date('Y-m-t', strtotime($month . '-01'))])
            ->selectRaw('status, count(*) as c')->groupBy('status')
            ->pluck('c', 'status')->all();
        $summary = [];
        foreach (self::STATUSES as $s) $summary[$s] = (int) ($counts[$s] ?? 0);
        $summary['total'] = array_sum($summary);
        return $summary;
    }
}
