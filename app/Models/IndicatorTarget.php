<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cible datée d'un indicateur (§7.2), par exercice et période, permettant le calcul du taux de réalisation. */
class IndicatorTarget extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'indicator_id', 'exercise_id', 'period_label', 'period_start', 'period_end', 'target_value', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'target_value' => 'decimal:4',
        ];
    }

    public function indicator(): BelongsTo
    {
        return $this->belongsTo(Indicator::class);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }
}
