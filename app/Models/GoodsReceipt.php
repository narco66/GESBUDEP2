<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Réception (quantitative/qualitative) d'une livraison rattachée à un engagement — support du
 * procès-verbal (provisoire/définitif/avec réserves/rejet). Une réception REJETÉE bloque la
 * liquidation de l'engagement (règle métier « les réceptions rejetées ne peuvent pas être liquidées »).
 */
class GoodsReceipt extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'exercise_id', 'commitment_id', 'liquidation_id', 'reference', 'reception_type',
        'reception_date', 'location', 'commission_members', 'conformity', 'has_reserves', 'reserves',
        'reserves_lifted_at', 'pv_status', 'observations', 'created_by', 'decided_by', 'decided_at', 'status',
    ];

    protected function casts(): array
    {
        return [
            'reception_date' => 'date',
            'reserves_lifted_at' => 'date',
            'decided_at' => 'datetime',
            'has_reserves' => 'boolean',
        ];
    }

    public function commitment(): BelongsTo
    {
        return $this->belongsTo(Commitment::class);
    }

    public function liquidation(): BelongsTo
    {
        return $this->belongsTo(Liquidation::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(GoodsReceiptLine::class);
    }
}
