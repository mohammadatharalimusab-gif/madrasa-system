<?php
namespace App\Models;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'phone', 'is_super_admin'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles;
    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'is_super_admin' => 'boolean'];
    }
    public function madrasas(): BelongsToMany
    {
        return $this->belongsToMany(Madrasa::class)->withPivot('role')->withTimestamps();
    }
    public function roleIn(?int $madrasaId): ?string
    {
        if ($this->is_super_admin) return 'super_admin';
        if (!$madrasaId) return null;
        return $this->madrasas()->where('madrasas.id', $madrasaId)->first()?->pivot?->role;
    }
}
