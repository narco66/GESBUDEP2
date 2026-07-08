<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

/**
 * SNAPSHOT IMMUABLE d'une version d'Expression de besoins (Lot 1). Une version figée (en-tête + lignes)
 * n'est JAMAIS modifiée ni supprimée : la version validée est conservée à l'identique, une révision crée
 * une nouvelle version. Write-once.
 */
class NeedVersion extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'need_id', 'version_no', 'version_label', 'snapshot_status',
        'subject', 'need_type', 'priority', 'organization_unit_id', 'beneficiary',
        'budget_line_id', 'pap_item_id', 'currency_id', 'estimated_amount', 'justification',
        'observations', 'pap_status', 'desired_date',
        'reason', 'change_type', 'financial_impact', 'sha256', 'document_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version_no' => 'integer',
            'estimated_amount' => 'decimal:4',
            'financial_impact' => 'decimal:4',
            'desired_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new RuntimeException('Une version d\'Expression de besoins est immuable.');
        });
        static::deleting(function () {
            throw new RuntimeException('Une version d\'Expression de besoins ne peut pas être supprimée.');
        });
    }

    public function need(): BelongsTo
    {
        return $this->belongsTo(Need::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(NeedVersionLine::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
