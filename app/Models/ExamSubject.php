<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;
class ExamSubject extends Model
{
    use BelongsToMadrasa;
    protected $guarded = [];
    public function exam() { return $this->belongsTo(Exam::class); }
    public function marks() { return $this->hasMany(ExamMark::class); }
}
