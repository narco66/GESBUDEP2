<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Constatation puis CERTIFICATION du service fait (bien livré / prestation exécutée / travaux
 * réalisés) sur un engagement. Le certificateur doit être habilité et distinct de l'agent qui a
 * constaté (séparation des fonctions). Une réserve bloquante empêche la certification.
 */
class ServiceCertification extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'exercise_id', 'commitment_id', 'liquidation_id', 'reference', 'nature',
        'period_start', 'period_end', 'deliverables', 'execution_level', 'concerned_amount',
        'conformity', 'has_blocking_reserve', 'reserves',
        'constated_by', 'constated_at', 'certified_by', 'certified_at', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'constated_at' => 'datetime',
            'certified_at' => 'datetime',
            'execution_level' => 'decimal:2',
            'concerned_amount' => 'decimal:4',
            'has_blocking_reserve' => 'boolean',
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

    public function constatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'constated_by');
    }

    public function certifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'certified_by');
    }
}
