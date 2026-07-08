<?php

namespace App\Services\Expenditure;

use App\Models\Need;
use App\Models\NeedModification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Couche de CORRECTION CIBLÉE d'une expression de besoins (Lot 2). Étend le retour/demande de complément
 * en précisant les CHAMPS à corriger (déverrouillage sélectif), un délai et une priorité ; enregistre
 * l'événement dans le journal unifié `need_modifications`. La correction n'applique QUE les champs
 * déverrouillés (contrôle serveur), puis la resoumission relance le circuit. S'appuie sur NeedService
 * pour les transitions de statut et la séparation des fonctions.
 */
class NeedCorrectionService
{
    /** Champs corrigibles (déverrouillables) et leurs libellés. */
    public const CORRECTABLE_FIELDS = [
        'subject' => 'Objet',
        'justification' => 'Justification',
        'beneficiary' => 'Bénéficiaire',
        'desired_date' => 'Date souhaitée',
        'observations' => 'Observations',
        'budget_line_id' => 'Imputation budgétaire',
        'lines' => 'Lignes / quantités / prix',
    ];

    /** Champs d'en-tête (hors « lines »). */
    private const HEADER_FIELDS = ['subject', 'justification', 'beneficiary', 'desired_date', 'observations', 'budget_line_id'];

    public function __construct(private readonly NeedService $needs) {}

    /**
     * Retour pour correction avec CHAMPS CIBLÉS (§5.3-5.4). $data : reason, fields[], due_date?, priority?.
     *
     * @param  array<string, mixed>  $data
     */
    public function returnForCorrection(Need $need, string $userId, array $data): Need
    {
        $this->needs->returnForCorrection($need, $userId, (string) ($data['reason'] ?? ''));

        return $this->applyScope($need, $userId, 'return_scope', $data);
    }

    /**
     * Demande de complément avec champs ciblés : submitted|in_review → awaiting_completion.
     *
     * @param  array<string, mixed>  $data
     */
    public function requestComplement(Need $need, string $userId, array $data): Need
    {
        $this->needs->requestComplement($need, $userId, (string) ($data['reason'] ?? ''));

        return $this->applyScope($need, $userId, 'return_scope', $data);
    }

    /**
     * Applique une correction : SEULS les champs déverrouillés sont pris en compte (contrôle serveur).
     *
     * @param  array<string, mixed>  $changes
     */
    public function applyCorrection(Need $need, string $userId, array $changes): Need
    {
        $this->assertCorrectable($need);
        $unlocked = $this->activeUnlocked($need);

        return DB::transaction(function () use ($need, $userId, $changes, $unlocked) {
            $header = [];
            foreach (self::HEADER_FIELDS as $field) {
                if (in_array($field, $unlocked, true) && array_key_exists($field, $changes)) {
                    $header[$field] = $changes[$field] !== '' ? $changes[$field] : null;
                }
            }
            if ($header !== []) {
                $need->update(array_merge($header, ['updated_by' => $userId]));
            }

            if (in_array('lines', $unlocked, true) && isset($changes['lines'])) {
                $this->needs->syncLines($need, $changes['lines']);
            } elseif (array_key_exists('budget_line_id', $header)) {
                // L'imputation d'en-tête a changé sans toucher aux lignes : re-dériver le rattachement PAP.
                $need->update($this->needs->classifyPap($need->fresh('lines')));
            }

            NeedModification::query()->create([
                'need_id' => $need->id,
                'type' => 'correction',
                'status' => 'applied',
                'reason' => 'Correction ciblée appliquée.',
                'unlocked_fields' => $unlocked,
                'organization_unit_id' => $need->organization_unit_id,
                'requested_by' => $userId,
                'requested_at' => now(),
            ]);

            return $need->fresh('lines');
        });
    }

    /** Resoumission après correction : purge le déverrouillage et resoumet le besoin. */
    public function resubmit(Need $need, string $userId): Need
    {
        $this->assertCorrectable($need);

        $need->update(['unlocked_fields' => null, 'updated_by' => $userId]);
        $result = $this->needs->submit($need);

        NeedModification::query()->create([
            'need_id' => $need->id,
            'type' => 'correction',
            'status' => 'closed',
            'reason' => 'Resoumission après correction.',
            'organization_unit_id' => $need->organization_unit_id,
            'requested_by' => $userId,
            'requested_at' => now(),
        ]);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyScope(Need $need, string $userId, string $type, array $data): Need
    {
        $fields = $this->sanitizeFields($data['fields'] ?? []);

        $need->update(['unlocked_fields' => $fields ?: null, 'updated_by' => $userId]);

        NeedModification::query()->create([
            'need_id' => $need->id,
            'type' => $type,
            'status' => 'applied',
            'reason' => trim((string) ($data['reason'] ?? '')) ?: null,
            'unlocked_fields' => $fields,
            'correction_due_date' => $data['due_date'] ?? null,
            'correction_priority' => $data['priority'] ?? null,
            'organization_unit_id' => $need->organization_unit_id,
            'requested_by' => $userId,
            'requested_at' => now(),
        ]);

        return $need->fresh();
    }

    /**
     * @param  array<int, string>  $fields
     * @return array<int, string>
     */
    private function sanitizeFields(array $fields): array
    {
        return array_values(array_intersect($fields, array_keys(self::CORRECTABLE_FIELDS)));
    }

    /** Champs actifs déverrouillés (liste vide = tous corrigibles). */
    private function activeUnlocked(Need $need): array
    {
        $unlocked = (array) ($need->unlocked_fields ?? []);

        return $unlocked !== [] ? $unlocked : array_keys(self::CORRECTABLE_FIELDS);
    }

    private function assertCorrectable(Need $need): void
    {
        if (! in_array($need->status, ['returned', 'awaiting_completion'], true)) {
            throw ValidationException::withMessages(['status' => 'Ce besoin n\'est pas en attente de correction.']);
        }
    }
}
