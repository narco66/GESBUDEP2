<?php

namespace App\Models;

use App\Enums\ApprovalOperation;
use App\Enums\LimitSubjectKind;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Plafond d'autorisation (Lot 4). Borne le montant qu'un sujet peut autoriser pour une opération, avec
 * bande de compétence [min_amount, max_amount] (max null = illimité) et une autorité d'escalade.
 */
class ApprovalLimit extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'subject_kind', 'subject_ref', 'operation', 'funding_source_id', 'currency',
        'min_amount', 'max_amount', 'period_start', 'period_end', 'act_reference',
        'escalation_subject_kind', 'escalation_subject_ref', 'priority', 'is_active', 'description',
    ];

    protected function casts(): array
    {
        return [
            'min_amount' => 'decimal:4',
            'max_amount' => 'decimal:4',
            'period_start' => 'date',
            'period_end' => 'date',
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function operationEnum(): ?ApprovalOperation
    {
        return ApprovalOperation::tryFrom((string) $this->operation);
    }

    public function subjectKindEnum(): ?LimitSubjectKind
    {
        return LimitSubjectKind::tryFrom((string) $this->subject_kind);
    }

    public function fundingSource(): BelongsTo
    {
        return $this->belongsTo(FundingSource::class);
    }

    /** @param  Builder<ApprovalLimit>  $query */
    public function scopeActiveOn(Builder $query, string $day): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('period_start')->orWhere('period_start', '<=', $day))
            ->where(fn ($q) => $q->whereNull('period_end')->orWhere('period_end', '>=', $day));
    }
}
