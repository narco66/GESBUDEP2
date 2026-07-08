<?php

namespace App\Models;

use App\Enums\NeedStatus;
use App\Enums\PapAlignment;
use App\Models\DocumentLink;
use App\Support\Traits\HasUuidPrimaryKey;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use RuntimeException;

class Need extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    /**
     * Champs MÉTIER protégés : une fois la version validée (statut IMMUTABLE), ils ne peuvent plus être
     * modifiés directement — toute modification passe par une révision (nouvelle version).
     *
     * @var array<int, string>
     */
    public const PROTECTED_BUSINESS = [
        'subject', 'need_type', 'priority', 'organization_unit_id', 'beneficiary',
        'budget_line_id', 'pap_item_id', 'estimated_amount', 'currency_id', 'justification',
    ];

    /** Bascule interne : la couche de révision/correction lève temporairement l'immuabilité. */
    protected static bool $bypassImmutability = false;

    protected $fillable = [
        'exercise_id', 'organization_unit_id', 'requester_id', 'pap_item_id', 'budget_line_id',
        'reference', 'need_type', 'subject', 'justification', 'observations', 'priority',
        'desired_date', 'beneficiary', 'estimated_amount', 'original_amount',
        'currency_id', 'pap_status', 'budget_status', 'status', 'created_by', 'updated_by',
        'submitted_at', 'approved_at', 'validated_by', 'assigned_n1_user_id', 'assigned_n2_user_id',
        'current_step', 'version',
        'parent_need_id', 'unlocked_fields', 'revision_number', 'current_version_no',
    ];

    protected function casts(): array
    {
        return [
            'estimated_amount' => 'decimal:4',
            'original_amount' => 'decimal:4',
            'desired_date' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'version' => 'integer',
            'revision_number' => 'integer',
            'current_version_no' => 'integer',
            'unlocked_fields' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Need $need) {
            $lockedBefore = in_array($need->getOriginal('status'), NeedStatus::IMMUTABLE, true);

            // Immuabilité post-validation : un champ métier ne peut pas changer sur une version validée
            // sans passer par la couche de révision (qui lève explicitement le garde-fou).
            if ($lockedBefore && ! static::$bypassImmutability) {
                foreach (self::PROTECTED_BUSINESS as $field) {
                    if ($need->isDirty($field)) {
                        throw new RuntimeException("Expression de besoins validée : le champ « {$field} » est immuable. Passez par une révision.");
                    }
                }
            }

            // Verrou optimiste : incrémente la version à chaque modification métier significative.
            if (! static::$bypassImmutability && $need->isDirty(self::PROTECTED_BUSINESS) && ! $need->isDirty('version')) {
                $need->version = (int) $need->getOriginal('version') + 1;
            }
        });
    }

    /** Exécute $callback en levant l'immuabilité (réservé à la couche de révision/correction). */
    public static function allowingModification(Closure $callback): mixed
    {
        static::$bypassImmutability = true;

        try {
            return $callback();
        } finally {
            static::$bypassImmutability = false;
        }
    }

    /** Verrou optimiste : refuse si la version attendue ne correspond plus (édition concurrente). */
    public function assertNotStale(?int $expectedVersion): void
    {
        if ($expectedVersion !== null && (int) $this->version !== $expectedVersion) {
            throw new RuntimeException('Cette expression de besoins a été modifiée entre-temps. Rechargez avant d\'enregistrer.');
        }
    }

    public function isEditable(): bool
    {
        return $this->statusEnum()?->isEditable() ?? false;
    }

    public function isImmutable(): bool
    {
        return $this->statusEnum()?->isImmutable() ?? false;
    }

    /**
     * En correction ciblée, un champ n'est modifiable que s'il figure dans `unlocked_fields`
     * (si la liste est vide/absente, l'édition suit les règles de statut habituelles).
     */
    public function fieldIsUnlocked(string $field): bool
    {
        $unlocked = $this->unlocked_fields;

        return empty($unlocked) || in_array($field, (array) $unlocked, true);
    }

    /**
     * Statut typé (NeedStatus) dérivé de la colonne `status`.
     *
     * La colonne reste stockée/comparée comme chaîne (le composant partagé x-badge-statut et
     * les nombreux `in_array($need->status, [...])` des vues et services reposent dessus) ;
     * cet accesseur fournit l'énumération canonique — libellés, couleurs et transitions —
     * sans destabiliser la couche de présentation commune à toute la chaîne.
     */
    public function statusEnum(): ?NeedStatus
    {
        return NeedStatus::tryFrom((string) $this->status);
    }

    /** Rattachement PAP dérivé (aligned / off_pap / mixed) — voir NeedService::classifyPap(). */
    public function papAlignment(): ?PapAlignment
    {
        return PapAlignment::tryFrom((string) $this->pap_status);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function assignedN1User(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_n1_user_id');
    }

    public function assignedN2User(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_n2_user_id');
    }

    public function validationLogs(): HasMany
    {
        return $this->hasMany(NeedValidationLog::class)->orderByDesc('validated_at');
    }

    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
    }

    public function papItem(): BelongsTo
    {
        return $this->belongsTo(PapItem::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(NeedLine::class);
    }

    public function commitments(): HasMany
    {
        return $this->hasMany(Commitment::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(NeedVersion::class)->orderByDesc('version_no');
    }

    public function modifications(): HasMany
    {
        return $this->hasMany(NeedModification::class)->orderByDesc('created_at');
    }

    /** Besoin initial dont celui-ci est un complément (§6.2). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Need::class, 'parent_need_id');
    }

    /** Expressions complémentaires liées à ce besoin. */
    public function supplements(): HasMany
    {
        return $this->hasMany(Need::class, 'parent_need_id');
    }

    /** Liens GED vers les pièces jointes rattachées à ce besoin. */
    public function documentLinks(): HasMany
    {
        return $this->hasMany(DocumentLink::class, 'entity_id')
            ->where('entity_type', 'Need');
    }
}
