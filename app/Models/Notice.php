<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Notice extends Model
{
    protected $guarded = [];
    protected function casts(): array
    {
        return ['is_pinned' => 'boolean', 'expires_on' => 'date'];
    }
    public function madrasa() { return $this->belongsTo(Madrasa::class); }
    public function author() { return $this->belongsTo(User::class, 'created_by'); }

    public const AUDIENCE_LABELS = [
        'all' => 'সবার জন্য', 'guardians' => 'গার্জিয়ানদের জন্য',
        'teachers' => 'শিক্ষক ও স্টাফদের জন্য', 'class' => 'নির্দিষ্ট শ্রেণির জন্য',
    ];

    /**
     * Notices a user may see in a madrasa: that madrasa's + global (null),
     * not expired, audience-matched. Principal/super admin see everything
     * in scope (incl. expired management handled by caller flag).
     */
    public static function visibleTo(User $user, ?int $madrasaId, bool $includeExpired = false): Builder
    {
        $role = $user->roleIn($madrasaId);
        $q = static::query()
            ->where(fn ($w) => $w->where('madrasa_id', $madrasaId)->orWhereNull('madrasa_id'));
        if (!$includeExpired) {
            $q->where(fn ($w) => $w->whereNull('expires_on')
                ->orWhereDate('expires_on', '>=', now()->toDateString()));
        }
        if ($user->is_super_admin || $role === 'madrasa_admin') {
            return $q;
        }
        if ($role === 'guardian') {
            $children = Student::withoutGlobalScope('madrasa')
                ->where('madrasa_id', $madrasaId)
                ->where('guardian_user_id', $user->id)
                ->where('status', 'active')->get(['department', 'class_name']);
            return $q->where(function ($w) use ($children) {
                $w->whereIn('audience', ['all', 'guardians']);
                foreach ($children as $c) {
                    $w->orWhere(fn ($x) => $x->where('audience', 'class')
                        ->where('department', $c->department)
                        ->where(fn ($y) => $y->whereNull('class_name')->orWhere('class_name', $c->class_name)));
                }
            });
        }
        // teacher / office / treasurer (staff)
        return $q->whereIn('audience', ['all', 'teachers', 'class']);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id, 'title' => $this->title, 'body' => $this->body,
            'audience' => $this->audience,
            'audience_label' => self::AUDIENCE_LABELS[$this->audience] ?? $this->audience,
            'department' => $this->department, 'class_name' => $this->class_name,
            'is_pinned' => (bool) $this->is_pinned,
            'is_global' => $this->madrasa_id === null,
            'expires_on' => $this->expires_on?->toDateString(),
            'is_expired' => $this->expires_on && $this->expires_on->toDateString() < now()->toDateString(),
            'author' => $this->author?->name,
            'created_at' => $this->created_at?->format('Y-m-d H:i'),
        ];
    }
}
