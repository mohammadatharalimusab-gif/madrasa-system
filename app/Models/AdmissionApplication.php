<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;

class AdmissionApplication extends Model
{
    use BelongsToMadrasa;
    protected $guarded = [];
    protected $appends = ['photo_url'];
    protected $casts = [
        'date_of_birth' => 'date', 'fee_amount' => 'integer',
        'primary_approved_at' => 'datetime', 'rejected_at' => 'datetime',
        'final_approved_at' => 'datetime',
    ];

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path ? '/storage/' . ltrim($this->photo_path, '/') : null;
    }
    public function payments() { return $this->hasMany(AdmissionPayment::class); }
    public function student() { return $this->belongsTo(Student::class); }
    public function guardianUser() { return $this->belongsTo(User::class, 'guardian_user_id'); }

    public function paidAmount(): int
    {
        if (array_key_exists('payments_sum_amount', $this->attributes)) {
            return (int) ($this->attributes['payments_sum_amount'] ?? 0);
        }
        if ($this->relationLoaded('payments')) return (int) $this->payments->sum('amount');
        return (int) $this->payments()->sum('amount');
    }
    public function dueAmount(): int
    {
        return max(0, (int) ($this->fee_amount ?? 0) - $this->paidAmount());
    }
    /** Stage key for tabs/boxes: submitted|awaiting_payment|paid|final|rejected */
    public function stage(): string
    {
        return match ($this->status) {
            'submitted' => 'submitted',
            'rejected' => 'rejected',
            'final_approved' => 'final',
            default => $this->dueAmount() > 0 ? 'awaiting_payment' : 'paid',
        };
    }
    /** Final approval needs payment first (any amount; remainder stays dues). */
    public function readyForFinal(): bool
    {
        return $this->status === 'primary_approved'
            && ((int) ($this->fee_amount ?? 0) === 0 || $this->paidAmount() > 0);
    }
}
