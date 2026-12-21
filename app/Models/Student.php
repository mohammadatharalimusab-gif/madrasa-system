<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Student extends Model
{
    use BelongsToMadrasa;
    protected $guarded = [];
    protected $appends = ['photo_url'];
    public function getPhotoUrlAttribute(): ?string
    {
        // Relative URL: works on any host/port (demo, Render, yearly hosting).
        return $this->photo_path ? '/storage/' . ltrim($this->photo_path, '/') : null;
    }
    public function guardian() { return $this->belongsTo(User::class, 'guardian_user_id'); }
    public function attendanceMarks() { return $this->hasMany(AttendanceMark::class); }
    public function studyEntries() { return $this->hasMany(StudyEntry::class); }
}
