<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;
class ExamMark extends Model
{
    use BelongsToMadrasa;
    protected $guarded = [];
    protected $casts = ['is_absent' => 'boolean'];
    public function exam() { return $this->belongsTo(Exam::class); }
    public function subject() { return $this->belongsTo(ExamSubject::class, 'exam_subject_id'); }
    public function student() { return $this->belongsTo(Student::class); }
}
