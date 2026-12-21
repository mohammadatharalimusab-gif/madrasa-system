<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;

class AdmissionPayment extends Model
{
    use BelongsToMadrasa;
    protected $guarded = [];
    protected $casts = ['amount' => 'integer', 'paid_at' => 'date'];
    public function application() { return $this->belongsTo(AdmissionApplication::class, 'admission_application_id'); }
}
