<?php

namespace App\Services\ThirdParty;

use App\Models\ThirdParty;
use App\Models\User;
use App\Notifications\ThirdPartyDecisionNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Cycle de vie CRUD du référentiel des tiers (Lot 2) : création, mise à jour, activation, suspension,
 * blocage, archivage et restauration — motivés et journalisés. La suppression physique d'un tiers déjà
 * utilisé dans une opération est interdite. Aucune logique métier dans les contrôleurs/vues.
 */
class ThirdPartyService
{
    /** Tables portant `third_party_id` : un tiers y figurant est « utilisé » (suppression interdite). */
    private const USAGE_TABLES = ['commitments', 'contracts', 'payment_orders', 'supplier_invoices'];

    public function create(array $data, string $userId): ThirdParty
    {
        $code = $data['code'] ?? $this->generateCode();
        if (ThirdParty::query()->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => 'Ce code tiers existe déjà.']);
        }

        return ThirdParty::query()->create(array_merge($data, [
            'code' => $code,
            'status' => $data['status'] ?? 'draft',
            'version' => 1,
            'created_by' => $userId,
        ]));
    }

    /**
     * Code tiers séquentiel « TP-{année}-{NNNN} », fondé sur le MAX existant (soft-deleted inclus, qui
     * conservent leur code dans l'index unique) — évite les collisions après suppression logique.
     */
    private function generateCode(): string
    {
        $year = date('Y');
        $last = ThirdParty::withTrashed()->where('code', 'like', "TP-{$year}-%")->orderByDesc('code')->value('code');
        $next = $last ? ((int) substr((string) strrchr($last, '-'), 1)) + 1 : 1;

        return sprintf('TP-%s-%04d', $year, $next);
    }

    /** Met à jour un tiers (les identifiants d'un tiers verrouillé restent figés par le modèle). */
    public function update(ThirdParty $tp, array $data, string $userId): ThirdParty
    {
        unset($data['code'], $data['status'], $data['created_by']); // gérés par des transitions dédiées
        $tp->update($data);

        return $tp->fresh();
    }

    /** Active le tiers (le rend éligible aux opérations). */
    public function activate(ThirdParty $tp, string $userId): ThirdParty
    {
        return $this->transition($tp, 'active', 'activate', null);
    }

    /** Suspend le tiers (motivé) : plus éligible aux nouvelles opérations. */
    public function suspend(ThirdParty $tp, string $userId, string $reason): ThirdParty
    {
        $this->assertReason($reason, 'suspension');

        return $this->transition($tp, 'suspended', 'suspend', $reason, 'suspended');
    }

    /** Bloque le tiers (motivé) : interdit dans toute nouvelle opération sauf dérogation tracée. */
    public function block(ThirdParty $tp, string $userId, string $reason): ThirdParty
    {
        $this->assertReason($reason, 'blocage');

        return $this->transition($tp, 'blocked', 'block', $reason, 'blocked');
    }

    /** Archive le tiers (retiré du référentiel actif, conservé). */
    public function archive(ThirdParty $tp, string $userId): ThirdParty
    {
        return $this->transition($tp, 'archived', 'archive', null);
    }

    /** Restaure un tiers suspendu/bloqué/archivé vers l'état actif (motivé). */
    public function restore(ThirdParty $tp, string $userId, string $reason): ThirdParty
    {
        if (! in_array($tp->status, ['suspended', 'blocked', 'archived'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un tiers suspendu/bloqué/archivé peut être restauré.']);
        }
        $this->assertReason($reason, 'restauration');

        return $this->transition($tp, 'active', 'restore', $reason, 'restored');
    }

    /** Un tiers est « utilisé » s'il figure dans une opération de la chaîne de la dépense. */
    public function isUsed(ThirdParty $tp): bool
    {
        foreach (self::USAGE_TABLES as $table) {
            if (DB::table($table)->where('third_party_id', $tp->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Suppression logique d'un tiers : INTERDITE s'il est déjà utilisé dans une opération (règle métier).
     * Un tiers non utilisé peut être archivé/supprimé logiquement.
     */
    public function delete(ThirdParty $tp): void
    {
        if ($this->isUsed($tp)) {
            throw ValidationException::withMessages(['delete' => 'Ce tiers est utilisé dans des opérations : suppression interdite (archivez-le).']);
        }
        $tp->delete();
    }

    /** Contrôle bloquant d'éligibilité : un tiers non éligible ne peut pas être utilisé dans une opération. */
    public function assertEligible(ThirdParty $tp): void
    {
        if (! $tp->isEligible()) {
            throw ValidationException::withMessages([
                'third_party' => 'Le tiers « '.$tp->displayName().' » n\'est pas éligible (statut : '.($tp->statusEnum()?->label() ?? $tp->status).').',
            ]);
        }
    }

    private function transition(ThirdParty $tp, string $status, string $action, ?string $reason, ?string $notifyDecision = null): ThirdParty
    {
        $result = DB::transaction(function () use ($tp, $status, $reason) {
            $tp->update(array_merge(['status' => $status], $reason !== null ? ['notes' => $reason] : []));

            return $tp->fresh();
        });

        if ($notifyDecision) {
            $this->notifyAuthor($result, $notifyDecision, $reason);
        }

        return $result;
    }

    private function assertReason(string $reason, string $label): void
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => "Un motif de {$label} est obligatoire."]);
        }
    }

    private function notifyAuthor(ThirdParty $tp, string $decision, ?string $reason): void
    {
        $author = $tp->created_by ? User::query()->find($tp->created_by) : null;
        if ($author) {
            Notification::send($author, new ThirdPartyDecisionNotification($tp->code, $tp->displayName(), $decision, $reason));
        }
    }
}
