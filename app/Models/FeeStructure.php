<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;
class FeeStructure extends Model {
    use BelongsToMadrasa;
    protected $guarded = [];
    protected $casts = ['is_active' => 'boolean', 'amount' => 'integer'];
}
