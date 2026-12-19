<?php
namespace App\Models;
use App\Models\Concerns\BelongsToMadrasa;
use Illuminate\Database\Eloquent\Model;
class LedgerEntry extends Model {
    use BelongsToMadrasa;
    public const FUNDS = ['general', 'zakat', 'lillah'];
    protected $guarded = [];
    protected $casts = ['amount' => 'integer', 'date' => 'date'];
    /** Balance of one fund; with $asOfDate, only entries dated up to that day. */
    public static function fundBalance(string $fund, ?string $asOfDate = null): int {
        $q = static::where('fund', $fund)
            ->when($asOfDate, fn ($q) => $q->whereDate('date', '<=', date('Y-m-d', strtotime($asOfDate))));
        $in = (int) (clone $q)->where('type', 'income')->sum('amount');
        $out = (int) (clone $q)->where('type', 'expense')->sum('amount');
        return $in - $out;
    }
}
