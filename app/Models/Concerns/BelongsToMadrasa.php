<?php
namespace App\Models\Concerns;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Every tenant-owned model: auto-filter + auto-fill madrasa_id from current context. */
trait BelongsToMadrasa
{
    public static function bootBelongsToMadrasa(): void
    {
        static::addGlobalScope('madrasa', function (Builder $q) {
            $id = app()->bound('current_madrasa_id') ? app('current_madrasa_id') : null;
            if ($id) {
                $q->where($q->getModel()->getTable() . '.madrasa_id', $id);
            }
        });
        static::creating(function (Model $m) {
            if (!$m->madrasa_id && app()->bound('current_madrasa_id')) {
                $m->madrasa_id = app('current_madrasa_id');
            }
        });
    }
    public function madrasa() { return $this->belongsTo(\App\Models\Madrasa::class); }
}
