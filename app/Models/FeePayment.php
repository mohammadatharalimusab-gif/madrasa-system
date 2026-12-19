<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;
class FeePayment extends Model {
    use BelongsToMadrasa;
    protected $guarded = [];
    protected $casts = ['amount' => 'integer', 'paid_at' => 'date'];
    public function invoice() { return $this->belongsTo(FeeInvoice::class, 'fee_invoice_id'); }
    public function student() { return $this->belongsTo(Student::class); }
}
