<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;

class Student extends Model
{
    use BelongsToMadrasa;
    protected $guarded = [];
    public function guardian() { return $this->belongsTo(User::class, 'guardian_user_id'); }
    public function attendanceMarks() { return $this->hasMany(AttendanceMark::class); }
    public function studyEntries() { return $this->hasMany(StudyEntry::class); }
}
