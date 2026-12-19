<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;

class AttendanceSession extends Model
{
    use BelongsToMadrasa;
    protected $guarded = [];
    protected $casts = ['date' => 'date:Y-m-d'];
    public function marks() { return $this->hasMany(AttendanceMark::class); }
    public function marker() { return $this->belongsTo(User::class, 'marked_by'); }
}
