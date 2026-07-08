<?php

namespace App\Services\Expenditure;

/**
 * REPRISE CIBLÉE des validations (Lot 5, §12). À partir des champs réellement modifiés, détermine la
 * nature du changement, les niveaux de validation devenus obsolètes et si une re-validation est
 * nécessaire. Une modification purement ADMINISTRATIVE (aucun impact budgétaire/PAP/organisationnel) est
 * re-validée automatiquement (le circuit complet n'est PAS recommencé) ; toute autre modification
 * resoumet le besoin au niveau impacté.
 */
class NeedValidationResetService
{
    public function __construct(private readonly NeedImpactAnalysisService $impact) {}

    /**
     * @param  array<int, string>  $changedFields
     * @return array{change_types: array<int, string>, validations_to_reset: array<int, string>, requires_revalidation: bool, target_status: string}
     */
    public function determine(array $changedFields): array
    {
        $types = $this->impact->classifyChange($changedFields);
        $toReset = $this->impact->validationsToReset($changedFields);
        $requires = $toReset !== [];

        return [
            'change_types' => $types,
            'validations_to_reset' => $toReset,
            'requires_revalidation' => $requires,
            // Administratif seul → re-validé automatiquement ; sinon resoumission au circuit.
            'target_status' => $requires ? 'submitted' : 'approved',
        ];
    }
}
