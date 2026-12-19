<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
class FeeInvoice extends Model {
    use BelongsToMadrasa;
    protected $guarded = [];
    protected $casts = ['amount' => 'integer', 'discount_amount' => 'integer'];
    public function student() { return $this->belongsTo(Student::class); }
    public function payments() { return $this->hasMany(FeePayment::class); }
    /** Use eager-loaded sum when present: lists must not query per invoice (N+1). */
    public function paidAmount(): int {
        if (array_key_exists('payments_sum_amount', $this->attributes)) {
            return (int) ($this->attributes['payments_sum_amount'] ?? 0);
        }
        if ($this->relationLoaded('payments')) return (int) $this->payments->sum('amount');
        return (int) $this->payments()->sum('amount');
    }
    public function dueAmount(): int { return max(0, $this->amount - $this->discount_amount - $this->paidAmount()); }
    public function status(): string {
        $paid = $this->paidAmount();
        if (max(0, $this->amount - $this->discount_amount - $paid) === 0) return $paid > 0 ? 'paid' : 'waived';
        return $paid > 0 ? 'partial' : 'unpaid';
    }
    /**
     * All-time due total + defaulter count in ONE aggregate query
     * (respects the madrasa global scope; never loads every invoice).
     * @return array{due_total:int, defaulters:int}
     */
    public static function dueSummary(): array {
        $paid = DB::table('fee_payments')->select('fee_invoice_id')
            ->selectRaw('SUM(amount) as paid_sum')->groupBy('fee_invoice_id');
        $row = self::query()->leftJoinSub($paid, 'p', 'p.fee_invoice_id', '=', 'fee_invoices.id')
            ->selectRaw("COALESCE(SUM(CASE WHEN fee_invoices.amount - fee_invoices.discount_amount - COALESCE(p.paid_sum,0) > 0
                THEN fee_invoices.amount - fee_invoices.discount_amount - COALESCE(p.paid_sum,0) ELSE 0 END),0) as due_total")
            ->selectRaw("COUNT(DISTINCT CASE WHEN fee_invoices.amount - fee_invoices.discount_amount - COALESCE(p.paid_sum,0) > 0
                THEN fee_invoices.student_id END) as defaulters")
            ->first();
        return ['due_total' => (int) $row->due_total, 'defaulters' => (int) $row->defaulters];
    }
}
