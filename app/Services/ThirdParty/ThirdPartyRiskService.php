<?php

namespace App\Services\ThirdParty;

use App\Models\ThirdParty;
use App\Models\ThirdPartyBlock;
use App\Models\ThirdPartyRisk;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gestion des RISQUES et des BLOCAGES des tiers (Lot 6). Évaluation datée du niveau de risque (faible →
 * critique), blocage temporaire/définitif motivé par une autorité, levée de blocage. Un tiers bloqué ne
 * peut pas être utilisé dans une nouvelle opération — sauf dérogation formelle et tracée.
 */
class ThirdPartyRiskService
{
    private const LEVELS = ['low', 'medium', 'high', 'critical'];

    /** Enregistre une évaluation de risque (devient l'évaluation courante) et met à jour le niveau du tiers. */
    public function assess(ThirdParty $tp, array $data, string $userId): ThirdPartyRisk
    {
        $level = $data['level'] ?? null;
        if (! in_array($level, self::LEVELS, true)) {
            throw ValidationException::withMessages(['level' => 'Niveau de risque invalide (low|medium|high|critical).']);
        }
        if (trim((string) ($data['reason'] ?? '')) === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif d\'évaluation est obligatoire.']);
        }

        return DB::transaction(function () use ($tp, $data, $level, $userId) {
            $tp->risks()->update(['is_current' => false]);
            $risk = $tp->risks()->create([
                'level' => $level,
                'reason' => $data['reason'],
                'mitigation' => $data['mitigation'] ?? null,
                'review_date' => $data['review_date'] ?? null,
                'evaluated_by' => $userId,
                'evaluated_at' => now(),
                'is_current' => true,
            ]);
            $tp->update(['risk_level' => $level]);

            return $risk;
        });
    }

    /** Évaluation de risque courante du tiers. */
    public function currentRisk(ThirdParty $tp): ?ThirdPartyRisk
    {
        return $tp->risks()->where('is_current', true)->latest()->first();
    }

    /**
     * Bloque le tiers (motivé, décidé par une autorité). Temporaire (avec échéance) ou définitif. Le
     * tiers passe « bloqué » — non éligible aux nouvelles opérations.
     */
    public function block(ThirdParty $tp, array $data, string $userId): ThirdPartyBlock
    {
        if (trim((string) ($data['reason'] ?? '')) === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de blocage est obligatoire.']);
        }
        $type = $data['block_type'] ?? 'temporary';

        return DB::transaction(function () use ($tp, $data, $type, $userId) {
            $block = $tp->blocks()->create([
                'block_type' => $type,
                'reason' => $data['reason'],
                'authority' => $data['authority'] ?? null,
                'start_date' => $data['start_date'] ?? now()->toDateString(),
                'end_date' => $type === 'permanent' ? null : ($data['end_date'] ?? null),
                'status' => 'active',
                'created_by' => $userId,
            ]);
            $tp->update(['status' => 'blocked']);

            return $block;
        });
    }

    /** Lève un blocage (motivé). Si plus aucun blocage actif, le tiers redevient actif. */
    public function liftBlock(ThirdPartyBlock $block, string $userId, string $reason): ThirdPartyBlock
    {
        if ($block->status !== 'active') {
            throw ValidationException::withMessages(['status' => 'Ce blocage est déjà levé.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de levée est obligatoire.']);
        }

        return DB::transaction(function () use ($block, $userId, $reason) {
            $block->update(['status' => 'lifted', 'lifted_by' => $userId, 'lifted_at' => now(), 'lift_reason' => $reason]);
            $tp = $block->thirdParty;
            if ($tp && ! $this->isBlocked($tp) && $tp->status === 'blocked') {
                $tp->update(['status' => 'active']);
            }

            return $block->fresh();
        });
    }

    /** Le tiers a-t-il un blocage actif (temporaire non échu ou définitif) ? */
    public function isBlocked(ThirdParty $tp): bool
    {
        return $tp->blocks()
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', now()->toDateString()))
            ->exists();
    }

    /**
     * Contrôle bloquant d'usage : un tiers non éligible ou bloqué ne peut pas être utilisé dans une
     * nouvelle opération — sauf DÉROGATION formelle et tracée (référence non vide).
     */
    public function assertUsable(ThirdParty $tp, ?string $derogationRef = null): void
    {
        if ($tp->isEligible() && ! $this->isBlocked($tp)) {
            return;
        }
        if ($this->isBlocked($tp) && filled($derogationRef)) {
            return; // dérogation formelle tracée par l'appelant
        }
        throw ValidationException::withMessages([
            'third_party' => 'Le tiers « '.$tp->displayName().' » est bloqué ou non éligible : opération interdite (dérogation formelle requise).',
        ]);
    }
}
